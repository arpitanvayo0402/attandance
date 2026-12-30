<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');$pageTitle='Attendance';

/* ---------- Filters ---------- */
$view  = ($_GET['view'] ?? 'month') === 'day' ? 'day' : 'month';
$month = (int)($_GET['month'] ?? date('n')); if($month<1||$month>12) $month=(int)date('n');
$year  = (int)($_GET['year'] ?? date('Y'));  if($year<2000||$year>2100) $year=(int)date('Y');
$empId = (int)($_GET['employee'] ?? 0) ?: null;
$date  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$qs    = http_build_query(['view'=>$view,'month'=>$month,'year'=>$year,'employee'=>$empId ?: '']);

/* ---------- Holiday management ---------- */
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();
 $act=$_POST['action']??'';
 if($act==='add_holiday'){
  $hd=$_POST['holiday_date']??'';$hn=trim($_POST['holiday_name']??'');
  if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$hd) && strtotime($hd) && $hn!==''){
   if(att_is_sunday($hd)) flash('That date is a Sunday, which is already a weekly off.','warning');
   else{try{$pdo->prepare("INSERT INTO holidays(holiday_date,name) VALUES(?,?)")->execute([$hd,mb_substr($hn,0,120)]);flash('Holiday added: '.$hn.' ('.fmt_date($hd).').');}catch(PDOException $e){flash('A holiday already exists on that date.','danger');}}
  } else flash('Enter a valid date and holiday name.','danger');
 } elseif($act==='delete_holiday'){
  $pdo->prepare("DELETE FROM holidays WHERE id=?")->execute([(int)($_POST['holiday_id']??0)]);flash('Holiday removed.');
 }
 redirect('/anvayo/admin/attendance.php?'.$qs);
}

$employees=$pdo->query("SELECT id,name FROM users WHERE role='employee' ORDER BY status='active' DESC,name")->fetchAll();
$minYear=(int)($pdo->query("SELECT YEAR(MIN(attendance_date)) FROM attendance")->fetchColumn() ?: date('Y'));
$years=range(min($minYear,(int)date('Y')-2),(int)date('Y')+1);

if($view==='month'){
 $reg=att_month_register($pdo,$year,$month,$empId);
 $tot=['present'=>0,'half_day'=>0,'absent'=>0,'on_leave'=>0];
 foreach($reg['employees'] as $em) foreach($tot as $k=>$_) $tot[$k]+=$em['summary'][$k];
 $companyWorking=0;foreach($reg['dates'] as $ds=>$m){ if($ds<=date('Y-m-d') && !$m['sunday'] && !$m['holiday']) $companyWorking++; }
 $hq=$pdo->prepare("SELECT id,holiday_date,name FROM holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date");$hq->execute([$reg['first'],$reg['last']]);$monthHolidays=$hq->fetchAll();
 $selEmp=$empId?($reg['employees'][0]??null):null;
} else {
 $q=$pdo->prepare("SELECT a.*,u.name,u.email,u.avatar_path FROM attendance a JOIN users u ON u.id=a.user_id WHERE a.attendance_date=? ORDER BY a.check_in DESC");$q->execute([$date]);$rows=$q->fetchAll();
 $completed=count(array_filter($rows,fn($r)=>!empty($r['check_out'])));
 $dayOff=att_non_working_reason($pdo,$date);
}
function worked_str(?string $in, ?string $out): string { if(!$in||!$out) return '—'; $m=max(0,(int)round((strtotime($out)-strtotime($in))/60)); return intdiv($m,60).'h '.str_pad((string)($m%60),2,'0',STR_PAD_LEFT).'m'; }
$monthLabel=date('F Y',mktime(0,0,0,$month,1,$year));
require __DIR__.'/../includes/header.php';?>
<div class="page-heading">
  <div><h1>Attendance Records</h1><p><?= $view==='month'?'Monthly attendance register, summaries and reports for all employees.':'Review employee check-in and check-out records.' ?></p></div>
  <div class="view-tabs">
    <a href="?view=month&month=<?=$month?>&year=<?=$year?>" class="<?= $view==='month'?'active':'' ?>"><i class="bi bi-calendar3"></i> Monthly</a>
    <a href="?view=day&date=<?=e($date)?>" class="<?= $view==='day'?'active':'' ?>"><i class="bi bi-calendar-day"></i> Daily</a>
  </div>
</div>

<?php if($view==='day'): ?>
<!-- ================= DAILY VIEW (existing) ================= -->
<div class="panel mb-4">
  <form class="d-flex flex-wrap align-items-end gap-3">
    <input type="hidden" name="view" value="day">
    <div><label class="form-label">Date</label><div class="input-icon"><i class="bi bi-calendar3"></i><input type="date" name="date" value="<?=e($date)?>" class="form-control" onchange="this.form.submit()"></div></div>
    <?php if($dayOff):?><span class="pill pill-<?= $dayOff[0]==='weekly_off'?'neutral':'purple' ?> mb-2"><?=e($dayOff[1])?></span><?php endif;?>
  </form>
</div>
<div class="row g-3 mb-4">
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-indigo"><i class="bi bi-calendar-event"></i></div><div><div class="label">Date</div><div class="value sm"><?=e(fmt_date($date))?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-green"><i class="bi bi-person-check-fill"></i></div><div><div class="label">Checked in</div><div class="value"><?=count($rows)?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-sky"><i class="bi bi-check2-all"></i></div><div><div class="label">Shift completed</div><div class="value"><?=$completed?></div></div></div></div>
</div>
<div class="panel">
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Employee</th><th>Check in</th><th>Check out</th><th>Worked</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach($rows as $r):?>
        <tr>
          <td><div class="cell-user"><?=avatar($r['name'],'',$r['avatar_path'])?><div><strong><?=e($r['name'])?></strong><small><?=e($r['email'])?></small></div></div></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-in-right"></i><?=e(fmt_time($r['check_in']))?></span></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-left"></i><?=e(fmt_time($r['check_out']))?></span></td>
          <td class="fw-semibold"><?=e(worked_str($r['check_in'],$r['check_out']))?></td>
          <td><?=att_badge(att_record_code($r))?></td>
        </tr>
      <?php endforeach;?>
      <?php if(!$rows):?>
        <tr><td colspan="5" class="empty-state"><i class="bi bi-calendar-x"></i><strong>No records for this date</strong>Pick another date to view attendance.</td></tr>
      <?php endif;?>
      </tbody>
    </table>
  </div>
</div>

<?php else: ?>
<!-- ================= MONTHLY VIEW ================= -->
<div class="panel mb-4">
  <form class="att-filters">
    <input type="hidden" name="view" value="month">
    <div><label class="form-label">Month</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++):?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=date('F',mktime(0,0,0,$m,1))?></option><?php endfor;?></select></div>
    <div><label class="form-label">Year</label><select name="year" class="form-select"><?php foreach($years as $y):?><option <?=$y===$year?'selected':''?>><?=$y?></option><?php endforeach;?></select></div>
    <div class="grow"><label class="form-label">Employee</label><select name="employee" class="form-select"><option value="">All employees</option><?php foreach($employees as $em):?><option value="<?=$em['id']?>" <?=(int)$em['id']===$empId?'selected':''?>><?=e($em['name'])?></option><?php endforeach;?></select></div>
    <div><button class="btn btn-primary"><i class="bi bi-funnel"></i> Apply</button></div>
    <div class="att-export">
      <a class="btn btn-outline-primary" href="/anvayo/admin/attendance_export.php?format=excel&<?=e($qs)?>"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>
      <a class="btn btn-outline-primary" href="/anvayo/admin/attendance_export.php?format=pdf&<?=e($qs)?>" target="_blank"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
    </div>
  </form>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon ic-green"><i class="bi bi-person-check-fill"></i></div><div><div class="label">Present days</div><div class="value"><?=$tot['present']?></div><div class="hint"><?=$companyWorking?> working days so far</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon ic-amber"><i class="bi bi-circle-half"></i></div><div><div class="label">Half days</div><div class="value"><?=$tot['half_day']?></div><div class="hint">Late in / early out</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon ic-pink"><i class="bi bi-person-x-fill"></i></div><div><div class="label">Absent days</div><div class="value"><?=$tot['absent']?></div><div class="hint">No check-in or leave</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-icon ic-sky"><i class="bi bi-airplane-fill"></i></div><div><div class="label">Approved leave</div><div class="value"><?=$tot['on_leave']?></div><div class="hint"><?=count($reg['holidays'])?> holiday<?=count($reg['holidays'])===1?'':'s'?> this month</div></div></div></div>
</div>

<?php if($selEmp): $s=$selEmp['summary']; ?>
  <!-- Single employee: calendar + summary + daily detail -->
  <div class="row g-4 mb-4">
    <div class="col-xl-8">
      <div class="panel h-100">
        <div class="panel-head"><div class="cell-user"><?=avatar($selEmp['name'],'lg',$selEmp['avatar_path'])?><div><strong class="fs-6"><?=e($selEmp['name'])?></strong><small><?=e($selEmp['email'])?> · <?=e($monthLabel)?></small></div></div><a class="btn btn-sm btn-light" href="?view=month&month=<?=$month?>&year=<?=$year?>"><i class="bi bi-x-lg"></i> All employees</a></div>
        <?=att_legend()?>
        <?=att_calendar($reg,$selEmp)?>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="panel h-100">
        <div class="panel-head"><h2 class="panel-title"><i class="bi bi-clipboard-data"></i> Monthly summary</h2></div>
        <ul class="att-summary-list">
          <li><span>Total working days</span><strong><?=$s['working']?></strong></li>
          <li class="t-success"><span>Present days</span><strong><?=$s['present']?></strong></li>
          <li class="t-warning"><span>Half days</span><strong><?=$s['half_day']?></strong></li>
          <li class="t-danger"><span>Absent days</span><strong><?=$s['absent']?></strong></li>
          <li class="t-info"><span>Approved leaves</span><strong><?=$s['on_leave']?></strong></li>
          <li><span>Weekly offs</span><strong><?=$s['weekly_off']?></strong></li>
          <li><span>Holidays</span><strong><?=$s['holiday']?></strong></li>
          <li class="total"><span>Total attendance days</span><strong><?=att_num($s['attendance_days'])?></strong></li>
        </ul>
        <div class="att-progress mt-3"><div style="width:<?=$s['percent']?>%"></div></div>
        <div class="small muted mt-2"><?=$s['percent']?>% attendance · Attendance days = Present + ½ × Half days</div>
      </div>
    </div>
  </div>
  <div class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title"><i class="bi bi-list-ul"></i> Day-by-day detail</h2></div>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>Date</th><th>Check in</th><th>Check out</th><th>Worked</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach($selEmp['cells'] as $ds=>$c): if(in_array($c['code'],['future','not_joined'],true) && !$c['in']) continue; ?>
          <tr>
            <td><strong><?=e(fmt_date($ds))?></strong><div class="small muted"><?=e(date('l',strtotime($ds)))?></div></td>
            <td><span class="time-chip"><i class="bi bi-box-arrow-in-right"></i><?=e(fmt_time($c['in']))?></span></td>
            <td><span class="time-chip"><i class="bi bi-box-arrow-left"></i><?=e(fmt_time($c['out']))?></span><?php if($c['in'] && !$c['out'] && $ds<date('Y-m-d')):?><div class="small text-danger">No check-out</div><?php endif;?></td>
            <td class="fw-semibold"><?=e(worked_str($c['in'],$c['out']))?></td>
            <td><?=att_badge($c['code'])?><?php if($c['code']==='holiday'):?> <span class="small muted"><?=e($reg['dates'][$ds]['holiday'])?></span><?php endif;?></td>
          </tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
  </div>

<?php else: ?>
  <!-- All employees: register + summary -->
  <div class="panel mb-4">
    <div class="panel-head flex-wrap"><div><h2 class="panel-title"><i class="bi bi-grid-3x3-gap-fill"></i> Attendance register · <?=e($monthLabel)?></h2><div class="panel-sub">Hover a day to see check-in / check-out times. Click an employee for their calendar.</div></div></div>
    <?=att_legend()?>
    <?php if($reg['employees']):?>
    <div class="att-reg-wrap">
      <table class="att-reg">
        <thead><tr><th class="sticky-col">Employee</th>
          <?php foreach($reg['dates'] as $ds=>$m):?><th class="<?= $m['sunday']?'is-sun':($m['holiday']?'is-hol':'') ?><?= $ds===date('Y-m-d')?' is-today':'' ?>"><?=$m['d']?><small><?=substr($m['dow'],0,2)?></small></th><?php endforeach;?>
        </tr></thead>
        <tbody>
        <?php foreach($reg['employees'] as $em):?>
          <tr><td class="sticky-col"><a href="?view=month&month=<?=$month?>&year=<?=$year?>&employee=<?=$em['id']?>" class="cell-user text-decoration-none"><?=avatar($em['name'],'sm',$em['avatar_path'])?><strong><?=e($em['name'])?></strong></a></td>
          <?php foreach($em['cells'] as $ds=>$c):
            $tip=fmt_date($ds).' · '.($c['code']==='holiday'?$reg['dates'][$ds]['holiday']:att_label($c['code'])).($c['in']?' · In '.fmt_time($c['in']):'').($c['out']?' · Out '.fmt_time($c['out']):($c['in']&&$ds<date('Y-m-d')?' · No check-out':'')); ?>
            <td><span class="att-cell s-<?=e($c['code'])?>" title="<?=e($tip)?>" data-bs-toggle="tooltip"><?=e(ATT_CODES[$c['code']][0])?></span></td>
          <?php endforeach;?></tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
    <?php else:?><div class="empty-state"><i class="bi bi-people"></i><strong>No employees</strong>Add employees to see their attendance.</div><?php endif;?>
  </div>

  <div class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title"><i class="bi bi-clipboard-data"></i> Monthly summary</h2><span class="muted small">Counted up to <?=e(fmt_date(min(date('Y-m-d'),$reg['last'])))?></span></div>
    <div class="table-responsive">
      <table class="table att-sum-table">
        <thead><tr><th>Employee</th><th>Working days</th><th>Present</th><th>Half days</th><th>Absent</th><th>Approved leave</th><th>Weekly offs</th><th>Attendance days</th><th></th></tr></thead>
        <tbody>
        <?php foreach($reg['employees'] as $em): $s=$em['summary'];?>
          <tr>
            <td><div class="cell-user"><?=avatar($em['name'],'',$em['avatar_path'])?><div><strong><?=e($em['name'])?></strong><small><?=e($em['email'])?></small></div></div></td>
            <td class="fw-bold"><?=$s['working']?></td>
            <td><span class="num-chip t-success"><?=$s['present']?></span></td>
            <td><span class="num-chip t-warning"><?=$s['half_day']?></span></td>
            <td><span class="num-chip t-danger"><?=$s['absent']?></span></td>
            <td><span class="num-chip t-info"><?=$s['on_leave']?></span></td>
            <td><span class="num-chip"><?=$s['weekly_off']?></span></td>
            <td><strong><?=att_num($s['attendance_days'])?></strong><div class="att-progress sm"><div style="width:<?=$s['percent']?>%"></div></div><small class="muted"><?=$s['percent']?>%</small></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary btn-icon" title="View calendar" href="?view=month&month=<?=$month?>&year=<?=$year?>&employee=<?=$em['id']?>"><i class="bi bi-calendar3"></i></a></td>
          </tr>
        <?php endforeach;?>
        <?php if(!$reg['employees']):?><tr><td colspan="9" class="empty-state"><i class="bi bi-people"></i><strong>No employees</strong></td></tr><?php endif;?>
        </tbody>
      </table>
    </div>
    <div class="small muted mt-3"><i class="bi bi-info-circle"></i> Working days exclude Sundays and holidays. Attendance days = Present + ½ × Half days.</div>
  </div>
<?php endif; ?>

<!-- Holidays -->
<div class="panel">
  <div class="panel-head"><div><h2 class="panel-title"><i class="bi bi-stars"></i> Holidays · <?=e($monthLabel)?></h2><div class="panel-sub">Holidays are excluded from working days, like Sundays.</div></div></div>
  <div class="row g-4">
    <div class="col-lg-5">
      <form method="post" class="d-flex flex-wrap gap-2 align-items-end">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_holiday">
        <div><label class="form-label">Date</label><input type="date" name="holiday_date" class="form-control" required value="<?=e($reg['first'])?>"></div>
        <div class="flex-fill"><label class="form-label">Name</label><input name="holiday_name" class="form-control" maxlength="120" placeholder="e.g. Diwali" required></div>
        <button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add</button>
      </form>
    </div>
    <div class="col-lg-7">
      <?php if($monthHolidays):?>
        <div class="d-flex flex-wrap gap-2">
        <?php foreach($monthHolidays as $h):?>
          <form method="post" class="holiday-chip" data-confirm="<?=e($h['name'])?> on <?=e(fmt_date($h['holiday_date']))?> will count as a normal working day again." data-confirm-title="Remove this holiday?" data-confirm-ok="Remove holiday" data-confirm-tone="danger" data-confirm-icon="calendar-x-fill">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_holiday"><input type="hidden" name="holiday_id" value="<?=$h['id']?>">
            <span><strong><?=e(date('d M',strtotime($h['holiday_date'])))?></strong> <?=e($h['name'])?></span>
            <button class="btn-close" aria-label="Remove"></button>
          </form>
        <?php endforeach;?>
        </div>
      <?php else:?><div class="muted"><i class="bi bi-calendar-x"></i> No holidays added for this month.</div><?php endif;?>
    </div>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php';?>
