<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Services\Compensation;
use Nexora\Services\Export;
use Nexora\Services\Files;
use Nexora\Services\Payroll;
use Nexora\Services\Schedule;

final class PayrollController extends Controller
{
    public function index(): void
    {
        $rows = $this->t->db->all(
            'SELECT r.*,COALESCE(SUM(p.net_minor),0) net,COUNT(p.id) people FROM payroll_runs r
             LEFT JOIN payroll_entries p ON p.organization_id=r.organization_id AND p.payroll_run_id=r.id
             WHERE r.organization_id=? GROUP BY r.id ORDER BY r.period DESC',[$this->t->id]
        );
        $this->page('payroll/index','Payroll',compact('rows'),'payroll');
    }

    public function create(): void
    {
        $id = $this->payroll()->create(Input::month($_POST['month'] ?? null));
        flash('Payroll draft created.');
        redirect("/payroll/$id");
    }

    private function payroll(): Payroll { return new Payroll($this->t,new Schedule($this->t)); }

    public function show(string $record): void
    {
        $id = (int) $record;
        $run = $this->t->find('payroll_runs',$id);
        $entries = $this->t->db->all('SELECT * FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? ORDER BY employee_name',[$this->t->id,$id]);
        $components = [];
        foreach ($this->t->db->all('SELECT c.* FROM payroll_entry_components c JOIN payroll_entries p ON p.organization_id=c.organization_id AND p.id=c.payroll_entry_id WHERE c.organization_id=? AND p.payroll_run_id=? ORDER BY c.id',[$this->t->id,$id]) as $row) {
            $components[$row['payroll_entry_id']][] = $row;
        }
        $this->page('payroll/show',date_label($run['period'],'F Y') . ' payroll',compact('id','run','entries','components'),'payroll');
    }

    public function act(string $record,string $action): void
    {
        $id = (int) $record;
        $this->a->require(match($action) {
            'approve','return','cancel','reopen'=>'payroll.approve',
            'pay'=>'payroll.pay',
            default=>'payroll.prepare'
        });
        $payroll = $this->payroll();
        match($action) {
            'calculate'=>$payroll->calculate($id),
            'adjust'=>$payroll->adjust($id,$_POST),
            default=>$payroll->transition($id,$action,Input::text($_POST,'reason',250,false)),
        };
        flash('Payroll updated.');
        redirect("/payroll/$id");
    }

    public function salary(): void
    {
        $employees = $this->catalog->options('employees');
        $employee = empty($_GET['employee_id']) ? null : $this->a->employee(Input::id($_GET['employee_id']));
        $args = [$this->t->id];
        $filter = '';
        if ($employee) {
            $filter = ' AND s.employee_id=?';
            $args[] = $employee['id'];
        }
        $rows = $this->t->db->all("SELECT s.*,e.full_name,e.code FROM salary_structures s JOIN employees e ON e.organization_id=s.organization_id AND e.id=s.employee_id WHERE s.organization_id=? $filter ORDER BY s.effective_on DESC,e.full_name LIMIT 150",$args);
        $this->page('payroll/salary','Salary structures',compact('employees','employee','rows'),'salary');
    }

    public function saveSalary(): void
    {
        $id = Input::id($_POST['employee_id'] ?? null);
        $this->a->employee($id);
        (new Compensation($this->t))->save($id,$_POST);
        flash('Salary structure added.');
        redirect(route('/salary',['employee_id'=>$id]));
    }

    public function payslips(): void
    {
        $all = $this->a->can('payroll.read');
        $rows = $this->slipRows($all ? null : $this->a->employeeId());
        $this->page('payroll/payslips','Payslips',compact('rows'),'payslips');
    }

    private function slipRows(?int $employee = null, ?int $id = null, ?int $run = null): array
    {
        return $this->t->db->all(
            "SELECT s.id slip_id,p.*,r.period,r.currency,r.status FROM payslips s JOIN payroll_entries p ON p.organization_id=s.organization_id AND p.id=s.payroll_entry_id
             JOIN payroll_runs r ON r.organization_id=p.organization_id AND r.id=p.payroll_run_id
             WHERE s.organization_id=? AND r.status IN ('approved','paid') AND (? IS NULL OR p.employee_id=?)
             AND (? IS NULL OR s.id=?) AND (? IS NULL OR r.id=?) ORDER BY r.period DESC,p.employee_name",
            [$this->t->id,$employee,$employee,$id,$id,$run,$run]
        );
    }

    private function slipData(array $row): array
    {
        return ['row'=>$row,'organization'=>$this->t->org,'logo'=>(new Files($this->t))->image($this->t->org['logo_id'] ? (int) $this->t->org['logo_id'] : null,'brand'),
            'components'=>$this->t->db->all('SELECT * FROM payroll_entry_components WHERE organization_id=? AND payroll_entry_id=? ORDER BY id',[$this->t->id,$row['id']])];
    }

    public function slip(string $record,string $format): void
    {
        $employee = $this->a->can('payroll.read') ? null : $this->a->employeeId();
        $row = $this->slipRows($employee,(int) $record)[0] ?? throw new Problem('Payslip unavailable.',404);
        $data = $this->slipData($row);
        if ($format === 'print') { view_file('pdf/payslip',$data + ['print'=>true]); return; }
        (new Export($this->t))->pdf('payslip-' . $row['employee_code'] . '-' . substr($row['period'],0,7),'pdf/payslip',$data);
    }

    public function batch(string $record): void
    {
        $rows = $this->slipRows(null,null,(int) $record);
        if (!$rows) { throw new Problem('There are no released payslips in this run.',404); }
        if (count($rows) > 250) { throw new Problem('The batch limit is 250 payslips. Download individual PDFs for a larger run.'); }
        $file = tempnam(sys_get_temp_dir(),'nexora-payslips-');
        try {
            $zip = new \ZipArchive();
            if ($zip->open($file,\ZipArchive::OVERWRITE) !== true) { throw new Problem('Could not create payslip archive.',500); }
            $export = new Export($this->t);
            foreach ($rows as $row) {
                $zip->addFromString('payslip-' . $row['employee_id'] . '.pdf',$export->renderPdf('pdf/payslip',$this->slipData($row)));
            }
            if (!$zip->close()) { throw new Problem('Could not finish payslip archive.',500); }
            $body = file_get_contents($file);
        } finally {
            @unlink($file);
        }
        Export::send('payslips-' . substr($rows[0]['period'],0,7) . '.zip','application/zip',$body);
    }

    public function register(): void
    {
        $period = Input::month($_GET['month'] ?? substr($this->t->today(),0,7));
        $end = (new DateTimeImmutable($period))->format('Y-m-t');
        $db = $this->t->db;
        $employees = $db->all('SELECT * FROM employees WHERE organization_id=? AND joining_date<=? AND (end_date IS NULL OR end_date>=?) ORDER BY full_name LIMIT 1001',[$this->t->id,$end,$period]);
        if (count($employees) > 1000) { throw new Problem('Attendance register export supports up to 1,000 employees per organization. Use the reporting center for smaller exports.'); }
        $run = $db->one("SELECT * FROM payroll_runs WHERE organization_id=? AND period=? AND status IN ('calculated','pending_approval','approved','paid')",[$this->t->id,$period]);
        $payroll = $run ? $db->all('SELECT employee_code ID,employee_name Employee,gross_minor Gross,deductions_minor Deductions,net_minor Net FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? ORDER BY employee_name',[$this->t->id,$run['id']]) : [];
        $deductions = $run ? $db->all("SELECT p.employee_code ID,p.employee_name Employee,c.label Deduction,c.amount_minor Amount FROM payroll_entry_components c JOIN payroll_entries p ON p.organization_id=c.organization_id AND p.id=c.payroll_entry_id WHERE c.organization_id=? AND p.payroll_run_id=? AND c.kind='deduction' ORDER BY p.employee_name,c.id",[$this->t->id,$run['id']]) : [];
        $overtime = $run ? $db->all("SELECT p.employee_code ID,p.employee_name Employee,p.overtime_minutes Minutes,COALESCE(c.amount_minor,0) Amount FROM payroll_entries p LEFT JOIN payroll_entry_components c ON c.organization_id=p.organization_id AND c.payroll_entry_id=p.id AND c.kind='earning' AND c.label='Overtime' AND c.reason IS NULL WHERE p.organization_id=? AND p.payroll_run_id=? ORDER BY p.employee_name",[$this->t->id,$run['id']]) : [];
        $register = $summaries = $liveOvertime = [];
        $schedule = new Schedule($this->t);
        foreach ($employees as $person) {
            $id = (int) $person['id'];
            $marked = array_column($db->all('SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND work_date BETWEEN ? AND ? AND approved=1',[$this->t->id,$id,$period,$end]),null,'work_date');
            $leave = $schedule->leaveMap($id,$period,$end);
            $header = ['ID'=>$person['code'],'Employee'=>$person['full_name']];
            $row = $header;
            foreach (Schedule::days($period,$end) as $day) {
                $row[$day] = ($day < $person['joining_date'] || ($person['end_date'] && $day > $person['end_date'])) ? '' : status_label($schedule->offStatus($id,$day) ?? $leave[$day] ?? $marked[$day]['status'] ?? 'missing');
            }
            $register[] = $row;
            $summary = $schedule->summary($person,$period,$end,$marked,$leave);
            $summaries[] = $header + ['Scheduled'=>$summary['scheduled_days'],'Present'=>$summary['present'],'Absent'=>$summary['absent'],'Half days'=>$summary['half_day'],'Paid leave'=>$summary['paid_leave'],'Unpaid leave'=>$summary['unpaid_leave']];
            $liveOvertime[] = $header + ['Minutes'=>$summary['overtime_minutes']];
        }
        $sheets = [];
        foreach (['Attendance Register'=>$register,'Employee Summary'=>$summaries,'Payroll Summary'=>$payroll,'Overtime Summary'=>$run ? $overtime : $liveOvertime,'Deductions'=>$deductions] as $title=>$rows) {
            $sheets[$title] = ['title'=>$title,'rows'=>$rows,'money'=>['Gross','Deductions','Net','Amount'],'from'=>$period,'through'=>$end];
        }
        (new Export($this->t))->workbook('attendance-payroll-' . substr($period,0,7),$sheets);
    }
}
