<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');

$month = (int)($_GET['month'] ?? date('n')); if($month<1||$month>12) $month=(int)date('n');
$year  = (int)($_GET['year'] ?? date('Y'));  if($year<2000||$year>2100) $year=(int)date('Y');
$empId = (int)($_GET['employee'] ?? 0) ?: null;
$format= ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$reg   = att_month_register($pdo,$year,$month,$empId);
$label = date('F Y',mktime(0,0,0,$month,1,$year));
$company = att_setting($pdo,'company_name','ANVAYO');
$fileBase = 'attendance-'.sprintf('%04d-%02d',$year,$month).($empId && $reg['employees'] ? '-'.preg_replace('/[^a-z0-9]+/i','-',strtolower($reg['employees'][0]['name'])) : '');
$worked = function(?string $in, ?string $out): string { if(!$in||!$out) return ''; $m=max(0,(int)round((strtotime($out)-strtotime($in))/60)); return intdiv($m,60).'h '.str_pad((string)($m%60),2,'0',STR_PAD_LEFT).'m'; };

/* ===================== EXCEL (CSV, opens in Excel) ===================== */
if($format==='excel'){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="'.$fileBase.'.csv"');
  header('Cache-Control: no-store');
  $out=fopen('php://output','w');
  fwrite($out,"\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
  // Prevent spreadsheet formula injection from user-entered text
  $safe=fn($v)=>is_string($v) && $v!=='' && in_array($v[0],['=','+','-','@',"\t","\r"],true) ? "'".$v : $v;
  $row=fn(array $r)=>fputcsv($out,array_map($safe,$r));

  $row([$company.' — Monthly Attendance Report']);
  $row(['Month',$label]);
  $row(['Generated',date('d M Y h:i A')]);
  $row(['Rules','Check-in after '.date('g:i A',strtotime(att_cutoff($pdo))).' or check-out before it = Half Day; Sundays = Weekly Off; Attendance days = Present + 0.5 x Half days']);
  $row([]);

  $row(['MONTHLY SUMMARY']);
  $row(['Employee','Email','Total Working Days','Present','Half Days','Absent','Approved Leaves','Weekly Offs','Holidays','Total Attendance Days','Attendance %']);
  foreach($reg['employees'] as $em){$s=$em['summary'];
    $row([$em['name'],$em['email'],$s['working'],$s['present'],$s['half_day'],$s['absent'],$s['on_leave'],$s['weekly_off'],$s['holiday'],att_num($s['attendance_days']),$s['percent'].'%']);}
  $row([]);

  $row(['DAY-WISE REGISTER  (P=Present, H=Half Day, A=Absent, L=Approved Leave, W=Weekly Off, HO=Holiday)']);
  $head=['Employee'];foreach($reg['dates'] as $m) $head[]=$m['d'].' '.$m['dow'];$row($head);
  foreach($reg['employees'] as $em){$r=[$em['name']];foreach($em['cells'] as $c) $r[]=ATT_CODES[$c['code']][0]==='•'?'':ATT_CODES[$c['code']][0];$row($r);}
  $row([]);

  $row(['DAILY DETAIL']);
  $row(['Employee','Date','Day','Check In','Check Out','Worked','Status']);
  foreach($reg['employees'] as $em) foreach($em['cells'] as $ds=>$c){
    if(in_array($c['code'],['future','not_joined'],true) && !$c['in']) continue;
    $st=$c['code']==='holiday'?'Holiday: '.$reg['dates'][$ds]['holiday']:att_label($c['code']);
    if($c['in'] && !$c['out'] && $ds<date('Y-m-d')) $st.=' (no check-out)';
    $row([$em['name'],$ds,date('l',strtotime($ds)),$c['in']?date('h:i A',strtotime($c['in'])):'',$c['out']?date('h:i A',strtotime($c['out'])):'',$worked($c['in'],$c['out']),$st]);
  }
  fclose($out);exit;
}

/* ===================== PDF (print-ready page → Save as PDF) ===================== */
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title><?=e($fileBase)?></title>
<style>
@page{size:A4 landscape;margin:12mm}
*{box-sizing:border-box}body{font-family:'Segoe UI',Arial,sans-serif;color:#1e293b;margin:24px;font-size:11px;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.top{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:3px solid #5b5bf6;padding-bottom:10px;margin-bottom:16px}
h1{margin:0;font-size:20px}h2{font-size:13px;margin:20px 0 8px;text-transform:uppercase;letter-spacing:.06em;color:#4a48e0}
.muted{color:#64748b}
table{width:100%;border-collapse:collapse;page-break-inside:auto}tr{page-break-inside:avoid}
th,td{border:1px solid #e2e8f0;padding:5px 6px;text-align:center}th{background:#f1f5f9;font-size:10px}
td.l,th.l{text-align:left}
.reg td,.reg th{padding:3px 1px;font-size:9px;min-width:18px}
.s-present{background:#dcfce7;color:#047857}.s-half_day{background:#fef3c7;color:#b45309}.s-absent{background:#fee2e2;color:#b91c1c}
.s-on_leave{background:#e0f2fe;color:#0369a1}.s-weekly_off{background:#eef1f6;color:#64748b}.s-holiday{background:#f3e8ff;color:#7e22ce}
.legend span{display:inline-block;margin-right:12px}.legend i{display:inline-block;font-style:normal;font-weight:700;padding:1px 5px;border-radius:4px;margin-right:4px}
.bar{position:fixed;top:0;left:0;right:0;background:#0d1023;color:#fff;padding:10px 24px;display:flex;justify-content:space-between;align-items:center}
.bar button{background:#5b5bf6;color:#fff;border:0;padding:8px 16px;border-radius:8px;font-weight:700;cursor:pointer}
.spacer{height:44px}
@media print{.bar,.spacer{display:none}body{margin:0}}
</style></head><body>
<div class="bar"><span>Use <b>Save as PDF</b> as the destination in the print dialog.</span><button onclick="window.print()">Print / Save as PDF</button></div><div class="spacer"></div>
<div class="top"><div><h1><?=e($company)?> — Monthly Attendance Report</h1><div class="muted"><?=e($label)?><?= $empId && $reg['employees'] ? ' · '.e($reg['employees'][0]['name']) : ' · All employees' ?></div></div>
<div class="muted">Generated <?=e(date('d M Y, h:i A'))?></div></div>

<h2>Monthly summary</h2>
<table><thead><tr><th class="l">Employee</th><th>Total Working Days</th><th>Present</th><th>Half Days</th><th>Absent</th><th>Approved Leaves</th><th>Weekly Offs</th><th>Holidays</th><th>Total Attendance Days</th><th>%</th></tr></thead><tbody>
<?php foreach($reg['employees'] as $em): $s=$em['summary'];?>
<tr><td class="l"><b><?=e($em['name'])?></b><br><span class="muted"><?=e($em['email'])?></span></td><td><?=$s['working']?></td><td class="s-present"><?=$s['present']?></td><td class="s-half_day"><?=$s['half_day']?></td><td class="s-absent"><?=$s['absent']?></td><td class="s-on_leave"><?=$s['on_leave']?></td><td><?=$s['weekly_off']?></td><td><?=$s['holiday']?></td><td><b><?=att_num($s['attendance_days'])?></b></td><td><?=$s['percent']?>%</td></tr>
<?php endforeach;?>
<?php if(!$reg['employees']):?><tr><td colspan="10">No employees.</td></tr><?php endif;?>
</tbody></table>

<h2>Day-wise register</h2>
<div class="legend"><?php foreach(['present','half_day','absent','on_leave','weekly_off','holiday'] as $k):?><span><i class="s-<?=$k?>"><?=ATT_CODES[$k][0]?></i><?=ATT_CODES[$k][1]?></span><?php endforeach;?></div><br>
<table class="reg"><thead><tr><th class="l">Employee</th><?php foreach($reg['dates'] as $m):?><th><?=$m['d']?><br><?=substr($m['dow'],0,2)?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($reg['employees'] as $em):?><tr><td class="l"><?=e($em['name'])?></td><?php foreach($em['cells'] as $c):?><td class="s-<?=e($c['code'])?>"><?=ATT_CODES[$c['code']][0]==='•'?'':e(ATT_CODES[$c['code']][0])?></td><?php endforeach;?></tr><?php endforeach;?>
</tbody></table>

<?php if($empId && $reg['employees']): $em=$reg['employees'][0];?>
<h2>Daily detail</h2>
<table><thead><tr><th class="l">Date</th><th class="l">Day</th><th>Check In</th><th>Check Out</th><th>Worked</th><th>Status</th></tr></thead><tbody>
<?php foreach($em['cells'] as $ds=>$c): if(in_array($c['code'],['future','not_joined'],true) && !$c['in']) continue;?>
<tr><td class="l"><?=e(fmt_date($ds))?></td><td class="l"><?=e(date('l',strtotime($ds)))?></td><td><?=e(fmt_time($c['in']))?></td><td><?=e(fmt_time($c['out']))?></td><td><?=e($worked($c['in'],$c['out'])?:'—')?></td><td class="s-<?=e($c['code'])?>"><?=e($c['code']==='holiday'?$reg['dates'][$ds]['holiday']:att_label($c['code']))?></td></tr>
<?php endforeach;?>
</tbody></table>
<?php endif;?>
<p class="muted" style="margin-top:14px">Working days exclude Sundays and holidays and are counted up to <?=e(fmt_date(min(date('Y-m-d'),$reg['last'])))?>. Check-in after <?=e(date('g:i A',strtotime(att_cutoff($pdo))))?> or check-out before it = Half Day. Attendance days = Present + ½ × Half days.</p>
<script>window.addEventListener('load',()=>setTimeout(()=>window.print(),400));</script>
</body></html>
