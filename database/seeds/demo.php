<?php
declare(strict_types=1);

use Nexora\Repositories\Tenant;
use Nexora\Services\{Accounts,Billing,Leave,Payroll,Schedule};

$db = require dirname(__DIR__,2) . '/bootstrap/app.php';
if (PHP_SAPI !== 'cli' || (!in_array('--allow-production-demo',$argv,true) && env('APP_ENV') !== 'local')) {
    fwrite(STDERR,"Demo seeding is only enabled in local installations by default.\n");
    exit(1);
}
if ($db->scalar('SELECT id FROM organizations WHERE is_demo=1 AND name=?',['Nexora Manufacturing'])) {
    echo "The Nexora Manufacturing demo already exists.\n";
    exit(0);
}
$password = 'Nexora-demo-' . bin2hex(random_bytes(8));
$loginPaths = $db->transaction(function () use ($db,$password) {
    $db->query('SELECT id FROM installation_lock WHERE id=1 FOR UPDATE');
    $accounts = new Accounts($db);
    $org = $accounts->createOrganization([
        'name'=>'Nexora Manufacturing','category'=>'Manufacturing','owner_name'=>'Alex Morgan',
        'address'=>"42 Foundry Avenue\nCoimbatore, Tamil Nadu 641021\nIndia",
        'email'=>'operations@nexora.example','standard_minutes'=>480,'invoice_prefix'=>'NMX','quote_prefix'=>'NMQ',
        'payment_instructions'=>"Use the invoice number as the payment reference.\nContact the billing team for bank details.",
        'invoice_terms'=>'Please reference the document number in correspondence.','invoice_footer'=>'Nexora Manufacturing · Demonstration document',
    ],true);
    $admin = $db->insert('users',['name'=>'Alex Morgan','email'=>'admin@nexora.example','password_hash'=>password_hash($password,PASSWORD_DEFAULT)]);
    $db->insert('organization_memberships',['organization_id'=>$org,'user_id'=>$admin,'role_id'=>'admin']);
    $t = new Tenant($db,$org,$admin);
    $current = new DateTimeImmutable($t->today());
    $oldest = $current->modify('first day of -3 months')->format('Y-m-d');
    $start = $current->modify('first day of -8 months')->format('Y-m-d');
    $departments = [];
    foreach (['Production'=>'PRD','Quality Control'=>'QAC','Logistics'=>'LOG','Sales'=>'SAL','Accounts'=>'ACC','Human Resources'=>'HRS','Maintenance'=>'MNT','Administration'=>'ADM'] as $name=>$code) {
        $departments[] = $t->insert('departments',['name'=>$name,'code'=>$code]);
    }
    $titles = [];
    foreach (['Production Associate','Quality Analyst','Logistics Coordinator','Sales Executive','Accounts Specialist','HR Coordinator','Maintenance Technician','Operations Lead'] as $title) {
        $titles[] = $t->insert('designations',['name'=>$title]);
    }
    $shifts = [];
    foreach (['General'=>'09:00','Morning'=>'06:00','Night'=>'22:00'] as $name=>$time) {
        $shifts[] = $t->insert('shifts',['name'=>$name,'start_time'=>$time,'end_time'=>(new DateTimeImmutable($time))->modify('+9 hours')->format('H:i'),'break_minutes'=>60,'grace_minutes'=>10,
            'standard_minutes'=>480,'workdays'=>'1,2,3,4,5,6']);
    }
    $holidayNames = ['Maintenance shutdown','Team planning day','Organization holiday','Founders’ day','Year-end break','Inventory day'];
    foreach ([-70,-36,-17,8,21,37] as $i=>$offset) {
        $t->insert('holidays',['name'=>$holidayNames[$i],'holiday_date'=>$current->modify("$offset days")->format('Y-m-d')]);
    }
    $first = ['Aarav','Ananya','Arjun','Diya','Ishaan','Kavya','Mira','Nikhil','Priya','Rohan','Sahana','Tara','Vikram','Zoya','Aditya','Ira','Neel','Samira','Kiran','Riya','Dev','Leela','Nila','Varun','Meera'];
    $last = ['Raman','Iyer','Menon','Nair','Rao','Shah','Das','Krishnan','Kapoor','Thomas','Singh','Bose','Joshi'];
    $employees = [];
    $allocations = [15,8,7,5,4,4,4,3];
    $departmentByIndex = [];
    foreach($allocations as $departmentIndex=>$count) {
        array_push($departmentByIndex,...array_fill(0,$count,$departmentIndex));
    }
    for ($i=0;$i<50;$i++) {
        $division = $departmentByIndex[$i];
        $code = 'NX-' . str_pad((string) (101+$i),3,'0',STR_PAD_LEFT);
        $name = $first[$i%count($first)] . ' ' . $last[($i*7+intdiv($i,25)*3)%count($last)];
        $type = $i%7===5 ? 'hourly' : ($i%5===2 ? 'daily' : 'monthly');
        $employee = $t->insert('employees',[
            'code'=>$code,'full_name'=>$name,'joining_date'=>$start,'email'=>strtolower($code).'@nexora.example',
            'department_id'=>$departments[$division],'designation_id'=>$titles[$division],
            'manager_id'=>$i>0&&$i<12?$employees[0]:null,'employment_type'=>$type==='daily'?'daily_wage':($type==='hourly'?'part_time':'permanent'),
        ]);
        $employees[] = $employee;
        $shift = $division===0 ? $shifts[$i%3] : $shifts[0];
        $t->insert('shift_assignments',['employee_id'=>$employee,'shift_id'=>$shift,'effective_on'=>$start]);
        $rate = match($type){'hourly'=>23_000+900*$i,'daily'=>88_000+1000*$i,default=>2_800_000+$i*61_000};
        $structure = $t->insert('salary_structures',['employee_id'=>$employee,'effective_on'=>$start,'salary_type'=>$type,'rate_minor'=>$rate]);
        if($type==='monthly'){
            $t->insert('salary_components',['salary_structure_id'=>$structure,'label'=>'House rent allowance','kind'=>'earning','amount_minor'=>440000]);
            $t->insert('salary_components',['salary_structure_id'=>$structure,'label'=>'Authorized advance recovery','kind'=>'deduction','amount_minor'=>$i%6===0?45000:0]);
        }
    }
    $t->update('departments',$departments[0],['head_id'=>$employees[0]]);
    $roles = ['admin'=>'admin@nexora.example'];
    foreach (['supervisor'=>['Team Lead',0],'employee'=>['Employee Preview',1],'hr'=>['HR Preview',2],'accountant'=>['Finance Preview',3]] as $role=>[$name,$employeeIndex]) {
        $email=$role.'@nexora.example';
        $id=$db->insert('users',['name'=>$name,'email'=>$email,'password_hash'=>password_hash($password,PASSWORD_DEFAULT)]);
        $t->insert('organization_memberships',['user_id'=>$id,'role_id'=>$role,'employee_id'=>$employees[$employeeIndex]]);
        $roles[$role]=$email;
    }
    $schedule = new Schedule($t);
    $leave = new Leave($t,$schedule);
    $types = array_column($db->all('SELECT id,name FROM leave_types WHERE organization_id=?',[$org]),'id','name');
    foreach ($employees as $i=>$employee) {
        if($i%4!==0) { continue; }
        $day=$current->modify('-'.(6+$i).' days')->format('Y-m-d');
        while($schedule->offStatus($employee,$day)) { $day=(new DateTimeImmutable($day))->modify('-1 day')->format('Y-m-d'); }
        $leaveId=$leave->request($employee,['leave_type_id'=>$types[$i%8===0?'Casual leave':'Unpaid leave'],'starts_on'=>$day,'ends_on'=>$day,'reason'=>'Fictional demonstration leave']);
        $leave->transition($leaveId,'approve','Demo request reviewed.');
    }
    foreach ([8,20,38] as $i) {
        $day = $current->modify('+5 days')->format('Y-m-d');
        while ($schedule->offStatus($employees[$i],$day)) { $day=(new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d'); }
        $leave->request($employees[$i],['leave_type_id'=>$types['Casual leave'],'starts_on'=>$day,'ends_on'=>$day,'reason'=>'Personal appointment']);
    }
    foreach ($employees as $i=>$employee) {
        $leaveDays=$schedule->leaveMap($employee,$oldest,$t->today());
        foreach (Schedule::days($oldest,$t->today()) as $day) {
            if ($schedule->offStatus($employee,$day)||isset($leaveDays[$day])) { continue; }
            $seed=(int) sprintf('%u',crc32("$employee:$day"));
            $bucket=$seed%100;
            // Keep the demonstration day varied while preserving deterministic attendance records.
            $state=$bucket<7?'absent':($bucket<12?'half_day':'present');
            [$begin,$end]=$schedule->bounds($employee,$day);
            $in=$state==='absent'?null:$begin->modify('+' . ($seed%21) . ' minutes')->format('Y-m-d H:i:s');
            $out=$state==='absent'?null:($state==='half_day'?$begin->modify('+5 hours'):$end->modify(($seed%5===0?'+45':'+0').' minutes'))->format('Y-m-d H:i:s');
            $t->insert('attendance',['employee_id'=>$employee,'work_date'=>$day,'status'=>$state,'check_in'=>$in,'check_out'=>$out]
                +$schedule->duration($employee,$day,$in,$out));
        }
    }
    $payroll = new Payroll($t,$schedule);
    foreach ([-3,-2,-1] as $offset) {
        $month = $current->modify("first day of $offset months")->format('Y-m-d');
        $id = $payroll->create($month);
        $payroll->calculate($id);
        $payroll->transition($id,'submit');
        $payroll->transition($id,'approve');
        if ($offset < -1) { $payroll->transition($id,'pay'); }
    }

    $customers=[];
    $companies=['Aster Components','Crescent Industrial','Riverstone Assembly','Beacon Toolworks','Orchid Retail Group','Ironbridge Systems','Saffron Supply Co.','Northstar Engineering','Pinecrest Packaging','Blue Cedar Equipment','Atlas Materials','Summit Fabrication','Violet Circuitry','Copperfield Services','Silverline Machinery','Oakridge Works','Horizon Logistics','Evergreen Stores','Nimbus Automation','Granite Parts'];
    foreach($companies as $i=>$company){
        $customers[]=$t->insert('customers',[
            'code'=>'CU-'.(201+$i),'name'=>$company,'email'=>'accounts+' . ($i+1) . '@customers.example',
            'billing_address'=>(10+$i).' Industrial Park, Coimbatore, Tamil Nadu','shipping_address'=>'Receiving, Industrial Park, Coimbatore','payment_days'=>30,
        ]);
    }
    $billing=new Billing($t);
    $items=['Machined support brackets','Fabricated enclosure assembly','Stainless fastener sets','Production-line maintenance','Industrial sensor housings','Precision coupling kit','Quality calibration service','Warehouse fixture assembly'];
    for($i=0;$i<50;$i++){
        $age=$i<12?($i%7):($i*11%95);
        $day=$current->modify("-$age days");
        $data=['customer_id'=>$customers[$i%20],'document_date'=>$day->format('Y-m-d'),'due_date'=>$day->modify(($i%3===0?'+14':'+30').' days')->format('Y-m-d'),
            'terms'=>'Payment by the indicated due date.','items'=>[
                ['quantity'=>(string)(5+$i%23),'unit'=>'pcs','description'=>$items[$i%8],'price'=>(string)(1680+$i*59),'discount'=>$i%9===0?'5':'0','tax'=>'18'],
                ['quantity'=>'1','unit'=>'lot','description'=>'Packing and delivery','price'=>'1100.00','tax'=>'18','discount'=>'0'],
            ]];
        $id=$billing->save(false,0,$data);
        if($i%13===12){continue;}
        $billing->transition(false,$id,'issue',null);
        if($i%4!==3){
            $doc=$t->find('invoices',$id);
            $amount=$i%4===2?intdiv((int)$doc['total_minor'],2):(int)$doc['total_minor'];
            $billing->payment($id,['amount'=>Nexora\Domain\Money::decimal($amount),'paid_on'=>$day->format('Y-m-d'),'method'=>'bank_transfer','reference'=>'DEMO-TXN-'.(500+$i),'request_key'=>bin2hex(random_bytes(16))]);
        }
        if($i<5){
            $data['document_date']=$t->today();
            $data['due_date']=$current->modify('+15 days')->format('Y-m-d');
            $quote=$billing->save(true,0,$data);
            if($i>0){
                $billing->transition(true,$quote,'send',null);
                if($i===1){$billing->transition(true,$quote,'accept',null);}
                if($i===2){$billing->transition(true,$quote,'reject',null);}
            }
        }
    }
    $categories=array_column($db->all('SELECT id,name FROM expense_categories WHERE organization_id=? AND payroll_related=0 ORDER BY id',[$org]),'id','name');
    for($i=0;$i<26;$i++){
        $label=array_keys($categories)[$i%count($categories)];
        $t->insert('expenses',['category_id'=>$categories[$label],'title'=>$label.' · '.$items[$i%8],'amount_minor'=>125000+$i*39711,
            'expense_date'=>$current->modify('-'.($i<6?$i:$i*7%90).' days')->format('Y-m-d'),'method'=>$i%2?'upi':'bank_transfer','created_by'=>$admin]);
    }
    $t->notify('admin.manage','Demo workspace ready','Explore fictional workforce and financial records.','/','demo-ready');
    $t->audit('demo.seeded','organization',$org,['employees'=>50,'customers'=>20,'invoices'=>50]);
    return $roles;
});
$lines=["NEXORA Workforce local demonstration","URL: ".env('APP_URL'),"Local demo password: $password",'' ];
foreach($loginPaths as $role=>$email){$lines[]=ucfirst($role).': '.$email;}
$target=BASE_PATH . '/storage/demo-login.txt';
file_put_contents($target,implode(PHP_EOL,$lines).PHP_EOL,LOCK_EX);
@chmod($target,0600);
echo "Seeded 50 employees, 8 departments, 3 shifts, 3 full attendance months, 3 payroll runs, 20 customers and 50 invoices.\nLocal demo login details: storage/demo-login.txt\n";
