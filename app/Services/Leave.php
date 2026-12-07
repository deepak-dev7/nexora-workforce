<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Leave
{
    public function __construct(private readonly Tenant $t, private readonly Schedule $schedule) {}

    public function balance(int $employee, int $type, int $year, int $default, int $excluding = 0): array
    {
        $allocated = $this->t->db->scalar(
            'SELECT allocated_days FROM leave_balances WHERE organization_id=? AND employee_id=? AND leave_type_id=? AND balance_year=?',
            [$this->t->id, $employee, $type, $year]
        );
        $used = (int) $this->t->db->scalar(
            "SELECT COALESCE(SUM(scheduled_days),0) FROM leave_requests WHERE organization_id=? AND employee_id=? AND leave_type_id=?
             AND starts_on BETWEEN ? AND ? AND status IN ('approved','cancel_requested') AND id<>?",
            [$this->t->id, $employee, $type, "$year-01-01", "$year-12-31", $excluding]
        );
        $allocated = $allocated === false ? $default : (int) $allocated;
        return ['allocated' => $allocated, 'used' => $used, 'remaining' => $allocated - $used];
    }

    public function request(int $employee, array $data): int
    {
        $type = $this->t->find('leave_types', Input::id($data['leave_type_id'] ?? null));
        if ($type['archived_at']) {
            throw new Problem('Select an active leave category.');
        }
        $from = Input::date($data['starts_on'] ?? null, 'Start date');
        $end = Input::date($data['ends_on'] ?? null, 'End date');
        $reason = Input::text($data, 'reason', 500);
        if ($from > $end || substr($from, 0, 4) !== substr($end, 0, 4)) {
            throw new Problem('Choose an ordered date range within one calendar year.');
        }
        return $this->t->db->transaction(function () use ($employee, $type, $from, $end, $reason) {
            $person = $this->t->find('employees', $employee, true);
            if ($from < $person['joining_date'] || ($person['end_date'] && $end > $person['end_date'])) {
                throw new Problem('Leave must fall within the employee’s employment dates.');
            }
            if ($this->t->db->scalar("SELECT id FROM leave_requests WHERE organization_id=? AND employee_id=? AND starts_on<=? AND ends_on>=? AND status IN ('pending','approved','cancel_requested') LIMIT 1", [$this->t->id, $employee, $end, $from])) {
                throw new Problem('An existing request overlaps these dates.', 409);
            }
            $days = 0;
            foreach (Schedule::days($from, $end) as $day) {
                $days += (int) ($this->schedule->offStatus($employee, $day) === null);
            }
            if (!$days) {
                throw new Problem('There are no scheduled working days in this range.');
            }
            if ($type['paid'] && $days > $this->balance($employee, (int) $type['id'], (int) substr($from, 0, 4), (int) $type['annual_days'])['remaining']) {
                throw new Problem('The employee has insufficient leave balance.');
            }
            $id = $this->t->insert('leave_requests', [
                'employee_id' => $employee, 'leave_type_id' => $type['id'], 'starts_on' => $from,
                'ends_on' => $end, 'scheduled_days' => $days, 'paid' => $type['paid'], 'reason' => $reason,
            ]);
            $this->t->audit('leave.requested', 'leave', $id);
            $this->t->notify('workforce.write', 'Leave awaiting review', 'A leave request is ready for review.', '/leave');
            if ($person['manager_id']) {
                $this->t->notifyEmployee((int) $person['manager_id'], 'Leave awaiting review', 'A direct report requested leave.', '/leave');
            }
            return $id;
        });
    }

    public function transition(int $id, string $action, string $reason): void
    {
        $initial = $this->t->find('leave_requests', $id);
        $this->t->db->transaction(function () use ($id, $action, $reason, $initial) {
            $person = $this->t->find('employees', (int) $initial['employee_id'], true);
            $row = $this->t->find('leave_requests', $id, true);
            $next = match ($row['status'] . ':' . $action) {
                'pending:approve', 'cancel_requested:keep' => 'approved',
                'pending:reject' => 'rejected',
                'pending:withdraw', 'cancel_requested:confirm_cancel' => 'cancelled',
                'approved:request_cancel' => 'cancel_requested',
                default => throw new Problem('This leave request has already changed.', 409),
            };
            if (in_array($action, ['reject','withdraw','request_cancel','confirm_cancel','keep'], true) && $reason === '') {
                throw new Problem('Give a reason for this decision.');
            }
            if ($action === 'approve' && $row['paid']) {
                $type = $this->t->find('leave_types', (int) $row['leave_type_id']);
                $balance = $this->balance((int) $row['employee_id'], (int) $row['leave_type_id'], (int) substr($row['starts_on'], 0, 4), (int) $type['annual_days'], $id);
                if ($row['scheduled_days'] > $balance['remaining']) {
                    throw new Problem('There is insufficient leave balance to approve this request.');
                }
            }
            $this->t->update('leave_requests', $id, ['status' => $next, 'review_by' => $this->t->userId, 'review_reason' => $reason ?: null]);
            $this->t->audit('leave.' . $next, 'leave', $id);
            if ($next === 'cancel_requested') {
                $this->t->notify('workforce.write', 'Leave cancellation requested', 'A leave cancellation is ready for review.', '/leave');
                if ($person['manager_id']) {
                    $this->t->notifyEmployee((int) $person['manager_id'], 'Leave cancellation requested', 'A direct report requested cancellation.', '/leave');
                }
            } else {
                $this->t->notifyEmployee((int) $row['employee_id'], 'Leave request updated', 'Your leave request is ' . status_label($next) . '.', '/leave');
            }
        });
    }
}
