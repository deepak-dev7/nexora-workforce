<?php
use Nexora\Services\Billing;

return [
    'employees' => ['Employees','Employee','workforce.read','workforce.write','employees','full_name','users',[
        'code'=>['Employee ID','text',30], 'full_name'=>['Full name','text',150], 'joining_date'=>['Joining date','date'],
        'end_date'=>['End date','date',null,false], 'email'=>['Email','email',200,false], 'phone'=>['Phone','text',40,false],
        'address'=>['Residential address','textarea',1000,false], 'department_id'=>['Department','ref','departments',false],
        'designation_id'=>['Designation','ref','designations',false], 'manager_id'=>['Reporting manager','ref','employees',false],
        'employment_type'=>['Employment type','select',['permanent','temporary','contract','part_time','daily_wage','intern']],
        'employment_status'=>['Employment status','select',['active','inactive']],
    ], ['code','full_name','department_id','designation_id','employment_type','employment_status']],
    'departments' => ['Departments','Department','workforce.read','workforce.write','departments','name','building-2',[
        'name'=>['Department name','text',100], 'code'=>['Code','text',20], 'description'=>['Description','textarea',1000,false],
        'head_id'=>['Department head','ref','employees',false],
    ], ['name','code','head_id','employee_count']],
    'designations' => ['Designations','Designation','workforce.read','workforce.write','designations','name','briefcase-business',[
        'name'=>['Designation name','text',100],
    ], ['name']],
    'shifts' => ['Shift management','Shift','attendance.read','workforce.write','shifts','name','clock-3',[
        'name'=>['Shift name','text',100], 'start_time'=>['Starts at','time'], 'end_time'=>['Ends at','time'],
        'break_minutes'=>['Break minutes','int',720], 'grace_minutes'=>['Grace minutes','int',120],
        'standard_minutes'=>['Standard working minutes','int',1440], 'overtime_enabled'=>['Overtime eligible','bool'],
        'workdays'=>['Working days','days'],
    ], ['name','start_time','end_time','standard_minutes','workdays']],
    'holidays' => ['Holidays','Holiday','workspace','workforce.write','holidays','name','calendar-days',[
        'name'=>['Holiday name','text',150], 'holiday_date'=>['Date','date'],
    ], ['name','holiday_date']],
    'leave-types' => ['Leave policies','Leave category','leave.review','workforce.write','leave_types','name','calendar-check',[
        'name'=>['Leave category','text',100], 'paid'=>['Paid leave','bool'], 'annual_days'=>['Annual allocation in days','int',366],
    ], ['name','paid','annual_days']],
    'customers' => ['Customers','Customer','billing.write','billing.write','customers','name','contact-round',[
        'code'=>['Customer ID','text',30], 'name'=>['Customer name','text',150], 'contact'=>['Contact person','text',150,false],
        'phone'=>['Phone','text',40,false], 'email'=>['Email','email',200,false],
        'billing_address'=>['Billing address','textarea',1000,false], 'shipping_address'=>['Shipping address','textarea',1000,false],
        'gstin'=>['Tax registration number','text',30,false], 'payment_days'=>['Payment terms in days','int',365],
        'opening_minor'=>['Opening balance','money'],
    ], ['code','name','contact','email','payment_days','opening_minor']],
    'expense-categories' => ['Expense categories','Expense category','expenses.write','admin.manage','expense_categories','name','wallet',[
        'name'=>['Category name','text',100], 'payroll_related'=>['Exclude from expense totals as payroll related','bool'],
    ], ['name','payroll_related']],
    'expenses' => ['Expenses','Expense','expenses.write','expenses.write','expenses','title','wallet',[
        'title'=>['Expense title','text',200], 'category_id'=>['Category','ref','expense_categories'],
        'amount_minor'=>['Amount','money'], 'expense_date'=>['Date','date'], 'method'=>['Payment method','select',Billing::METHODS],
        'reference'=>['Reference','text',100,false], 'description'=>['Description','textarea',1000,false],
    ], ['title','category_id','expense_date','amount_minor','method','status']],
];
