<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use DateTimeImmutable;
use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Services\Billing;
use Nexora\Services\Export;
use Nexora\Services\Files;

final class BillingController extends Controller
{
    private function billing(): Billing { return new Billing($this->t); }

    public function index(string $module): void
    {
        $quote = $module === 'quotations';
        $status = Input::text($_GET,'status',30,false);
        $q = Input::text($_GET,'q',100,false);
        $date = $this->t->today();
        $base = "FROM $module d JOIN customers c ON c.organization_id=d.organization_id AND c.id=d.customer_id WHERE d.organization_id=?
                 AND (? IS NULL OR d.number LIKE ? OR c.name LIKE ?)";
        $params = [$this->t->id,$q,"%$q%","%$q%"];
        if ($status) {
            $statuses = $quote ? ['draft','sent','accepted','rejected','expired','converted'] : ['draft','issued','partially_paid','paid','overdue','cancelled'];
            Input::choice($status,$statuses,'document status');
            if ($status === 'overdue') {
                $base .= " AND d.due_date<? AND d.status IN ('issued','partially_paid')";
                $params[] = $date;
            } elseif ($status === 'expired') {
                $base .= " AND (d.status='expired' OR (d.status='sent' AND d.due_date<?))";
                $params[] = $date;
            } else {
                $base .= ' AND d.status=?';
                $params[] = $status;
                if (in_array($status,['issued','partially_paid','sent'],true)) {
                    $base .= ' AND d.due_date>=?';
                    $params[] = $date;
                }
            }
        }
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) $base",$params);
        $pages = max(1,(int) ceil($total/15));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $offset = 15*($page-1);
        $rows = $this->t->db->all("SELECT d.*,c.name customer $base ORDER BY d.document_date DESC,d.id DESC LIMIT 15 OFFSET $offset",$params);
        $summary = $quote ? [] : $this->t->db->one("SELECT COALESCE(SUM(total_minor),0) invoiced,COALESCE(SUM(paid_minor),0) paid,COALESCE(SUM(total_minor-paid_minor),0) outstanding FROM invoices WHERE organization_id=? AND status IN ('issued','partially_paid','paid')",[$this->t->id]);
        $this->page('billing/index',ucfirst($module),compact('module','quote','rows','summary','q','status','total','pages','page','date'),$module);
    }

    public function form(string $module,string $record = '0'): void
    {
        $id = (int) $record;
        $quote = $module === 'quotations';
        $customers = $this->t->db->all('SELECT id,name,payment_days FROM customers WHERE organization_id=? AND archived_at IS NULL ORDER BY name',[$this->t->id]);
        $row = $id ? $this->t->find($module,$id) : ['document_date'=>$this->t->today(),'due_date'=>(new DateTimeImmutable($this->t->today()))->modify('+30 days')->format('Y-m-d'),
            'customer_id'=>empty($_GET['customer_id']) ? null : Input::id($_GET['customer_id']), 'terms'=>$this->t->settings['invoice_terms']];
        if ($id && $row['status'] !== 'draft') { throw new Problem('Only drafts can be edited.',409); }
        $items = $id ? $this->billing()->items($quote,$id) : [
            ['quantity_milli'=>1000,'price_minor'=>0,'discount_bps'=>0,'tax_bps'=>$this->t->settings['default_tax_bps'],'unit'=>'unit','description'=>'']
        ];
        $this->page('billing/form',($id ? 'Edit ' : 'New ') . ($quote?'quotation':'invoice'),compact('id','module','quote','customers','row','items'),$module);
    }

    public function save(string $module,string $record = '0'): void
    {
        $id = $this->billing()->save($module === 'quotations',(int) $record,$_POST);
        flash('Draft saved.');
        redirect("/$module/$id");
    }

    public function show(string $module,string $record): void
    {
        $id = (int) $record;
        $quote = $module === 'quotations';
        $data = $this->docData($module,$id);
        $row = $data['row'];
        $payments = $quote ? [] : $this->t->db->all('SELECT * FROM payments WHERE organization_id=? AND invoice_id=? ORDER BY paid_on DESC,id DESC',[$this->t->id,$id]);
        $this->page('billing/show',$row['number'] ?? ($quote ? 'Draft quotation' : 'Draft invoice'),$data + compact('payments','id','module'),$module);
    }

    private function docData(string $module,int $id): array
    {
        $quote = $module === 'quotations';
        $billing = $this->billing();
        $row = $this->t->find($module,$id);
        $items = $billing->items($quote,$id);
        $customer = $row['customer_snapshot'] ? json_decode($row['customer_snapshot'],true,512,JSON_THROW_ON_ERROR) : $this->t->find('customers',(int) $row['customer_id']);
        $brand = $row['organization_snapshot'] ? json_decode($row['organization_snapshot'],true,512,JSON_THROW_ON_ERROR) : $billing->brand();
        $files = new Files($this->t);
        $logo = $files->image(!empty($brand['logo_id']) ? (int) $brand['logo_id'] : null,'brand');
        $signature = $files->image(!empty($brand['signature_id']) ? (int) $brand['signature_id'] : null,'signature');
        $status = Billing::status($row,$this->t->today(),$quote);
        $outstanding = $quote || $status === 'cancelled' ? 0 : (int) $row['total_minor'] - (int) $row['paid_minor'];
        return compact('quote','row','items','customer','brand','logo','signature','status','outstanding');
    }

    public function act(string $module,string $record,string $action): void
    {
        $quote = $module === 'quotations';
        $id = (int) $record;
        if ($action === 'convert' || $action === 'duplicate') {
            if ($action === 'convert' && !$quote) { throw new Problem('Choose a quotation to convert.',404); }
            $new = $this->billing()->duplicate($quote,$id,$action === 'convert');
            flash($action === 'convert' ? 'Quotation converted to an invoice draft.' : 'Draft duplicated.');
            redirect('/' . ($action === 'convert' ? 'invoices' : $module) . '/' . $new);
        }
        $this->billing()->transition($quote,$id,$action,Input::text($_POST,'reason',250,false));
        flash('Document updated.');
        redirect("/$module/$id");
    }

    public function document(string $module,string $record,string $format): void
    {
        $data = $this->docData($module,(int) $record);
        if ($format === 'print') { view_file('pdf/billing',$data + ['print'=>true]); return; }
        (new Export($this->t))->pdf($data['row']['number'] ?? $module . '-draft-' . $record,'pdf/billing',$data);
    }

    public function pay(string $record): void
    {
        $this->billing()->payment((int) $record,$_POST);
        flash('Payment recorded.');
        redirect("/invoices/$record");
    }

    public function reverse(string $record): void
    {
        $reason = Input::text($_POST,'reason',250);
        $this->billing()->reverse((int) $record,$reason);
        flash('Payment reversed.');
        redirect('/payments');
    }

    public function payments(): void
    {
        $q = Input::text($_GET,'q',100,false);
        $base = 'FROM payments p JOIN invoices i ON i.organization_id=p.organization_id AND i.id=p.invoice_id
                 JOIN customers c ON c.organization_id=i.organization_id AND c.id=i.customer_id WHERE p.organization_id=? AND (? IS NULL OR i.number LIKE ? OR p.reference LIKE ? OR c.name LIKE ?)';
        $params = [$this->t->id,$q,"%$q%","%$q%","%$q%"];
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) $base",$params);
        $pages = max(1,(int) ceil($total/20));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $offset = ($page-1)*20;
        $rows = $this->t->db->all("SELECT p.*,i.number,i.currency,c.name customer $base ORDER BY p.paid_on DESC,p.id DESC LIMIT 20 OFFSET $offset",$params);
        $this->page('billing/payments','Payments',compact('rows','q','total','page','pages'),'payments');
    }

    public function receipt(string $record): void
    {
        $payment = $this->t->find('payments',(int) $record);
        $invoice = $this->t->find('invoices',(int) $payment['invoice_id']);
        $customer = json_decode($invoice['customer_snapshot'] ?? '{}',true,512,JSON_THROW_ON_ERROR);
        $organization = $this->t->org;
        (new Export($this->t))->pdf('receipt-' . $record,'pdf/receipt',compact('payment','invoice','customer','organization'));
    }
}
