<?php
declare(strict_types=1);
namespace Nexora\Services;

use DateTimeImmutable;
use DateTimeZone;
use Nexora\Repositories\Tenant;

final class Schedule
{
    private array $assignments = [];
    private array $holidays;
    private array $fallback;
    public readonly DateTimeZone $zone;

    public function __construct(private readonly Tenant $t)
    {
        $this->zone = new DateTimeZone($t->settings['timezone']);
        $this->holidays = array_column($t->db->all('SELECT holiday_date,name FROM holidays WHERE organization_id=? AND archived_at IS NULL', [$t->id]), 'name', 'holiday_date');
        $this->fallback = [
            'workdays' => $t->settings['workdays'], 'standard_minutes' => $t->settings['standard_minutes'],
            'start_time' => '09:00:00', 'end_time' => (new DateTimeImmutable('09:00'))->modify('+' . $t->settings['standard_minutes'] . ' minutes')->format('H:i:s'),
            'break_minutes' => 0, 'grace_minutes' => 0, 'overtime_enabled' => 1, 'name' => 'Organization schedule',
        ];
    }

    public function shift(int $employee, string $day): array
    {
        $this->assignments[$employee] ??= $this->t->db->all(
            'SELECT a.effective_on,s.* FROM shift_assignments a JOIN shifts s ON s.organization_id=a.organization_id AND s.id=a.shift_id
             WHERE a.organization_id=? AND a.employee_id=? ORDER BY a.effective_on DESC', [$this->t->id, $employee]
        );
        foreach ($this->assignments[$employee] as $assignment) {
            if ($assignment['effective_on'] <= $day) {
                return $assignment;
            }
        }
        return $this->fallback;
    }

    public static function days(string $from, string $through): iterable
    {
        for ($day = new DateTimeImmutable($from); $day->format('Y-m-d') <= $through; $day = $day->modify('+1 day')) {
            yield $day->format('Y-m-d');
        }
    }

    public function offStatus(int $employee, string $day): ?string
    {
        if (isset($this->holidays[$day])) {
            return 'holiday';
        }
        $weekday = (new DateTimeImmutable($day))->format('N');
        return in_array($weekday, explode(',', $this->shift($employee, $day)['workdays']), true) ? null : 'weekly_off';
    }

    public function bounds(int $employee, string $day): array
    {
        $shift = $this->shift($employee, $day);
        $start = new DateTimeImmutable($day . ' ' . $shift['start_time'], $this->zone);
        $end = new DateTimeImmutable($day . ' ' . $shift['end_time'], $this->zone);
        return [$start, $end <= $start ? $end->modify('+1 day') : $end];
    }

    public function duration(int $employee, string $day, ?string $in, ?string $out): array
    {
        $minutes = $late = $early = 0;
        $shift = $this->shift($employee, $day);
        [$start, $end] = $this->bounds($employee, $day);
        if ($in) {
            $startActual = new DateTimeImmutable($in, $this->zone);
            $late = max(0, intdiv($startActual->getTimestamp() - $start->getTimestamp(), 60) - (int) $shift['grace_minutes']);
            if ($out) {
                $endActual = new DateTimeImmutable($out, $this->zone);
                $minutes = max(0, intdiv($endActual->getTimestamp() - $startActual->getTimestamp(), 60) - (int) $shift['break_minutes']);
                $early = max(0, intdiv($end->getTimestamp() - $endActual->getTimestamp(), 60));
            }
        }
        $overtime = $shift['overtime_enabled'] ? max(0, $minutes - (int) $shift['standard_minutes']) : 0;
        return ['worked_minutes' => $minutes, 'overtime_minutes' => $overtime, 'late_minutes' => $late, 'early_minutes' => $early];
    }

    public function leaveMap(int $employee, string $from, string $through): array
    {
        $rows = $this->t->db->all(
            "SELECT starts_on,ends_on,paid FROM leave_requests WHERE organization_id=? AND employee_id=?
             AND starts_on<=? AND ends_on>=? AND status IN ('approved','cancel_requested')",
            [$this->t->id, $employee, $through, $from]
        );
        $result = [];
        foreach ($rows as $row) {
            foreach (self::days(max($from, $row['starts_on']), min($through, $row['ends_on'])) as $day) {
                $result[$day] = $row['paid'] ? 'paid_leave' : 'unpaid_leave';
            }
        }
        return $result;
    }

    public function summary(array $employee, string $from, string $through, array $attendance, array $leave): array
    {
        $id = (int) $employee['id'];
        $today = $this->t->today();
        $counts = array_fill_keys(Attendance::STATUSES, 0) + [
            'scheduled_days' => 0, 'elapsed_scheduled_days' => 0, 'elapsed_present_half_days' => 0,
            'period_scheduled_days' => 0, 'payable_half_days' => 0,
            'calendar_half_days' => 0, 'regular_minutes' => 0, 'paid_leave_minutes' => 0, 'overtime_minutes' => 0,
            'late_minutes' => 0, 'early_minutes' => 0,
        ];
        foreach (self::days($from, $through) as $day) {
            $off = $this->offStatus($id, $day);
            if (!$off) {
                $counts['period_scheduled_days']++;
            }
            if ($day < $employee['joining_date'] || ($employee['end_date'] && $day > $employee['end_date'])) {
                continue;
            }
            $row = $attendance[$day] ?? [];
            $record = ($row['approved'] ?? false) ? $row['status'] : null;
            $worked = in_array($record, ['present', 'half_day'], true) ? (int) ($row['worked_minutes'] ?? 0) : 0;
            $overtime = $worked ? (int) $row['overtime_minutes'] : 0;
            $status = $off ?? $leave[$day] ?? $record ?? 'missing';
            if (isset($leave[$day]) && !$off) {
                $worked = $overtime = 0;
            }
            if (in_array($status, ['holiday','weekly_off'], true) && !$off) {
                $status = 'missing';
            }
            $counts[$status]++;
            $counts['overtime_minutes'] += $overtime;
            $counts['regular_minutes'] += $worked - $overtime;
            $counts['late_minutes'] += $record ? (int) $row['late_minutes'] : 0;
            $counts['early_minutes'] += $record ? (int) $row['early_minutes'] : 0;
            if ($off) {
                $counts['calendar_half_days'] += 2;
                continue;
            }
            $counts['scheduled_days']++;
            if ($day <= $today) {
                $counts['elapsed_scheduled_days']++;
                $counts['elapsed_present_half_days'] += $status === 'present' ? 2 : (int) ($status === 'half_day');
            }
            $eligible = match ($status) {
                'present', 'paid_leave' => 2,
                'half_day' => 1,
                'missing' => $this->t->settings['attendance_policy'] === 'scheduled' ? 2 : 0,
                default => 0,
            };
            $counts['payable_half_days'] += $eligible;
            $counts['calendar_half_days'] += $eligible;
            if ($status === 'paid_leave') {
                $counts['paid_leave_minutes'] += (int) $this->shift($id, $day)['standard_minutes'];
            }
        }
        return $counts;
    }
}
