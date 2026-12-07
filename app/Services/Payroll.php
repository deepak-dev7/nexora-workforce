<?php
declare(strict_types=1);
namespace Nexora\Services;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Domain\Money;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Payroll
{
    public function __construct(private readonly Tenant $t, private readonly Schedule $schedule) {}

    public function create(string $period): int
    {
        if ($period > $this->t->today()) {
            throw new Problem('Select the current month or a previous month.');
        }
        return $this->t->db->transaction(function () use ($period) {
            $this->t->db->query('SELECT id FROM organizations WHERE id=? FOR UPDATE', [$this->t->id]);
            if ($this->t->db->scalar('SELECT id FROM payroll_runs WHERE organization_id=? AND period=?', [$this->t->id, $period])) {
                throw new Problem('A payroll run already exists for this month.', 409);
            }
            $id = $this->t->insert('payroll_runs', ['period' => $period, 'status' => 'draft', 'currency' => $this->t->currency(), 'created_by' => $this->t->userId]);
            $this->t->audit('payroll.created', 'payroll', $id);
            return $id;
        });
    }

    public function calculate(int $id): void
    {
        $this->t->db->transaction(function () use ($id) {
            $db = $this->t->db;
            $run = $this->t->find('payroll_runs', $id, true);
            $this->expect($run, ['draft','calculated']);
            $from = $run['period'];
            $end = (new DateTimeImmutable($from))->format('Y-m-t');
            if ($run['currency'] !== $this->t->currency()) {
                throw new Problem('The run currency differs from the current organization currency.');
            }
            $employees = $db->all(
                'SELECT e.*,d.name AS department_name,g.name AS designation_name FROM employees e
                 LEFT JOIN departments d ON d.organization_id=e.organization_id AND d.id=e.department_id
                 LEFT JOIN designations g ON g.organization_id=e.organization_id AND g.id=e.designation_id
                 WHERE e.organization_id=? AND e.joining_date<=? AND (e.end_date>=? OR (e.end_date IS NULL AND e.employment_status=\'active\'))
                 ORDER BY e.id', [$this->t->id, $end, $from]
            );
            if (!$employees) {
                throw new Problem('No eligible employees were found for the selected month.');
            }
            $db->query('DELETE FROM payroll_entries WHERE organization_id=? AND payroll_run_id=?', [$this->t->id, $id]);
            foreach ($employees as $employee) {
                $employeeId = (int) $employee['id'];
                $salary = $db->one(
                    'SELECT * FROM salary_structures WHERE organization_id=? AND employee_id=? AND effective_on<=? ORDER BY effective_on DESC LIMIT 1',
                    [$this->t->id, $employeeId, $from]
                );
                if (!$salary) {
                    throw new Problem('Add a salary structure effective by the first day of the run for ' . $employee['code'] . '.');
                }
                $attendance = array_column($db->all(
                    'SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND work_date BETWEEN ? AND ?',
                    [$this->t->id, $employeeId, $from, $end]
                ), null, 'work_date');
                $summary = $this->schedule->summary($employee, $from, $end, $attendance, $this->schedule->leaveMap($employeeId, $from, $end));
                $settings = $this->t->settings;
                $rate = (int) $salary['rate_minor'];
                $kind = $salary['salary_type'];
                $denomDays = $settings['proration'] === 'calendar' ? (int) substr($end, 8) : $summary['period_scheduled_days'];
                $halfDays = $settings['proration'] === 'calendar' ? $summary['calendar_half_days'] : $summary['payable_half_days'];
                $payableMinutes = $summary['regular_minutes'] + ($settings['paid_hourly_leave'] ? $summary['paid_leave_minutes'] : 0);
                $basic = match ($kind) {
                    'monthly' => $denomDays ? Money::ratio([$rate, $halfDays], 2 * $denomDays) : 0,
                    'daily' => Money::ratio([$rate, $summary['payable_half_days']], 2),
                    'hourly' => Money::ratio([$rate, $payableMinutes], 60),
                };
                $standard = (int) $this->schedule->shift($employeeId, $from)['standard_minutes'];
                $overtimeDenom = match ($kind) {
                    'monthly' => max(1, $summary['period_scheduled_days']) * $standard,
                    'daily' => $standard,
                    'hourly' => 60,
                };
                $components = [['kind' => 'earning', 'label' => 'Basic payable earnings', 'amount_minor' => $basic]];
                if ($summary['overtime_minutes']) {
                    $components[] = ['kind' => 'earning', 'label' => 'Overtime', 'amount_minor' => Money::ratio(
                        [$rate, $summary['overtime_minutes'], (int) $settings['overtime_percent']], $overtimeDenom * 100
                    )];
                }
                $components = [...$components, ...$db->all(
                    'SELECT kind,label,amount_minor FROM salary_components WHERE organization_id=? AND salary_structure_id=? ORDER BY id',
                    [$this->t->id, $salary['id']]
                )];
                [$gross, $deductions] = $this->totals($components);
                $entry = $this->t->insert('payroll_entries', [
                    'payroll_run_id' => $id, 'employee_id' => $employeeId, 'employee_code' => $employee['code'], 'employee_name' => $employee['full_name'],
                    'department_name' => $employee['department_name'], 'designation_name' => $employee['designation_name'],
                    'salary_type' => $kind, 'rate_minor' => $rate, 'scheduled_days' => $summary['scheduled_days'],
                    'payable_half_days' => $summary['payable_half_days'], 'payable_minutes' => $payableMinutes,
                    'overtime_minutes' => $summary['overtime_minutes'], 'gross_minor' => $gross, 'deductions_minor' => $deductions,
                    'net_minor' => max(0, $gross - $deductions), 'attendance_snapshot' => json_encode($summary, JSON_THROW_ON_ERROR),
                    'policy_snapshot' => json_encode([
                        'proration' => $settings['proration'], 'attendance_policy' => $settings['attendance_policy'], 'denominator_days' => $denomDays,
                        'overtime_percent' => $settings['overtime_percent'], 'standard_minutes' => $standard,
                    ], JSON_THROW_ON_ERROR),
                ]);
                foreach ($components as $component) {
                    $this->t->insert('payroll_entry_components', ['payroll_entry_id' => $entry] + $component);
                }
            }
            $this->t->update('payroll_runs', $id, ['status' => 'calculated']);
            $this->t->audit('payroll.calculated', 'payroll', $id, ['employees' => count($employees)]);
        });
    }

    private function totals(array $components): array
    {
        $gross = $deductions = 0;
        foreach ($components as $row) {
            if ($row['kind'] === 'earning') {
                $gross += (int) $row['amount_minor'];
            } else {
                $deductions += (int) $row['amount_minor'];
            }
        }
        return [$gross, $deductions];
    }

    public function adjust(int $id, array $data): void
    {
        $entryId = Input::id($data['entry_id'] ?? null);
        $amount = Money::parse($data['amount'] ?? null, $this->t->scale());
        $kind = Input::choice($data['kind'] ?? null, ['earning','deduction'], 'component type');
        $reason = Input::text($data, 'reason', 250);
        $label = Input::text($data, 'label', 100);
        if (!$amount) {
            throw new Problem('Enter an adjustment greater than zero.');
        }
        $this->t->db->transaction(function () use ($id, $entryId, $amount, $kind, $reason, $label) {
            $run = $this->t->find('payroll_runs', $id, true);
            $this->expect($run, ['calculated']);
            $entry = $this->t->find('payroll_entries', $entryId, true);
            if ((int) $entry['payroll_run_id'] !== $id) {
                throw new Problem('Payroll entry unavailable.', 404);
            }
            $this->t->insert('payroll_entry_components', ['payroll_entry_id' => $entryId, 'kind' => $kind, 'label' => $label, 'reason' => $reason, 'amount_minor' => $amount]);
            [$gross,$deductions] = $this->totals($this->t->db->all('SELECT kind,amount_minor FROM payroll_entry_components WHERE organization_id=? AND payroll_entry_id=?', [$this->t->id,$entryId]));
            $this->t->update('payroll_entries', $entryId, ['gross_minor' => $gross,'deductions_minor' => $deductions,'net_minor' => max(0, $gross - $deductions)]);
            $this->t->audit('payroll.adjusted', 'payroll', $id, ['entry' => $entryId, 'kind' => $kind]);
        });
    }

    public function transition(int $id, string $action, ?string $reason = null): void
    {
        $this->t->db->transaction(function () use ($id, $action, $reason) {
            $run = $this->t->find('payroll_runs', $id, true);
            $next = match ($action) {
                'submit' => $this->expect($run, ['calculated'], 'pending_approval'),
                'return' => $this->expect($run, ['pending_approval'], 'calculated'),
                'approve' => $this->expect($run, ['pending_approval'], 'approved'),
                'pay' => $this->expect($run, ['approved'], 'paid'),
                'cancel' => $this->expect($run, ['draft','calculated','pending_approval','approved'], 'cancelled'),
                'reopen' => $this->expect($run, ['cancelled'], 'draft'),
                default => throw new Problem('Unknown payroll action.', 404),
            };
            if (in_array($action, ['return','cancel','reopen'], true) && !$reason) {
                throw new Problem('Give a reason for this payroll change.');
            }
            $values = ['status' => $next];
            if ($reason) {
                $values['notes'] = $reason;
            }
            if ($action === 'submit') {
                if ($this->t->db->scalar('SELECT COUNT(*) FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? AND deductions_minor>gross_minor', [$this->t->id, $id])) {
                    throw new Problem('Deductions exceed earnings for one or more employees. Adjust the preview before submitting.');
                }
                if ((new DateTimeImmutable($run['period']))->format('Y-m-t') > $this->t->today()) {
                    throw new Problem('Payroll can be submitted when the selected month ends.');
                }
                $this->t->notify('payroll.approve', 'Payroll awaiting approval', 'A calculated payroll run was submitted.', '/payroll/' . $id);
            }
            if ($action === 'approve') {
                $values += ['approved_by' => $this->t->userId, 'approved_at' => gmdate('Y-m-d H:i:s')];
                $this->t->db->query(
                    'INSERT INTO payslips (organization_id,payroll_entry_id) SELECT organization_id,id FROM payroll_entries WHERE organization_id=? AND payroll_run_id=?',
                    [$this->t->id, $id]
                );
                foreach ($this->t->db->all('SELECT employee_id FROM payroll_entries WHERE organization_id=? AND payroll_run_id=?', [$this->t->id, $id]) as $entry) {
                    $this->t->notifyEmployee((int) $entry['employee_id'], 'Payslip available', 'Your payroll payslip is available to download.', '/payslips');
                }
            }
            if ($action === 'pay') {
                $values['paid_at'] = gmdate('Y-m-d H:i:s');
            }
            if ($action === 'reopen') {
                if ($run['approved_at']) {
                    throw new Problem('An approved payroll reversal keeps its historical snapshots. Use a documented adjustment in a later run.');
                }
            }
            $this->t->update('payroll_runs', $id, $values);
            $this->t->audit('payroll.' . $next, 'payroll', $id, $reason ? ['reason' => $reason] : []);
        });
    }

    private function expect(array $run, array $statuses, string $next = ''): string
    {
        if (!in_array($run['status'], $statuses, true)) {
            throw new Problem('This action is unavailable in the current payroll status.', 409);
        }
        return $next;
    }
}
