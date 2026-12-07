<?php
declare(strict_types=1);
namespace Nexora\Services;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Attendance
{
    public const STATUSES = ['present','absent','half_day','paid_leave','unpaid_leave','holiday','weekly_off','missing'];
    public const MARKABLE = ['present','absent','half_day','missing'];

    public function __construct(private readonly Tenant $t, private readonly Schedule $schedule) {}

    public function write(int $employee, string $day, string $status, ?string $in, ?string $out, string $reason, bool $approved = true): int
    {
        return $this->t->db->transaction(function () use ($employee, $day, $status, $in, $out, $reason, $approved) {
            $person = $this->t->find('employees', $employee, true);
            if ($day < $person['joining_date'] || ($person['end_date'] && $day > $person['end_date']) || $day > $this->t->today()) {
                throw new Problem('Attendance must fall within the employee’s employment dates and cannot be recorded in advance.');
            }
            if (!$approved && (string) $person['employment_status'] !== 'active') {
                throw new Problem('Only active employees can clock in or out.');
            }
            if (!in_array($status, self::MARKABLE, true)) {
                throw new Problem('Select a valid attendance status.');
            }
            if ($out && !$in) {
                throw new Problem('A check-in time is required before check-out.');
            }
            if ($in || $out) {
                if (!in_array($status, ['present', 'half_day'], true)) {
                    throw new Problem('Use present or half day when entering clock times.');
                }
                $from = new DateTimeImmutable($in, $this->schedule->zone);
                if ($out) {
                    $until = new DateTimeImmutable($out, $this->schedule->zone);
                    if ($until <= $from || $until->getTimestamp() - $from->getTimestamp() > 36 * 3600) {
                        throw new Problem('Check-out must be after check-in and within 36 hours.');
                    }
                }
            }
            $old = $this->t->db->one('SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND work_date=? FOR UPDATE', [$this->t->id, $employee, $day]);
            $values = ['status' => $status, 'check_in' => $in, 'check_out' => $out, 'approved' => (int) $approved]
                + $this->schedule->duration($employee, $day, $in, $out);
            if ($old) {
                $id = (int) $old['id'];
                if ($approved && trim($reason) === '') {
                    throw new Problem('Give a reason for correcting or approving attendance.');
                }
                $this->t->update('attendance', $id, $values);
            } else {
                $id = $this->t->insert('attendance', ['employee_id' => $employee, 'work_date' => $day] + $values);
            }
            if ($old || $reason !== '') {
                $this->t->insert('attendance_adjustments', [
                    'attendance_id' => $id, 'user_id' => $this->t->userId, 'reason' => $reason,
                    'previous_data' => $old ? json_encode(array_intersect_key($old, $values), JSON_THROW_ON_ERROR) : null,
                    'new_data' => json_encode($values, JSON_THROW_ON_ERROR),
                ]);
            }
            $this->t->audit($old ? 'attendance.corrected' : 'attendance.recorded', 'attendance', $id, ['date' => $day, 'status' => $status]);
            if ($old && $approved) {
                $this->t->notifyEmployee($employee, 'Attendance updated', 'An attendance record was updated for ' . $day . '.', '/attendance');
            }
            return $id;
        });
    }

    public function mark(int $employee, array $data): int
    {
        $day = Input::date($data['work_date'] ?? null);
        $status = Input::choice($data['status'] ?? null, self::MARKABLE, 'attendance status');
        $in = empty($data['check_in']) ? null : "$day " . Input::time($data['check_in']) . ':00';
        $out = empty($data['check_out']) ? null : "$day " . Input::time($data['check_out']) . ':00';
        if ($in && $out) {
            [$start, $end] = $this->schedule->bounds($employee, $day);
            if ($out < $in || ($end->format('Y-m-d') > $day && !empty($data['next_day']))) {
                $out = (new DateTimeImmutable($out))->modify('+1 day')->format('Y-m-d H:i:s');
            }
        }
        return $this->write($employee, $day, $status, $in, $out, Input::text($data, 'reason', 250, false) ?? '');
    }

    public function clock(int $employee, string $action): void
    {
        $this->t->db->transaction(function () use ($employee, $action) {
            $this->t->find('employees', $employee, true);
            $today = $this->t->today();
            $now = $this->t->now();
            $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
            $open = $this->t->db->one(
                'SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND work_date IN (?,?)
                 AND check_in IS NOT NULL AND check_out IS NULL AND approved=0 ORDER BY work_date DESC LIMIT 1 FOR UPDATE',
                [$this->t->id, $employee, $today, $yesterday]
            );
            if ($action === 'out') {
                if (!$open) {
                    throw new Problem('There is no open check-in to close.');
                }
                $this->write($employee, $open['work_date'], 'present', $open['check_in'], $now, 'Employee check-out', false);
                return;
            }
            if ($open) {
                throw new Problem('Check out of your open shift first.');
            }
            [$previousStart, $previousEnd] = $this->schedule->bounds($employee, $yesterday);
            $day = $previousStart->format('Y-m-d') !== $previousEnd->format('Y-m-d') && $now <= $previousEnd->format('Y-m-d H:i:s') ? $yesterday : $today;
            if ($this->t->db->scalar('SELECT id FROM attendance WHERE organization_id=? AND employee_id=? AND work_date=?', [$this->t->id, $employee, $day])) {
                throw new Problem('Attendance already exists for this shift.');
            }
            $this->write($employee, $day, 'present', $now, null, 'Employee check-in', false);
        });
    }
}
