<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Services\Export;
use Nexora\Services\Insights;

final class WorkspaceController extends Controller
{
    public function dashboard(): void
    {
        $data = (new Insights($this->a))->dashboard($_GET);
        $audit = $this->a->can('audit.read') ? $this->t->db->all(
            'SELECT a.action,a.resource,a.created_at,u.name actor FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.organization_id=? ORDER BY a.id DESC LIMIT 6',
            [$this->t->id]
        ) : [];
        $this->page('workspace/dashboard','Overview',$data + ['audit'=>$audit,'userName'=>$this->app->user['name']],'overview');
    }

    public function analytics(): void
    {
        if (!(new Insights($this->a))->available()) { throw new Problem('Your role has no analytics reports.',403); }
        $this->page('workspace/analytics','Analytics',(new Insights($this->a))->dashboard($_GET),'analytics');
    }

    public function dashboardJson(): void
    {
        $data = (new Insights($this->a))->dashboard($_GET);
        $this->app->json(array_intersect_key($data,array_flip(['from','through','stats','trend','dept','payrollTrend','revenue','invoiceMix','leaveMix'])));
    }

    public function notifications(): void
    {
        $db = $this->t->db;
        $today = $this->t->today();
        $cutoff = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
        $user = $this->t->userId;
        $events = [];
        foreach ($db->all('SELECT id,name,holiday_date FROM holidays WHERE organization_id=? AND archived_at IS NULL AND holiday_date BETWEEN ? AND ?',[$this->t->id,$today,$cutoff]) as $row) {
            $events[] = ['holiday-' . $row['id'] . '-' . $row['holiday_date'],'Upcoming holiday',$row['name'] . ' · ' . date_label($row['holiday_date']),'/calendar'];
        }
        if ($this->a->can('billing.write')) {
            foreach ($db->all("SELECT id,number,due_date FROM invoices WHERE organization_id=? AND status IN ('issued','partially_paid') AND due_date<=? ORDER BY due_date LIMIT 100",[$this->t->id,$cutoff]) as $row) {
                $late = $row['due_date'] < $today;
                $events[] = [($late ? 'overdue-' : 'due-') . $row['id'] . '-' . $row['due_date'],
                    $late ? 'Overdue invoice' : 'Payment due soon',$row['number'] . ' · ' . date_label($row['due_date']),'/invoices/' . $row['id']];
            }
        }
        foreach ($events as [$key,$title,$body,$link]) {
            $db->query('INSERT INTO notifications (organization_id,user_id,event_key,title,body,link) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=notifications.id',
                [$this->t->id,$user,$key,$title,$body,$link]);
        }
        $unreadOnly = ($_GET['show'] ?? '') === 'unread';
        $rows = $db->all('SELECT * FROM notifications WHERE organization_id=? AND user_id=?' . ($unreadOnly ? ' AND read_at IS NULL' : '') . ' ORDER BY id DESC LIMIT 100',[$this->t->id,$user]);
        $this->page('workspace/notifications','Notifications',compact('rows','unreadOnly'),'notifications');
    }

    public function read(): void
    {
        $id = empty($_POST['notification_id']) ? null : Input::id($_POST['notification_id']);
        $this->t->db->query('UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE organization_id=? AND user_id=? AND read_at IS NULL AND (? IS NULL OR id=?)',
            [$this->t->id,$this->t->userId,$id,$id]);
        redirect('/notifications');
    }

    public function calendar(): void
    {
        $from = Input::month($_GET['month'] ?? substr($this->t->today(),0,7));
        $start = new DateTimeImmutable($from);
        $through = $start->format('Y-m-t');
        $events = [];
        $db = $this->t->db;
        foreach ($db->all('SELECT id,name,holiday_date FROM holidays WHERE organization_id=? AND archived_at IS NULL AND holiday_date BETWEEN ? AND ?',[$this->t->id,$from,$through]) as $r) {
            $events[$r['holiday_date']][] = [$r['name'],'holiday','/holidays/' . $r['id']];
        }
        [$scope,$args] = $this->a->employeeScope();
        foreach ($db->all("SELECT l.starts_on,l.ends_on,e.full_name FROM leave_requests l JOIN employees e ON e.organization_id=l.organization_id AND e.id=l.employee_id WHERE l.organization_id=? AND l.starts_on<=? AND l.ends_on>=? AND l.status IN ('approved','cancel_requested') AND $scope",[$this->t->id,$through,$from,...$args]) as $r) {
            foreach (\Nexora\Services\Schedule::days(max($from,$r['starts_on']),min($through,$r['ends_on'])) as $day) {
                $events[$day][] = [$r['full_name'] . ' · Leave','paid_leave','/leave'];
            }
        }
        if ($this->a->can('billing.write')) {
            foreach ($db->all("SELECT id,number,due_date FROM invoices WHERE organization_id=? AND due_date BETWEEN ? AND ? AND status IN ('issued','partially_paid')",[$this->t->id,$from,$through]) as $r) {
                $events[$r['due_date']][] = [$r['number'] . ' due','issued','/invoices/' . $r['id']];
            }
        }
        $this->page('workspace/calendar','Calendar',compact('start','from','through','events'),'calendar');
    }

    public function reports(): void
    {
        $insights = new Insights($this->a);
        $available = $insights->available();
        $key = $_GET['type'] ?? array_key_first($available);
        if (!is_string($key) || !isset($available[$key])) { throw new Problem('Your role does not have access to this report.',403); }
        $result = $insights->report($key,$_GET);
        $total = count($result['rows']);
        $pages = max(1,(int) ceil($total/25));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $result['rows'] = array_slice($result['rows'],($page-1)*25,25);
        $departments = $this->a->can('reports.workforce') || $this->a->can('payroll.read') ? $this->catalog->options('departments') : [];
        $employees = $this->a->role() === 'accountant' ? array_column($this->t->db->all('SELECT id,full_name FROM employees WHERE organization_id=? ORDER BY full_name',[$this->t->id]),'full_name','id') : $this->catalog->options('employees');
        $customers = $this->a->can('reports.finance') ? $this->catalog->options('customers') : [];
        $this->page('workspace/reports','Reports',$result + compact('key','available','total','pages','page','departments','employees','customers'),'reports');
    }

    public function reportExport(string $format): void
    {
        $key = Input::text($_GET,'type',50);
        $data = (new Insights($this->a))->report($key,$_GET);
        if ($format === 'print') {
            if (count($data['rows']) > 500) { throw new Problem('Narrow the filters to print up to 500 rows.'); }
            view_file('pdf/report',$data + ['organization'=>$this->t->org,'code'=>$this->t->currency(),'print'=>true]);
            return;
        }
        (new Export($this->t))->report($key,$data,$format);
    }

    public function search(): void
    {
        $q = Input::text($_GET,'q',80,false) ?? '';
        if (mb_strlen($q) < 2) { $this->app->json(['results'=>[]]); return; }
        $db = $this->t->db;
        $like = "%$q%";
        $results = [];
        if ($this->a->can('workforce.read')) {
            [$scope,$args] = $this->a->employeeScope();
            foreach ($db->all("SELECT id,full_name,code FROM employees e WHERE organization_id=? AND archived_at IS NULL AND $scope AND (full_name LIKE ? OR code LIKE ?) ORDER BY full_name LIMIT 5",[$this->t->id,...$args,$like,$like]) as $row) {
                $results[] = ['label'=>$row['full_name'],'detail'=>'Employee · ' . $row['code'],'path'=>'/employees/' . $row['id']];
            }
        }
        if ($this->a->can('billing.write')) {
            foreach ($db->all('SELECT id,name FROM customers WHERE organization_id=? AND archived_at IS NULL AND (name LIKE ? OR code LIKE ?) ORDER BY name LIMIT 4',[$this->t->id,$like,$like]) as $row) {
                $results[] = ['label'=>$row['name'],'detail'=>'Customer','path'=>'/customers/' . $row['id']];
            }
            foreach ($db->all('SELECT i.id,i.number,c.name FROM invoices i JOIN customers c ON c.organization_id=i.organization_id AND c.id=i.customer_id WHERE i.organization_id=? AND (i.number LIKE ? OR c.name LIKE ?) ORDER BY i.id DESC LIMIT 4',[$this->t->id,$like,$like]) as $row) {
                $results[] = ['label'=>$row['number'] ?? 'Draft invoice','detail'=>'Invoice · ' . $row['name'],'path'=>'/invoices/' . $row['id']];
            }
        }
        $this->app->json(compact('results'));
    }
}
