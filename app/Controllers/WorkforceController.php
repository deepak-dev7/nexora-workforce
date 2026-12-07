<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Services\Attendance;
use Nexora\Services\Leave;
use Nexora\Services\Schedule;

final class WorkforceController extends Controller
{
    private function schedule(): Schedule { return new Schedule($this->t); }

    public function register(): void
    {
        $from = Input::month($_GET['month'] ?? substr($this->t->today(),0,7));
        $through = (new DateTimeImmutable($from))->format('Y-m-t');
        $month = substr($from,0,7);
        $days = iterator_to_array(Schedule::days($from,$through),false);
        [$scope,$params] = $this->a->employeeScope();
        $department = empty($_GET['department_id']) ? 0 : Input::id($_GET['department_id']);
        $q = Input::text($_GET,'q',100,false);
        $args = [$this->t->id,$through,$from,...$params,$department,$department,$q,"%$q%","%$q%"];
        $where = "e.organization_id=? AND e.joining_date<=? AND (e.end_date IS NULL OR e.end_date>=?) AND $scope AND (?=0 OR e.department_id=?) AND (? IS NULL OR e.full_name LIKE ? OR e.code LIKE ?)";
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) FROM employees e WHERE $where",$args);
        $pages = max(1,(int) ceil($total / 25));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $offset = ($page-1)*25;
        $employees = $this->t->db->all("SELECT e.* FROM employees e WHERE $where ORDER BY e.full_name LIMIT 25 OFFSET $offset",$args);
        $schedule = $this->schedule();
        $grid = $summaries = [];
        foreach ($employees as $person) {
            $id = (int) $person['id'];
            $history = array_column($this->t->db->all('SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND work_date BETWEEN ? AND ?',[$this->t->id,$id,$from,$through]),null,'work_date');
            $leave = $schedule->leaveMap($id,$from,$through);
            $summaries[$id] = $schedule->summary($person,$from,$through,$history,$leave);
            foreach ($days as $day) {
                $off = $schedule->offStatus($id,$day);
                $row = $history[$day] ?? [];
                $eligible = $day >= $person['joining_date'] && (!$person['end_date'] || $day <= $person['end_date']);
                $future = $day > $this->t->today();
                $grid[$id][$day] = ['status'=>$eligible ? ($off ?? $leave[$day] ?? $row['status'] ?? 'missing') : 'outside', 'row'=>$row,'editable'=>$eligible && !$future];
            }
        }
        $departments = $this->a->can('attendance.read') ? $this->catalog->options('departments') : [];
        $this->page('workforce/attendance','Attendance',compact('month','days','employees','grid','summaries','departments','total','pages','page','q','department'),'attendance');
    }

    public function mark(): void
    {
        $id = Input::id($_POST['employee_id'] ?? null);
        $this->a->employee($id);
        $rowId = (new Attendance($this->t,$this->schedule()))->mark($id,$_POST);
        if ($this->app->jsonRequest()) {
            $this->app->json(['id'=>$rowId,'message'=>'Attendance saved.']);
            return;
        }
        flash('Attendance saved.');
        redirect(route('/attendance',['month'=>substr((string) $_POST['work_date'],0,7)]));
    }

    public function bulk(): void
    {
        $day = Input::date($_POST['work_date'] ?? null);
        $status = Input::choice($_POST['status'] ?? null,Attendance::MARKABLE,'attendance status');
        $reason = Input::text($_POST,'reason',250);
        $ids = $_POST['employees'] ?? [];
        if (($_POST['scope'] ?? 'selected') === 'all') {
            [$where,$args] = $this->a->employeeScope();
            $ids = array_column($this->t->db->all("SELECT id FROM employees e WHERE e.organization_id=? AND e.joining_date<=? AND (e.end_date IS NULL OR e.end_date>=?) AND $where ORDER BY e.id LIMIT 1001",[$this->t->id,$day,$day,...$args]),'id');
        }
        if (!is_array($ids) || count($ids) > 1000 || !$ids || ($_POST['confirm'] ?? '') !== '1') {
            throw new Problem('Select up to 1,000 employees and confirm the bulk change.');
        }
        $ids = array_unique(array_map([Input::class,'id'],$ids));
        sort($ids);
        $schedule = $this->schedule();
        $attendance = new Attendance($this->t,$schedule);
        $count = $this->t->db->transaction(function () use ($day,$status,$reason,$ids,$attendance,$schedule) {
            $count = 0;
            foreach ($ids as $id) {
                $person = $this->a->employee($id,true);
                if ($person['joining_date'] > $day || ($person['end_date'] && $person['end_date'] < $day)
                    || $schedule->offStatus($id,$day) || $schedule->leaveMap($id,$day,$day)) {
                    continue;
                }
                $current = $this->t->db->one('SELECT check_in,check_out FROM attendance WHERE organization_id=? AND employee_id=? AND work_date=?',[$this->t->id,$id,$day]);
                $keep = in_array($status,['present','half_day'],true);
                $attendance->write($id,$day,$status,$keep ? ($current['check_in'] ?? null) : null,$keep ? ($current['check_out'] ?? null) : null,$reason);
                $count++;
            }
            return $count;
        });
        flash("$count attendance records saved.");
        redirect(route('/attendance',['month'=>substr($day,0,7)]));
    }

    public function clock(string $action): void
    {
        if (!$this->a->employeeId()) { throw new Problem('Link an employee profile to use the clock.',403); }
        (new Attendance($this->t,$this->schedule()))->clock($this->a->employeeId(),$action);
        flash('Check-' . $action . ' recorded for review.');
        redirect('/attendance');
    }

    public function leave(): void
    {
        [$scope,$params] = $this->a->employeeScope();
        $table = "FROM leave_requests l JOIN employees e ON e.organization_id=l.organization_id AND e.id=l.employee_id
                  JOIN leave_types t ON t.organization_id=l.organization_id AND t.id=l.leave_type_id WHERE l.organization_id=? AND $scope";
        $bind = [$this->t->id,...$params];
        $filter = $_GET['status'] ?? '';
        if ($filter !== '') {
            $table .= ' AND l.status=?';
            $bind[] = Input::choice($filter,['pending','approved','rejected','cancel_requested','cancelled'],'leave status');
        }
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) $table",$bind);
        $pages = max(1,(int) ceil($total/20));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $offset = 20*($page-1);
        $rows = $this->t->db->all("SELECT l.*,e.full_name,t.name leave_type $table ORDER BY l.id DESC LIMIT 20 OFFSET $offset",$bind);
        $types = $this->t->db->all('SELECT * FROM leave_types WHERE organization_id=? AND archived_at IS NULL ORDER BY name',[$this->t->id]);
        $employees = $this->a->can('workforce.write') ? $this->catalog->options('employees') : [];
        $balance = [];
        $year = (int) substr($this->t->today(),0,4);
        if ($this->a->employeeId()) {
            $leave = new Leave($this->t,$this->schedule());
            foreach ($types as $type) {
                if ($type['paid']) { $balance[$type['name']] = $leave->balance($this->a->employeeId(),(int) $type['id'],$year,(int) $type['annual_days']); }
            }
        }
        $this->page('workforce/leave','Leave management',compact('rows','types','employees','balance','year','page','pages','total','filter'),'leave');
    }

    public function requestLeave(): void
    {
        $id = $this->a->can('workforce.write') && !empty($_POST['employee_id']) ? Input::id($_POST['employee_id']) : $this->a->employeeId();
        if (!$id) { throw new Problem('Link an employee profile before requesting leave.',403); }
        $this->a->employee($id);
        (new Leave($this->t,$this->schedule()))->request($id,$_POST);
        flash('Leave request submitted.');
        redirect('/leave');
    }

    public function decide(string $record,string $action): void
    {
        $id = (int) $record;
        $row = $this->t->find('leave_requests',$id);
        $this->a->employee((int) $row['employee_id']);
        $own = (int) $row['employee_id'] === $this->a->employeeId();
        if (!$own || $action !== 'cancel' || $row['status'] === 'cancel_requested') {
            $this->a->require('leave.review');
        }
        if ($this->a->role() === 'supervisor' && $own && $action !== 'cancel') {
            throw new Problem('A manager must review your own leave.',403);
        }
        if ($row['status'] === 'cancel_requested' && $own && !$this->a->can('workforce.write')) {
            throw new Problem('A manager must review your cancellation.',403);
        }
        $transition = $action !== 'cancel' ? $action : match ($row['status']) {
            'pending' => 'withdraw',
            'approved' => 'request_cancel',
            'cancel_requested' => 'confirm_cancel',
            default => throw new Problem('This leave request cannot be cancelled.',409),
        };
        (new Leave($this->t,$this->schedule()))->transition($id,$transition,Input::text($_POST,'reason',500,false) ?? '');
        flash('Leave request updated.');
        redirect('/leave');
    }

    public function allocate(): void
    {
        $employee = $this->a->employee(Input::id($_POST['employee_id'] ?? null));
        $type = $this->t->find('leave_types',Input::id($_POST['leave_type_id'] ?? null));
        $year = Input::integer($_POST['year'] ?? null,1900,2199,'Year');
        $days = Input::integer($_POST['days'] ?? null,0,366,'Allocated days');
        $this->t->db->transaction(function () use ($employee,$type,$year,$days) {
            $this->t->find('employees',(int) $employee['id'],true);
            $existing = (new Leave($this->t,$this->schedule()))->balance((int) $employee['id'],(int) $type['id'],$year,(int) $type['annual_days']);
            if ($days < $existing['used']) { throw new Problem('Allocation cannot be lower than approved leave.'); }
            $this->t->db->query('INSERT INTO leave_balances (organization_id,employee_id,leave_type_id,balance_year,allocated_days) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE allocated_days=?',
                [$this->t->id,$employee['id'],$type['id'],$year,$days,$days]);
            $this->t->audit('leave.allocation_updated','employee',(int) $employee['id'],['year'=>$year,'days'=>$days]);
        });
        flash('Leave allocation saved.');
        redirect('/leave');
    }
}
