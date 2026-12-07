<?php ob_start();range_filter('/analytics',$range,$from,$through);$filters=ob_get_clean();page_heading('Analytics','Explore attendance, payroll and financial trends.',$filters); ?>
<?php view_file('workspace/trend-panels',compact('payroll','finance'));?>
<?php chart_data(compact('trend','dept','payrollTrend','revenue','invoiceMix','leaveMix','today')+['currency'=>$t->currency()]); ?>
