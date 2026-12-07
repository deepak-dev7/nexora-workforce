<?php
declare(strict_types=1);
namespace Nexora\Services;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Policies\Access;

final class Insights
{
    public const REPORTS = [
        'attendance' => 'Attendance register','absent' => 'Absence report','late' => 'Late arrivals','overtime' => 'Overtime',
        'employees' => 'Employee directory','departments' => 'Department distribution','joining' => 'Employee joining','leave' => 'Leave balances',
        'payroll' => 'Payroll summary','salary' => 'Employee salary statement','deductions' => 'Payroll deductions',
        'department-payroll' => 'Department payroll','overtime-pay' => 'Overtime payments','payroll-status' => 'Payroll payment status',
        'sales' => 'Sales invoices','outstanding' => 'Customer outstanding','payments' => 'Payment collections',
        'expenses' => 'Expenses','revenue' => 'Monthly invoiced sales','cash' => 'Cash receipts and operating expenses',
    ];
    public const WORKFORCE = ['attendance','absent','late','overtime','employees','departments','joining','leave'];
    public const PAYROLL = ['payroll','salary','deductions','department-payroll','overtime-pay','payroll-status'];

    public function __construct(private readonly Access $access) {}

    public function available(): array
    {
        $keys = [];
        if ($this->access->can('reports.workforce')) { $keys = [...$keys, ...self::WORKFORCE]; }
        if ($this->access->can('payroll.read')) { $keys = [...$keys, ...self::PAYROLL]; }
        if ($this->access->can('reports.finance')) { $keys = [...$keys, ...array_diff(array_keys(self::REPORTS), self::WORKFORCE, self::PAYROLL)]; }
        return array_intersect_key(self::REPORTS, array_flip($keys));
    }

    public function range(array $query): array
    {
        $today = new DateTimeImmutable($this->access->tenant->today());
        $period = Input::choice($query['range'] ?? 'month', ['today','week','month','previous','custom'], 'date range');
        [$from,$through] = match ($period) {
            'today' => [$today->format('Y-m-d'),$today->format('Y-m-d')],
            'week' => [$today->modify('-6 days')->format('Y-m-d'),$today->format('Y-m-d')],
            'previous' => [$today->modify('first day of last month')->format('Y-m-d'),$today->modify('last day of last month')->format('Y-m-d')],
            'custom' => [Input::date($query['from'] ?? null), Input::date($query['through'] ?? null)],
            default => [$today->format('Y-m-01'),$today->format('Y-m-t')],
        };
        if ($from > $through || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($through))->days > 366) {
            throw new Problem('Select a valid date range of up to 367 days.');
        }
        return [$from,$through,$period];
    }

    public function dashboard(array $query): array
    {
        $t = $this->access->tenant;
        $db = $t->db;
        [$from,$through,$range] = $this->range($query);
        $today = $t->today();
        $schedule = new Schedule($t);
        [$scope,$params] = $this->access->employeeScope();
        $workforce = $this->access->can('workforce.read');
        $finance = $this->access->can('reports.finance');
        $payroll = $this->access->can('payroll.read');
        $staff = $db->all(
            "SELECT e.*,d.name department FROM employees e LEFT JOIN departments d ON d.organization_id=e.organization_id AND d.id=e.department_id
             WHERE e.organization_id=? AND e.joining_date<=? AND (e.end_date IS NULL OR e.end_date>=?) AND $scope ORDER BY e.full_name",
            [$t->id, max($today,$through), min($from,$today), ...$params]
        );
        $stats = ['employees'=>0,'present'=>0,'absent'=>0,'leave'=>0,'scheduled'=>0,'attendance_rate'=>0,'payroll'=>0,'invoiced'=>0,'outstanding'=>0,'expenses'=>0,'received'=>0];
        $dept = $absent = $trend = $revenue = $payrollTrend = $invoiceMix = [];
        $leaveMix = ['Paid'=>0,'Unpaid'=>0];
        foreach (Schedule::days($from, $through) as $day) {
            $trend[$day] = ['present'=>0,'absent'=>0,'overtime'=>0,'leave'=>0];
        }
        foreach ($staff as $employee) {
            $id = (int) $employee['id'];
            $statusToday = null;
            $history = array_column($db->all(
                'SELECT work_date,status,worked_minutes,overtime_minutes FROM attendance WHERE organization_id=? AND employee_id=? AND approved=1 AND work_date BETWEEN ? AND ?',
                [$t->id,$id,min($from,$today),max($today,$through)]
            ), null, 'work_date');
            $leave = $schedule->leaveMap($id, min($from,$today), max($today,$through));
            if ($employee['joining_date'] <= $today && (!$employee['end_date'] || $employee['end_date'] >= $today)) {
                $stats['employees']++;
                $label = $employee['department'] ?? 'Unassigned';
                $dept[$label] = ($dept[$label] ?? 0) + 1;
                $statusToday = $schedule->offStatus($id,$today) ?? $leave[$today] ?? $history[$today]['status'] ?? 'missing';
                $stats['present'] += (int) in_array($statusToday, ['present','half_day'], true);
                $stats['absent'] += (int) ($statusToday === 'absent');
                $stats['leave'] += (int) in_array($statusToday, ['paid_leave','unpaid_leave'], true);
                if ($statusToday === 'absent') { $absent[] = $employee; }
            }
            foreach (Schedule::days(max($from,$employee['joining_date']), min($through,$today,$employee['end_date'] ?? $through)) as $day) {
                $off = $schedule->offStatus($id,$day);
                $status = $off ?? $leave[$day] ?? $history[$day]['status'] ?? 'missing';
                $trend[$day]['present'] += (int) in_array($status, ['present','half_day'], true);
                $trend[$day]['absent'] += (int) ($status === 'absent');
                $trend[$day]['leave'] += (int) in_array($status, ['paid_leave','unpaid_leave'], true);
                $trend[$day]['overtime'] += (int) ($history[$day]['overtime_minutes'] ?? 0);
                $leaveMix['Paid'] += (int) ($status === 'paid_leave');
                $leaveMix['Unpaid'] += (int) ($status === 'unpaid_leave');
                $stats['scheduled'] += (int) ($off === null);
                $stats['attendance_rate'] += $status === 'present' ? 2 : ($status === 'half_day' ? 1 : 0);
            }
        }
        $stats['attendance_rate'] = $stats['scheduled'] ? round(100 * $stats['attendance_rate'] / (2 * $stats['scheduled']), 1) : 0;
        $approved = "status IN ('approved','paid')";
        $issued = "status IN ('issued','partially_paid','paid')";
        $payruns = $upcoming = $unpaid = [];
        if ($payroll) {
            $payrollFilter = (new DateTimeImmutable($from))->format('Y-m-01');
            $stmt = "SELECT r.id,r.period,r.status,COALESCE(SUM(p.net_minor),0) AS total, COUNT(p.id) AS employees
                     FROM payroll_runs r LEFT JOIN payroll_entries p ON p.organization_id=r.organization_id AND p.payroll_run_id=r.id
                     WHERE r.organization_id=? AND r.period BETWEEN ? AND ? AND r.$approved GROUP BY r.id,r.period,r.status ORDER BY r.period";
            $payruns = $db->all($stmt, [$t->id,$payrollFilter,$through]);
            $stats['payroll'] = array_sum(array_column($payruns,'total'));
            $payrollTrend = array_column($payruns,'total','period');
        }
        if ($finance) {
            $stats['invoiced'] = (int) $db->scalar("SELECT COALESCE(SUM(total_minor),0) FROM invoices WHERE organization_id=? AND document_date BETWEEN ? AND ? AND $issued", [$t->id,$from,$through]);
            $stats['outstanding'] = (int) $db->scalar("SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices WHERE organization_id=? AND $issued", [$t->id]);
            $stats['received'] = (int) $db->scalar('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE organization_id=? AND paid_on BETWEEN ? AND ? AND reversed_at IS NULL', [$t->id,$from,$through]);
            $expense = "FROM expenses x JOIN expense_categories c ON c.organization_id=x.organization_id AND c.id=x.category_id
                        WHERE x.organization_id=? AND x.expense_date BETWEEN ? AND ? AND x.status='approved' AND x.archived_at IS NULL AND c.payroll_related=0";
            $stats['expenses'] = (int) $db->scalar("SELECT COALESCE(SUM(x.amount_minor),0) $expense", [$t->id,$from,$through]);
            $sales = array_column($db->all("SELECT DATE_FORMAT(document_date,'%Y-%m') period,SUM(total_minor) total FROM invoices WHERE organization_id=? AND document_date BETWEEN ? AND ? AND $issued GROUP BY period", [$t->id,$from,$through]), 'total', 'period');
            $cost = array_column($db->all("SELECT DATE_FORMAT(x.expense_date,'%Y-%m') period,SUM(x.amount_minor) total $expense GROUP BY period", [$t->id,$from,$through]), 'total', 'period');
            $receipt = array_column($db->all("SELECT DATE_FORMAT(paid_on,'%Y-%m') period,SUM(amount_minor) total FROM payments WHERE organization_id=? AND paid_on BETWEEN ? AND ? AND reversed_at IS NULL GROUP BY period", [$t->id,$from,$through]), 'total', 'period');
            for ($m = new DateTimeImmutable(substr($from,0,7) . '-01'); $m->format('Y-m-d') <= $through; $m = $m->modify('+1 month')) {
                $key = $m->format('Y-m');
                $revenue[$m->format('M Y')] = ['sales' => (int) ($sales[$key] ?? 0), 'expenses' => (int) ($cost[$key] ?? 0), 'received' => (int) ($receipt[$key] ?? 0)];
            }
            foreach ($db->all("SELECT * FROM invoices WHERE organization_id=? AND document_date BETWEEN ? AND ? AND $issued", [$t->id,$from,$through]) as $invoice) {
                $key = status_label(Billing::status($invoice,$today));
                $invoiceMix[$key] = ($invoiceMix[$key] ?? 0) + 1;
            }
            $unpaid = $db->all("SELECT i.*,c.name customer FROM invoices i JOIN customers c ON c.organization_id=i.organization_id AND c.id=i.customer_id WHERE i.organization_id=? AND i.status IN ('issued','partially_paid') ORDER BY i.due_date LIMIT 5", [$t->id]);
            $upcoming = $db->all("SELECT id,number,due_date,total_minor-paid_minor outstanding FROM invoices WHERE organization_id=? AND status IN ('issued','partially_paid') AND due_date>=? ORDER BY due_date LIMIT 5", [$t->id,$today]);
        }
        $holidays = $db->all('SELECT * FROM holidays WHERE organization_id=? AND archived_at IS NULL AND holiday_date>=? ORDER BY holiday_date LIMIT 5', [$t->id,$today]);
        $pending = $this->access->can('leave.review') ? $db->all("SELECT l.id,l.starts_on,l.ends_on,e.full_name FROM leave_requests l JOIN employees e ON e.organization_id=l.organization_id AND e.id=l.employee_id WHERE l.organization_id=? AND l.status='pending' AND $scope ORDER BY l.id DESC LIMIT 5", [$t->id,...$params]) : [];
        return compact('from','through','range','today','stats','trend','dept','absent','payrollTrend','revenue','invoiceMix','leaveMix','upcoming','unpaid','payruns','holidays','pending','workforce','finance','payroll');
    }

    public function report(string $key, array $filters, int $limit = 10001): array
    {
        if (!isset($this->available()[$key])) {
            throw new Problem('You do not have access to this report.', 403);
        }
        $t = $this->access->tenant;
        $db = $t->db;
        [$from,$through] = $this->range($filters);
        [$scope,$employeeScope] = $this->access->employeeScope();
        $department = empty($filters['department_id']) ? 0 : Input::id($filters['department_id']);
        $employee = empty($filters['employee_id']) ? 0 : Input::id($filters['employee_id']);
        $customer = empty($filters['customer_id']) ? 0 : Input::id($filters['customer_id']);
        $q = Input::text($filters,'q',100,false);
        $empWhere = "e.organization_id=? AND $scope AND (?=0 OR e.department_id=?) AND (?=0 OR e.id=?) AND (? IS NULL OR e.full_name LIKE ? OR e.code LIKE ?)";
        $empArgs = [$t->id,...$employeeScope,$department,$department,$employee,$employee,$q,"%$q%","%$q%"];
        $employeeFrom = ' FROM employees e LEFT JOIN departments d ON d.organization_id=e.organization_id AND d.id=e.department_id';
        $join = ' JOIN employees e ON e.organization_id=a.organization_id AND e.id=a.employee_id';
        $rows = [];
        $limit = min(10001,max(1,$limit));
        $order = ($filters['sort'] ?? '') === 'ascending' ? 'ASC' : 'DESC';
        if (in_array($key, ['attendance','absent','late','overtime'], true)) {
            $extra = match($key) {'absent'=>" AND a.status='absent'",'late'=>' AND a.late_minutes>0','overtime'=>' AND a.overtime_minutes>0',default=>''};
            $rows = $db->all("SELECT a.work_date Date,e.code ID,e.full_name Employee,a.status Status,a.worked_minutes Minutes,a.overtime_minutes Overtime,a.late_minutes Late,a.early_minutes Early
                FROM attendance a $join WHERE $empWhere AND a.work_date BETWEEN ? AND ? AND a.approved=1 $extra ORDER BY a.work_date $order,e.full_name LIMIT $limit",
                [...$empArgs,$from,$through]);
        } elseif ($key === 'departments') {
            $rows = $db->all("SELECT COALESCE(d.name,'Unassigned') Department,COUNT(*) Employees $employeeFrom WHERE $empWhere AND e.archived_at IS NULL GROUP BY d.name ORDER BY Department $order LIMIT $limit", $empArgs);
        } elseif (in_array($key, ['employees','joining'], true)) {
            $date = $key === 'joining' ? ' AND e.joining_date BETWEEN ? AND ?' : '';
            $rows = $db->all("SELECT e.code ID,e.full_name Employee,d.name Department,e.employment_type Employment,e.employment_status Status,e.joining_date Joined,e.email Email
                $employeeFrom WHERE $empWhere $date ORDER BY e.full_name $order LIMIT $limit", $key === 'joining' ? [...$empArgs,$from,$through] : $empArgs);
        } elseif ($key === 'leave') {
            $service = new Leave($t,new Schedule($t));
            $employees = $db->all("SELECT e.id,e.code,e.full_name $employeeFrom WHERE $empWhere ORDER BY e.full_name $order LIMIT $limit", $empArgs);
            $types = $db->all('SELECT id,name,annual_days FROM leave_types WHERE organization_id=? AND archived_at IS NULL ORDER BY name', [$t->id]);
            $year = (int) substr($through,0,4);
            foreach ($employees as $person) {
                foreach ($types as $type) {
                    if (count($rows) >= $limit) { break 2; }
                    $balance = $service->balance((int) $person['id'],(int) $type['id'],$year,(int) $type['annual_days']);
                    $rows[] = ['ID'=>$person['code'],'Employee'=>$person['full_name'],'Category'=>$type['name'],'Year'=>$year,
                        'Allocated'=>$balance['allocated'],'Used'=>$balance['used'],'Remaining'=>$balance['remaining']];
                }
            }
        } elseif (in_array($key, self::PAYROLL, true)) {
            $floor = substr($from,0,7) . '-01';
            $filtersSql = " r.organization_id=? AND r.period BETWEEN ? AND ? AND r.status IN ('approved','paid')
                AND (?=0 OR p.employee_id=?) AND (?=0 OR e.department_id=?) AND (? IS NULL OR p.employee_name LIKE ? OR p.employee_code LIKE ?)";
            $base = "FROM payroll_runs r JOIN payroll_entries p ON p.organization_id=r.organization_id AND p.payroll_run_id=r.id
                     JOIN employees e ON e.organization_id=p.organization_id AND e.id=p.employee_id";
            $where = "WHERE $filtersSql";
            $params = [$t->id,$floor,$through,$employee,$employee,$department,$department,$q,"%$q%","%$q%"];
            $sql = match($key) {
                'department-payroll' => "SELECT r.period Period,p.department_name Department,COUNT(*) Employees,SUM(p.net_minor) Net $base $where GROUP BY r.period,p.department_name ORDER BY r.period $order",
                'deductions','overtime-pay' => "SELECT r.period Period,p.employee_name Employee,c.label Component,c.amount_minor Amount $base
                  JOIN payroll_entry_components c ON c.organization_id=p.organization_id AND c.payroll_entry_id=p.id $where AND "
                  . ($key === 'deductions' ? "c.kind='deduction'" : "c.kind='earning' AND c.label='Overtime'") . " ORDER BY r.period $order,p.employee_name",
                'payroll-status' => "SELECT r.period Period,r.status Status,COUNT(*) Employees,SUM(p.net_minor) Net,r.paid_at Paid $base $where GROUP BY r.period,r.status,r.paid_at ORDER BY r.period $order",
                default => "SELECT r.period Period,p.employee_code ID,p.employee_name Employee,p.department_name Department,p.gross_minor Gross,p.deductions_minor Deductions,p.net_minor Net,r.status Status $base $where ORDER BY r.period $order,p.employee_name",
            };
            $rows = $db->all("$sql LIMIT $limit", $params);
        } elseif ($key === 'expenses') {
            $rows = $db->all("SELECT x.expense_date Date,x.title Expense,c.name Category,x.amount_minor Amount,x.method Method,x.status Status
                FROM expenses x JOIN expense_categories c ON c.organization_id=x.organization_id AND c.id=x.category_id
                WHERE x.organization_id=? AND x.expense_date BETWEEN ? AND ? AND x.archived_at IS NULL AND (? IS NULL OR x.title LIKE ?) ORDER BY x.expense_date $order LIMIT $limit",
                [$t->id,$from,$through,$q,"%$q%"]);
        } elseif ($key === 'cash') {
            $rows = $db->all("SELECT DATE_FORMAT(z.recorded,'%Y-%m') Period,SUM(z.receipt) Receipts,SUM(z.cost) Expenses FROM (
                SELECT p.paid_on recorded,p.amount_minor receipt,0 cost FROM payments p JOIN invoices i ON i.organization_id=p.organization_id AND i.id=p.invoice_id
                WHERE p.organization_id=? AND p.paid_on BETWEEN ? AND ? AND p.reversed_at IS NULL AND (?=0 OR i.customer_id=?)
                UNION ALL SELECT x.expense_date,0,x.amount_minor FROM expenses x JOIN expense_categories c ON c.organization_id=x.organization_id AND c.id=x.category_id
                WHERE x.organization_id=? AND x.expense_date BETWEEN ? AND ? AND x.status='approved' AND x.archived_at IS NULL AND c.payroll_related=0
                ) z GROUP BY Period ORDER BY Period $order LIMIT $limit", [$t->id,$from,$through,$customer,$customer,$t->id,$from,$through]);
        } else {
            $base = 'FROM invoices i JOIN customers c ON c.organization_id=i.organization_id AND c.id=i.customer_id';
            $common = "i.organization_id=? AND (?=0 OR i.customer_id=?) AND (? IS NULL OR c.name LIKE ? OR i.number LIKE ?) AND i.status IN ('issued','partially_paid','paid')";
            $bind = [$t->id,$customer,$customer,$q,"%$q%","%$q%"];
            $dated = "$common AND i.document_date BETWEEN ? AND ?";
            $sql = match($key) {
                'outstanding' => "SELECT c.code ID,c.name Customer,c.opening_minor Opening,SUM(i.total_minor-i.paid_minor) Outstanding FROM customers c LEFT JOIN invoices i ON i.organization_id=c.organization_id AND i.customer_id=c.id AND i.status IN ('issued','partially_paid','paid') WHERE c.organization_id=? AND (?=0 OR c.id=?) AND (? IS NULL OR c.name LIKE ? OR c.code LIKE ?) GROUP BY c.id,c.code,c.name,c.opening_minor HAVING (c.opening_minor+COALESCE(SUM(i.total_minor-i.paid_minor),0))>0 ORDER BY c.name $order",
                'payments' => "SELECT p.paid_on Date,i.number Invoice,c.name Customer,p.method Method,p.reference Reference,p.amount_minor Amount $base
                    JOIN payments p ON p.organization_id=i.organization_id AND p.invoice_id=i.id WHERE $common AND p.paid_on BETWEEN ? AND ? AND p.reversed_at IS NULL ORDER BY p.paid_on $order",
                'revenue' => "SELECT DATE_FORMAT(i.document_date,'%Y-%m') Period,COUNT(*) Invoices,SUM(i.total_minor) Invoiced $base WHERE $dated GROUP BY Period ORDER BY Period $order",
                default => "SELECT i.document_date Date,i.number Invoice,c.name Customer,i.status Status,i.total_minor Invoiced,i.paid_minor Received,i.total_minor-i.paid_minor Outstanding $base WHERE $dated ORDER BY i.document_date $order",
            };
            $rows = $db->all("$sql LIMIT $limit", $key === 'outstanding' ? $bind : [...$bind,$from,$through]);
        }
        $money = ['Gross','Deductions','Net','Amount','Opening','Invoiced','Received','Receipts','Expenses','Outstanding'];
        return ['title'=>self::REPORTS[$key], 'rows'=>$rows, 'money'=>$money, 'from'=>$from, 'through'=>$through];
    }
}
