<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Services\Export;
use Nexora\Services\Files;

final class CatalogController extends Controller
{
    public function index(string $module): void
    {
        $def = $this->catalog->definition($module);
        $list = $this->catalog->list($module,$_GET);
        $options = $this->listLabels($def[7]);
        $this->page('catalog/index',$def[0],compact('module','def','list','options'),$module);
    }

    private function listLabels(array $fields): array
    {
        $options = [];
        foreach ($fields as $key => $field) {
            if ($field[1] !== 'ref') { continue; }
            $table = $field[2];
            $label = $table === 'employees' ? 'full_name' : 'name';
            if ($table === 'employees' && $this->a->role() === 'supervisor') {
                $options[$key] = $this->catalog->options($table);
            } else {
                $options[$key] = array_column($this->t->db->all("SELECT id,$label FROM $table WHERE organization_id=?", [$this->t->id]),$label,'id');
            }
        }
        return $options;
    }

    public function form(string $module, string $record = '0'): void
    {
        $def = $this->catalog->definition($module);
        $this->a->require($def[3]);
        $id = (int) $record;
        $row = $id ? $this->catalog->find($module,$id) : match ($module) {
            'employees' => ['joining_date'=>$this->t->today(),'employment_status'=>'active'],
            'shifts' => ['start_time'=>'09:00','end_time'=>'18:00','break_minutes'=>60,'grace_minutes'=>10,'standard_minutes'=>480,'overtime_enabled'=>1,'workdays'=>$this->t->settings['workdays']],
            'holidays' => ['holiday_date'=>$this->t->today()],
            'customers' => ['payment_days'=>30,'opening_minor'=>0],
            'expenses' => ['expense_date'=>$this->t->today()],
            default => [],
        };
        $options = [];
        foreach ($def[7] as $key => $field) {
            if ($field[1] === 'ref') {
                $options[$key] = $this->catalog->options($field[2]);
                if (!empty($row[$key]) && !isset($options[$key][$row[$key]])) {
                    $row[$key] = null;
                }
            }
        }
        $this->page('catalog/form',($id ? 'Edit ' : 'New ') . strtolower($def[1]),compact('module','def','row','options','id'),$module);
    }

    public function save(string $module, string $record = '0'): void
    {
        $id = $this->catalog->save($module,(int) $record,$_POST,$_FILES['attachment'] ?? []);
        flash($this->catalog->definition($module)[1] . ' saved.');
        redirect("/$module/$id");
    }

    public function archive(string $module,string $record,string $action): void
    {
        $this->catalog->archive($module,(int) $record,$action === 'restore');
        flash($action === 'restore' ? 'Record restored.' : 'Record archived.');
        redirect("/$module/$record");
    }

    public function profile(): void
    {
        if (!$this->a->employeeId()) {
            $this->page('error','Employee profile',['message'=>'Your account has no linked employee profile.','errorCode'=>null],'profile');
            return;
        }
        $this->employeePage($this->a->employee($this->a->employeeId()),true);
    }

    public function show(string $module,string $record): void
    {
        $id = (int) $record;
        $row = $this->catalog->find($module,$id);
        if ($module === 'employees') {
            $this->employeePage($row,false);
            return;
        }
        $def = $this->catalog->definition($module);
        $options = $this->listLabels($def[7]);
        $invoices = $quotes = $payments = [];
        if ($module === 'customers') {
            $db = $this->t->db;
            $invoices = $db->all('SELECT * FROM invoices WHERE organization_id=? AND customer_id=? ORDER BY id DESC',[$this->t->id,$id]);
            $quotes = $db->all('SELECT * FROM quotations WHERE organization_id=? AND customer_id=? ORDER BY id DESC LIMIT 30',[$this->t->id,$id]);
            $payments = $db->all('SELECT p.*,i.number FROM payments p JOIN invoices i ON i.organization_id=p.organization_id AND i.id=p.invoice_id WHERE p.organization_id=? AND i.customer_id=? ORDER BY p.id DESC LIMIT 30',[$this->t->id,$id]);
        }
        $this->page('catalog/show',$row[$def[5]],compact('module','row','def','id','options','invoices','quotes','payments'),$module);
    }

    private function employeePage(array $row,bool $self): void
    {
        $id = (int) $row['id'];
        $db = $this->t->db;
        $params = [$this->t->id,$id];
        $org = $this->t->id;
        $dept = $row['department_id'] ? $this->t->find('departments',(int) $row['department_id'])['name'] : null;
        $designation = $row['designation_id'] ? $this->t->find('designations',(int) $row['designation_id'])['name'] : null;
        $shift = $db->one('SELECT s.name,a.effective_on FROM shift_assignments a JOIN shifts s ON s.organization_id=a.organization_id AND s.id=a.shift_id WHERE a.organization_id=? AND a.employee_id=? AND a.effective_on<=? ORDER BY a.effective_on DESC LIMIT 1',[...$params,$this->t->today()]);
        $attendance = $db->all('SELECT * FROM attendance WHERE organization_id=? AND employee_id=? ORDER BY work_date DESC LIMIT 10',$params);
        $canPrivate = $this->a->can('workforce.write') || $id === $this->a->employeeId();
        $files = $canPrivate ? $db->all('SELECT d.id,d.label,f.filename,f.bytes FROM employee_documents d JOIN files f ON f.organization_id=d.organization_id AND f.id=d.file_id WHERE d.organization_id=? AND d.employee_id=? ORDER BY d.id DESC',$params) : [];
        $salary = $this->a->can('salary.write') ? $db->all('SELECT * FROM salary_structures WHERE organization_id=? AND employee_id=? ORDER BY effective_on DESC',$params) : [];
        $leaves = $db->all('SELECT l.*,s.name FROM leave_requests l JOIN leave_types s ON s.organization_id=l.organization_id AND s.id=l.leave_type_id WHERE l.organization_id=? AND l.employee_id=? ORDER BY l.starts_on DESC LIMIT 10',$params);
        $slips = ($this->a->can('payroll.read') || $id === $this->a->employeeId()) ? $db->all(
            "SELECT s.id,r.period,r.status,p.net_minor,r.currency FROM payslips s JOIN payroll_entries p ON p.organization_id=s.organization_id AND p.id=s.payroll_entry_id
             JOIN payroll_runs r ON r.organization_id=p.organization_id AND r.id=p.payroll_run_id WHERE s.organization_id=? AND p.employee_id=? AND r.status IN ('approved','paid') ORDER BY r.period DESC LIMIT 10",$params
        ) : [];
        $activity = $this->a->can('workforce.write') ? $db->all("SELECT action,created_at FROM audit_logs WHERE organization_id=? AND resource IN ('employee','employees') AND resource_id=? ORDER BY id DESC LIMIT 15",$params) : [];
        $shifts = $this->a->can('workforce.write') ? $this->catalog->options('shifts') : [];
        $this->page('catalog/employee',$row['full_name'],compact('row','id','self','dept','designation','shift','attendance','files','salary','leaves','slips','activity','shifts','canPrivate'),$self ? 'profile' : 'employees');
    }

    public function assignShift(string $record): void
    {
        $id = (int) $record;
        $shift = $this->t->find('shifts',Input::id($_POST['shift_id'] ?? null));
        $day = Input::date($_POST['effective_on'] ?? null);
        if ($shift['archived_at']) { throw new Problem('Choose an active shift.'); }
        $this->t->db->transaction(function () use ($id,$shift,$day) {
            $person = $this->a->employee($id,true);
            if ($day < $person['joining_date']) { throw new Problem('A shift cannot start before employment.'); }
            $this->t->insert('shift_assignments',['employee_id'=>$id,'shift_id'=>$shift['id'],'effective_on'=>$day]);
            $this->t->audit('shift.assigned','employee',$id,['effective_on'=>$day]);
        });
        flash('Shift assigned.');
        redirect("/employees/$id");
    }

    public function document(string $record): void
    {
        $id = (int) $record;
        $employee = $this->a->employee($id);
        $label = Input::text($_POST,'label',150);
        $this->t->db->transaction(function () use ($employee,$label) {
            $file = (new Files($this->t))->store($_FILES['file'] ?? [],'employee');
            $this->t->insert('employee_documents',['employee_id'=>$employee['id'],'file_id'=>$file,'label'=>$label]);
            $this->t->audit('document.uploaded','employee',(int) $employee['id']);
        });
        flash('Employee document uploaded.');
        redirect("/employees/$id");
    }

    public function getDocument(string $record): void
    {
        $file = $this->t->find('employee_documents',(int) $record);
        if (!$this->a->can('workforce.write') && (int) $file['employee_id'] !== $this->a->employeeId()) {
            throw new Problem('Document unavailable.',404);
        }
        (new Files($this->t))->download((int) $file['file_id'],'employee');
    }

    public function photo(string $record): void
    {
        $person = $this->a->employee((int) $record);
        if (!$person['photo_id']) { throw new Problem('Photo unavailable.',404); }
        (new Files($this->t))->download((int) $person['photo_id'],'photo',true);
    }

    public function expenseFile(string $record): void
    {
        $row = $this->t->find('expenses',(int) $record);
        (new Files($this->t))->download((int) $row['file_id'],'expense');
    }

    public function approveExpense(string $record,string $action): void
    {
        $id = (int) $record;
        $this->t->db->transaction(function () use ($id,$action) {
            $row = $this->t->find('expenses',$id,true);
            if ($row['status'] !== 'pending' || $row['archived_at']) { throw new Problem('This expense is unavailable for review.',409); }
            $reason = Input::text($_POST,'reason',250,$action === 'reject');
            $status = $action === 'approve' ? 'approved' : 'rejected';
            $this->t->update('expenses',$id,['status'=>$status]);
            $this->t->audit('expense.' . $status,'expense',$id,$reason ? ['reason'=>$reason] : []);
        });
        flash('Expense reviewed.');
        redirect("/expenses/$id");
    }

    public function template(): void
    {
        Export::send('nexora-employees-template.csv','text/csv; charset=UTF-8',"code,full_name,joining_date,employment_type,email,phone,employment_status\r\n");
    }

    public function import(): void
    {
        $count = $this->catalog->importEmployees($_FILES['csv'] ?? []);
        flash("$count employee records imported.");
        redirect('/employees');
    }
}
