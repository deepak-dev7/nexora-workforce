<?php
use Nexora\Services\Accounts;
$months=[];for($i=1;$i<=12;$i++)$months[$i]=date('F',mktime(0,0,0,$i,1,2024));
$zones=DateTimeZone::listIdentifiers();
field('currency','Currency','select',$settings['currency']??'INR',array_combine(Accounts::CURRENCIES,Accounts::CURRENCIES));
field('timezone','Time zone','select',$settings['timezone']??'Asia/Kolkata',array_combine($zones,$zones));
field('fiscal_start','Financial year starts in','select',$settings['fiscal_start']??4,$months);
field('workdays','Standard workdays','days',$settings['workdays']??'1,2,3,4,5,6');
field('standard_minutes','Standard working minutes per day','number',$settings['standard_minutes']??480,[],true,['min'=>1,'max'=>1440]);
field('attendance_policy','Missing attendance policy','select',$settings['attendance_policy']??'recorded',[
'recorded'=>'Pay only eligible recorded days','scheduled'=>'Count missing scheduled days as payable']);
field('payroll_cycle','Payroll cycle','select',$settings['payroll_cycle']??'monthly',['monthly'=>'Monthly']);
if(empty($onboard)){
field('proration','Monthly salary denominator','select',$settings['proration'],['scheduled'=>'Scheduled working days','calendar'=>'Calendar days']);
field('overtime_percent','Overtime multiplier (%)','number',$settings['overtime_percent'],[],true,['min'=>0,'max'=>1000]);
field('paid_hourly_leave','Paid leave adds scheduled hours for hourly wages','bool',$settings['paid_hourly_leave'],[],false);
field('date_format','Date display format','select',$settings['date_format'],['d M Y'=>'07 Dec 2026','d/m/Y'=>'07/12/2026','m/d/Y'=>'12/07/2026','Y-m-d'=>'2026-12-07']);
field('expense_approval','Require administrator approval for new expenses','bool',$settings['expense_approval'],[],false);
}
