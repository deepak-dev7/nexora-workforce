<?php
declare(strict_types=1);

use Nexora\Repositories\Tenant;
use Nexora\Services\{Accounts,Schedule};
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$db = require dirname(__DIR__) . '/bootstrap/app.php';
if (!str_ends_with(env('DB_DATABASE'),'_test') || env('APP_ENV') !== 'test') {
    throw new RuntimeException('The HTTP suite requires APP_ENV=test and a disposable database ending in _test.');
}

final class TestBrowser
{
    public string $csrf = '';
    private string $cookies;

    public function __construct(private readonly string $base)
    {
        $this->cookies = tempnam(sys_get_temp_dir(),'nexora-http-');
    }

    public function __destruct() { @unlink($this->cookies); }

    public function request(string $path,?array $data = null,int $status = 200,bool $token = true,bool $multipart = false): array
    {
        $curl = curl_init($this->base . $path);
        $headers = [];
        curl_setopt_array($curl,[
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>45,
            CURLOPT_COOKIEFILE=>$this->cookies,CURLOPT_COOKIEJAR=>$this->cookies,
            CURLOPT_HEADERFUNCTION=>static function($curl,$line) use (&$headers): int {
                if (str_contains($line,':')) {
                    [$name,$value]=explode(':',$line,2);
                    $headers[strtolower($name)]=trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($data !== null) {
            if ($token) { $data=['_csrf'=>$this->csrf]+$data; }
            curl_setopt($curl,CURLOPT_POST,true);
            curl_setopt($curl,CURLOPT_POSTFIELDS,$multipart?$data:http_build_query($data));
        }
        $body = curl_exec($curl);
        if ($body === false) { throw new RuntimeException(curl_error($curl)); }
        $code = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($code !== $status) {
            throw new RuntimeException(($data === null?'GET ':'POST ') . "$path returned $code, expected $status: " . mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($body))),-400));
        }
        if (preg_match('/name="_csrf" value="([a-f0-9]{64})"/',$body,$match)) {
            $this->csrf = $match[1];
        }
        return [$body,$headers];
    }

    public function login(string $email,string $password): void
    {
        $this->request('/login');
        [, $headers]=$this->request('/login',['email'=>$email,'password'=>$password],303);
        assertSameValue('/',$headers['location'],'Login redirects to dashboard');
        $this->request('/');
    }
}

$base = rtrim(getenv('NEXORA_TEST_URL'),'/');
$suffix = bin2hex(random_bytes(4));
$password = 'Nexora-test-' . bin2hex(random_bytes(10)) . ' ';
$adminEmail = "admin-$suffix@example.test";
$browser = new TestBrowser($base);
$browser->request('/',null,303);
$browser->request('/api/search?q=test',null,401);

$setupToken=env('APP_SETUP_TOKEN');
if ($setupToken && !(int)$db->scalar('SELECT COUNT(*) FROM organizations')) {
    $browser->request('/setup');
    $browser->request('/setup',[
        'name'=>"Atlas QA $suffix",'category'=>'Manufacturing','owner_name'=>'Atlas Test Administrator',
        'administrator_email'=>$adminEmail,'password'=>$password,'password_confirmation'=>$password,
        'setup_token'=>'invalid','workdays'=>[1,2,3,4,5],
    ],403);
    [, $set] = $browser->request('/setup',[
        'name'=>"Atlas QA $suffix",'category'=>'Manufacturing','owner_name'=>'Atlas Test Administrator',
        'administrator_email'=>$adminEmail,'password'=>$password,'password_confirmation'=>$password,
        'setup_token'=>$setupToken,'workdays'=>[1,2,3,4,5],
    ],303);
    assertSameValue('/',$set['location'],'Onboarding redirects to overview');
    $adminId=(int)$db->scalar('SELECT id FROM users WHERE email=?',[$adminEmail]);
    $orgA=(int)$db->scalar('SELECT organization_id FROM organization_memberships WHERE user_id=?',[$adminId]);
} else {
    $orgA=(new Accounts($db))->createOrganization(['name'=>"Atlas QA $suffix",'category'=>'Manufacturing','owner_name'=>'Atlas Test Administrator','workdays'=>[1,2,3,4,5]]);
    $adminId=$db->insert('users',['name'=>'Atlas Test Administrator','email'=>$adminEmail,'password_hash'=>password_hash($password,PASSWORD_DEFAULT)]);
    $db->insert('organization_memberships',['organization_id'=>$orgA,'user_id'=>$adminId,'role_id'=>'admin']);
}
$orgB=(new Accounts($db))->createOrganization(['name'=>"Boreal QA $suffix",'category'=>'Services','owner_name'=>'Boreal Test Administrator']);
$browser->request('/logout',null,405);
$browser=new TestBrowser($base);
$browser->request('/setup',null,404);
$browser->login($adminEmail,$password);
assertSameValue(true,(int)$db->scalar('SELECT COUNT(*) FROM login_attempts WHERE user_id=? AND successful=1',[$adminId])>0,'Successful sign-in history');
$testAccount="unknown-$suffix@example.test";
$testIp='test-client-' . $suffix;
$accounts=new Accounts($db);
for ($attempt=0; $attempt<9; $attempt++) {
    try {
        $accounts->verify($testAccount,$password,$testIp);
        throw new RuntimeException('An unknown account authenticated');
    } catch (Nexora\Http\Problem $error) {
        assertSameValue($attempt===8?429:401,$error->status,'Login rate limit');
    }
}
$browser->request('/switch',['organization_id'=>$orgB],403);
$t = new Tenant($db,$orgA,$adminId);
$other = new Tenant($db,$orgB);
$period = (new DateTimeImmutable($t->today()))->modify('first day of last month');
$month = $period->format('Y-m');
$first = $period->modify('next monday')->format('Y-m-d');
$second = (new DateTimeImmutable($first))->modify('+1 day')->format('Y-m-d');
$third = (new DateTimeImmutable($first))->modify('+2 days')->format('Y-m-d');
$foreignEmployee=$other->insert('employees',['code'=>'B01','full_name'=>'Boreal Private Employee','joining_date'=>$period->format('Y-m-d'),'employment_type'=>'permanent']);
$foreignCustomer=$other->insert('customers',['code'=>'BC1','name'=>'Boreal Private Account','payment_days'=>30]);
$foreignInvoice=$other->insert('invoices',['customer_id'=>$foreignCustomer,'document_date'=>$first,'due_date'=>$second,'currency'=>'INR','subtotal_minor'=>1000,'tax_minor'=>0,'total_minor'=>1000]);
foreach (["/employees/$foreignEmployee","/customers/$foreignCustomer","/invoices/$foreignInvoice","/invoices/$foreignInvoice/pdf"] as $path) { $browser->request($path,null,404); }
$browser->request('/api/attendance',['employee_id'=>$foreignEmployee,'work_date'=>$first,'status'=>'present'],404);
[$search]=$browser->request('/api/search?q=Boreal');
assertSameValue([],json_decode($search,true)['results'],'Tenant search excludes other organizations');
$browser->request('/employees/save',[
    'code'=>'A01','full_name'=>'Atlas Monthly Employee','joining_date'=>$period->format('Y-m-d'),
    'employment_type'=>'permanent','employment_status'=>'active',
],419,false);
$employeeIds=[];
foreach(['monthly','daily','hourly'] as $i=>$kind){
    [, $created]=$browser->request('/employees/save',[
        'code'=>'A0'.($i+1),'full_name'=>'Atlas '.ucfirst($kind).' Employee','joining_date'=>$period->format('Y-m-d'),
        'employment_type'=>'permanent','employment_status'=>'active',
    ],303);
    $employeeIds[$kind]=(int) basename($created['location']);
}
$monthly=$employeeIds['monthly']; $daily=$employeeIds['daily']; $hourly=$employeeIds['hourly'];
$browser->request("/employees/$monthly");
$png=tempnam(sys_get_temp_dir(),'nx-image-');
try {
    $image=imagecreatetruecolor(20,20);
    imagepng($image,$png);
    imagedestroy($image);
    $browser->request("/employees/$monthly/documents",['label'=>'QA Private Document','file'=>new CURLFile($png,'image/png','fixture.png')],303,true,true);
} finally { @unlink($png); }
$privateFile=$db->one('SELECT d.id,f.disk_key FROM employee_documents d JOIN files f ON f.organization_id=d.organization_id AND f.id=d.file_id WHERE d.organization_id=? AND d.employee_id=?',[$orgA,$monthly]);
[$attachment]=$browser->request('/employee-files/'.$privateFile['id']);
assertSameValue("\x89PNG",substr($attachment,0,4),'Private upload returns the original image');
$browser->request('/storage/uploads/'.$privateFile['disk_key'],null,404);
$browser->request('/shifts/save',[
    'name'=>'Test overnight','start_time'=>'22:00','end_time'=>'07:00','workdays'=>[1,2,3,4,5],
    'break_minutes'=>60,'grace_minutes'=>10,'standard_minutes'=>480,'overtime_enabled'=>'1',
],303);
$shift=(int)$db->scalar('SELECT id FROM shifts WHERE organization_id=? AND name=?',[$t->id,'Test overnight']);
$browser->request("/employees/$hourly/shift",['shift_id'=>$shift,'effective_on'=>$period->format('Y-m-d')],303);
foreach($employeeIds as $kind=>$employee){
    $request=['employee_id'=>$employee,'work_date'=>$first,'status'=>$kind==='daily'?'half_day':'present'];
    if($kind==='hourly'){$request+=['check_in'=>'22:00','check_out'=>'07:00','next_day'=>'1'];}
    $browser->request('/api/attendance',$request);
    $browser->request('/api/attendance',$request,422);
    $browser->request('/api/attendance',$request+['reason'=>'Reviewed by test administrator']);
}
assertSameValue(3,(int)$db->scalar('SELECT COUNT(*) FROM attendance WHERE organization_id=?',[$orgA]),'Attendance write keeps unique day records');
$closed = $db->one('SELECT * FROM attendance WHERE organization_id=? AND employee_id=?',[$orgA,$hourly]);
assertSameValue(480,(int)$closed['worked_minutes'],'Overnight shift subtracts its one-hour break');
assertSameValue($second . ' 07:00:00',$closed['check_out'],'Overnight checkout belongs to the next calendar date');
assertSameValue(3,(int)$db->scalar('SELECT COUNT(*) FROM attendance_adjustments WHERE organization_id=?',[$orgA]),'Attendance audit entries recorded');
$type=(int)$db->scalar('SELECT id FROM leave_types WHERE organization_id=? AND name=?',[$orgA,'Casual leave']);
$leave=['employee_id'=>$daily,'leave_type_id'=>$type,'starts_on'=>$second,'ends_on'=>$second,'reason'=>'Test paid leave'];
$browser->request('/leave',$leave,303);
$browser->request('/leave',$leave,409);
$leaveId=(int)$db->scalar('SELECT id FROM leave_requests WHERE organization_id=?',[$orgA]);
$browser->request("/leave/$leaveId/approve",[],303);
foreach(['monthly'=>'26000.00','daily'=>'1000.00','hourly'=>'200.00'] as $kind=>$rate){
    $browser->request('/salary',['employee_id'=>$employeeIds[$kind],'effective_on'=>$month,'salary_type'=>$kind,'rate'=>$rate],303);
}
[, $payrollHeaders]=$browser->request('/payroll',['month'=>$month],303);
$run=(int)basename($payrollHeaders['location']);
$browser->request('/payroll',['month'=>$month],409);
$browser->request("/payroll/$run/calculate",[],303);
$dailyEntry=$db->one('SELECT * FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? AND employee_id=?',[$orgA,$run,$daily]);
assertSameValue(150000,(int)$dailyEntry['net_minor'],'Daily half day plus full paid leave');
$hourlyEntry=$db->one('SELECT * FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? AND employee_id=?',[$orgA,$run,$hourly]);
assertSameValue(160000,(int)$hourlyEntry['net_minor'],'Hourly wage times recorded hours');
$monthlyEntry=$db->one('SELECT * FROM payroll_entries WHERE organization_id=? AND payroll_run_id=? AND employee_id=?',[$orgA,$run,$monthly]);
assertSameValue(Nexora\Domain\Money::ratio(2600000,(int)$monthlyEntry['scheduled_days']),(int)$monthlyEntry['net_minor'],'Monthly salary proration');
$browser->request("/payroll/$run/adjust",['entry_id'=>$dailyEntry['id'],'kind'=>'earning','label'=>'Bonus','amount'=>'25.00','reason'=>'Approved test adjustment'],303);
$browser->request("/payroll/$run/submit",[],303);
$browser->request("/payroll/$run/approve",[],303);
$browser->request("/payroll/$run/pay",[],303);
$browser->request("/payroll/$run/calculate",[],409);
$browser->request('/salary',['employee_id'=>$daily,'effective_on'=>substr($t->today(),0,7),'salary_type'=>'daily','rate'=>'1200.00'],303);
assertSameValue(152500,(int)$db->scalar('SELECT net_minor FROM payroll_entries WHERE organization_id=? AND id=?',[$orgA,$dailyEntry['id']]),'Finalized payroll remains stable after rate changes');
$slip=(int)$db->scalar('SELECT id FROM payslips WHERE organization_id=? AND payroll_entry_id=?',[$orgA,$dailyEntry['id']]);
[$pdf]=$browser->request("/payslips/$slip/pdf");
assertSameValue('%PDF-',substr($pdf,0,5),'Individual payslip PDF');
[$batch]=$browser->request("/payroll/$run/payslips.zip");
assertSameValue('PK',substr($batch,0,2),'Batch ZIP download');
[$excel]=$browser->request("/payroll/register.xlsx?month=$month");
$excelFile=tempnam(sys_get_temp_dir(),'nexora-xlsx-');
try {
    file_put_contents($excelFile,$excel);
    $book=IOFactory::createReader('Xlsx')->load($excelFile);
    assertSameValue(['Attendance Register','Employee Summary','Payroll Summary','Overtime Summary','Deductions'],$book->getSheetNames(),'Workbook sheet names');
    assertSameValue(DataType::TYPE_NUMERIC,$book->getSheetByName('Payroll Summary')->getCell('E6')->getDataType(),'Payroll XLSX stores numeric amounts');
} finally { @unlink($excelFile); }

$employeeEmail="employee-$suffix@example.test";
$browser->request('/users',['name'=>'QA Employee Login','email'=>$employeeEmail,'password'=>$password,'role_id'=>'employee','employee_id'=>$daily,'active'=>'1'],303);
$employee=new TestBrowser($base);
$employee->login($employeeEmail,$password);
$employee->request('/profile');
$employee->request('/employees',null,403);
$employee->request('/invoices',null,403);
$employee->request('/reports/export/csv?type=payroll',null,403);
$employee->request("/payslips/$slip/pdf");
$another=(int)$db->scalar('SELECT id FROM payslips WHERE organization_id=? AND id<>? LIMIT 1',[$orgA,$slip]);
$employee->request("/payslips/$another/pdf",null,404);
$employee->request('/employee-files/'.$privateFile['id'],null,404);
$employee->request('/api/attendance',['employee_id'=>$daily,'work_date'=>$third,'status'=>'present'],403);
$employee->request('/leave',['leave_type_id'=>$type,'starts_on'=>$third,'ends_on'=>$third,'reason'=>'Own leave request'],303);
$employee->request('/account/password',['current_password'=>$password,'password'=>$password.'next','password_confirmation'=>$password.'next'],303);
$employee->request('/payslips',null,303);
$employee->login($employeeEmail,$password.'next');
$passwordToken=bin2hex(random_bytes(32));
$employeeUser=(int)$db->scalar('SELECT id FROM users WHERE email=?',[$employeeEmail]);
$db->insert('password_reset_tokens',['token_hash'=>hash('sha256',$passwordToken),'user_id'=>$employeeUser,'expires_at'=>gmdate('Y-m-d H:i:s',time()+120)]);
$recovering=new TestBrowser($base);
$recovering->request('/reset?token='.$passwordToken);
$reset=['token'=>$passwordToken,'password'=>$password.'reset','password_confirmation'=>$password.'reset'];
$recovering->request('/reset',$reset,303);
$recovering->request('/reset?token='.$passwordToken);
$recovering->request('/reset',$reset,422);
$employee->request('/payslips',null,303);
$recovering->login($employeeEmail,$password.'reset');
$recovering->request('/attendance/clock/in',[],303);
$clock=$db->one('SELECT * FROM attendance WHERE organization_id=? AND employee_id=? AND approved=0 AND check_out IS NULL',[$orgA,$daily]);
assertSameValue(true,(bool)$clock['check_in'],'Employee clock-in creates an unapproved record');
$recovering->request('/attendance/clock/in',[],422);
$t->update('attendance',(int)$clock['id'],['check_in'=>(new DateTimeImmutable($t->now()))->modify('-20 minutes')->format('Y-m-d H:i:s')]);
$recovering->request('/attendance/clock/out',[],303);
assertSameValue(true,(bool)$t->find('attendance',(int)$clock['id'])['check_out'],'Employee clock-out closes the original record');
$browser->request('/attendance/bulk',['work_date'=>$third,'scope'=>'selected','employees'=>[$monthly],'status'=>'absent','reason'=>'QA bulk attendance','confirm'=>'1'],303);
assertSameValue('absent',$db->scalar('SELECT status FROM attendance WHERE organization_id=? AND employee_id=? AND work_date=?',[$orgA,$monthly,$third]),'Bulk attendance writes the selected employee');

$supervisorEmail="supervisor-$suffix@example.test";
$browser->request('/users',['name'=>'QA Supervisor Login','email'=>$supervisorEmail,'password'=>$password,'role_id'=>'supervisor','employee_id'=>$hourly,'active'=>'1'],303);
$t->update('employees',$monthly,['manager_id'=>$hourly]);
$supervisor=new TestBrowser($base);
$supervisor->login($supervisorEmail,$password);
$supervisor->request('/employees/'.$monthly);
$supervisor->request('/employees/'.$daily,null,404);
$supervisor->request('/api/attendance',['employee_id'=>$daily,'work_date'=>$third,'status'=>'present'],404);

$customer=$t->insert('customers',['code'=>'AT01','name'=>'=Atlas Parts','payment_days'=>30]);
$billing=['customer_id'=>$customer,'document_date'=>$first,'due_date'=>$third,'items'=>[
    ['description'=>'Machined parts','quantity'=>'2.500','unit'=>'pcs','price'=>'10.59','discount'=>'5','tax'=>'18'],
    ['description'=>'Inspection','quantity'=>'1','unit'=>'lot','price'=>'125.00','discount'=>'0','tax'=>'0'],
]];
[, $quoteHeaders]=$browser->request('/quotations/save',$billing,303);
$quote=(int)basename($quoteHeaders['location']);
$browser->request("/quotations/$quote/send",[],303);
$browser->request("/quotations/$quote/accept",[],422);
$liveBilling=array_replace($billing,['due_date'=>(new DateTimeImmutable($t->today()))->modify('+14 days')->format('Y-m-d')]);
[, $fresh]=$browser->request('/quotations/save',$liveBilling,303);
$quote=(int)basename($fresh['location']);
$browser->request("/quotations/$quote/send",[],303);
$browser->request("/quotations/$quote/accept",[],303);
[, $converted]=$browser->request("/quotations/$quote/convert",[],303);
[, $repeated]=$browser->request("/quotations/$quote/convert",[],303);
assertSameValue($converted['location'],$repeated['location'],'Quote conversion is idempotent');
$invoice=(int)basename($converted['location']);
$browser->request("/invoices/$invoice/issue",[],303);
$browser->request("/invoices/save/$invoice",$liveBilling,409);
$stored=$t->find('invoices',$invoice);
assertSameValue(15468,(int)$stored['total_minor'],'Finalized exact invoice with two lines');
$partial=['request_key'=>bin2hex(random_bytes(16)),'amount'=>'54.68','paid_on'=>$t->today(),'method'=>'bank_transfer','reference'=>'TEST-'.$suffix];
$browser->request("/invoices/$invoice/payments",$partial,303);
$browser->request("/invoices/$invoice/payments",$partial,303);
assertSameValue(5468,(int)$t->find('invoices',$invoice)['paid_minor'],'Payment request is applied once');
$browser->request("/invoices/$invoice/payments",array_replace($partial,['request_key'=>bin2hex(random_bytes(16)),'amount'=>'100.01']),409);
$browser->request("/invoices/$invoice/payments",array_replace($partial,['request_key'=>bin2hex(random_bytes(16)),'amount'=>'100.00','reference'=>'FULL-'.$suffix]),303);
assertSameValue('paid',$t->find('invoices',$invoice)['status'],'Full payment settles the invoice');
$pid=(int)$db->scalar('SELECT id FROM payments WHERE organization_id=? AND reference=?',[$orgA,'FULL-'.$suffix]);
[$receipt]=$browser->request("/payments/$pid/receipt");
assertSameValue('%PDF-',substr($receipt,0,5),'Receipt PDF');
$browser->request("/payments/$pid/reverse",['reason'=>'Duplicate bank transfer'],303);
assertSameValue('partially_paid',$t->find('invoices',$invoice)['status'],'Reversal reopens the invoice balance');
[$invoicePdf]=$browser->request("/invoices/$invoice/pdf");
assertSameValue('%PDF-',substr($invoicePdf,0,5),'Invoice PDF');
[$csv]=$browser->request("/reports/export/csv?type=sales&range=month");
assertSameValue(true,str_contains($csv,"'=Atlas Parts"),'CSV prefixes formula-looking text');

$expenseCategory=(int)$db->scalar('SELECT id FROM expense_categories WHERE organization_id=? AND name=?',[$orgA,'Rent']);
$browser->request('/settings',[
    'name'=>$t->org['name'],'category'=>$t->org['category'],'owner_name'=>$t->org['owner_name'],
    'workdays'=>[1,2,3,4,5],'expense_approval'=>'1',
],303);
[, $expenseHeaders]=$browser->request('/expenses/save',['title'=>'Fixture rent','category_id'=>$expenseCategory,'amount_minor'=>'1250.00','expense_date'=>$t->today(),'method'=>'bank_transfer'],303);
$expense=(int)basename($expenseHeaders['location']);
assertSameValue('pending',$t->find('expenses',$expense)['status'],'Expense enters approval queue');
$browser->request("/expenses/$expense/approve",[],303);
assertSameValue('approved',$t->find('expenses',$expense)['status'],'Expense approval updates the ledger');
foreach (array_keys(Nexora\Services\Insights::REPORTS) as $report) {
    $browser->request('/reports?type=' . $report . '&range=previous');
}
$browser->request('/analytics');
$browser->request('/notifications');
$browser->request('/notifications/read',[],303);
$browser->request('/backups',[],303);
$backup=(int)$db->scalar('SELECT id FROM backups WHERE organization_id=? ORDER BY id DESC LIMIT 1',[$orgA]);
[$json]=$browser->request("/backups/$backup/download");
$snapshot=json_decode($json,true,512,JSON_THROW_ON_ERROR);
assertSameValue($orgA,(int)$snapshot['organization']['id'],'Backup contains selected organization');
assertSameValue(false,str_contains($json,'Boreal Private Employee'),'Backup excludes other organizations');
assertSameValue(false,str_contains($json,'password_hash'),'Backup excludes credentials');
$db->insert('organization_memberships',['organization_id'=>$orgB,'user_id'=>$adminId,'role_id'=>'admin']);
$browser->request('/switch',['organization_id'=>$orgB],303);
$browser->request('/customers/'.$foreignCustomer);
$browser->request('/employees/'.$monthly,null,404);
$browser->request("/backups/$backup/download",null,404);
$browser->request('/switch',['organization_id'=>$orgA],303);
$browser->request('/employees/'.$monthly);
echo "HTTP workflows passed: setup when fresh, session and CSRF, tenant access and switch, attendance, leave, salary and payroll, PDF/ZIP/XLSX/CSV, quotations, invoices and payments, expenses, reports, notifications and verified backups.\n";
