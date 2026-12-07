<?php
$prev=$start->modify('-1 month')->format('Y-m');$next=$start->modify('+1 month')->format('Y-m');
page_heading('Calendar','See holidays, approved leave and payment deadlines in one view.',btn('/calendar','Current month','calendar-days'));
?>
<section class="panel"><div class="panel-head"><h2><?=e($start->format('F Y'))?></h2><div class="actions"><?=btn(route('/calendar',['month'=>$prev]),'Previous','chevron-left','compact secondary')?><?=btn(route('/calendar',['month'=>$next]),'Next','chevron-right','compact secondary')?></div></div>
<div class="calendar-scroll"><div class="calendar-grid"><?php foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day):?><div class="calendar-day-label"><?=e($day)?></div><?php endforeach;?>
<?php $before=(int)$start->format('N')-1;$count=0;for($i=0;$i<$before;$i++):?><div class="calendar-cell inactive"></div><?php endfor;?>
<?php foreach(Nexora\Services\Schedule::days($from,$through) as $day):$count++;?><div class="calendar-cell<?=$day===$t->today()?' current':''?>"><strong><?=e(substr($day,-2))?></strong>
<?php foreach($events[$day]??[] as [$label,$status,$link]):?><a href="<?=e($link)?>" class="calendar-event <?=e($status)?>" title="<?=e($label)?>"><?=e($label)?></a><?php endforeach;?></div><?php endforeach;?>
<?php for($i=($count+$before)%7;$i>0&&$i<7;$i++):?><div class="calendar-cell inactive"></div><?php endfor;?></div></div></section>
