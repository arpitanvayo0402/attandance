<?php
require_once __DIR__.'/includes/bootstrap.php';require_role('employee');$pageTitle='My Attendance';$id=user()['id'];
$todayDate=date('Y-m-d');$offReason=att_non_working_reason($pdo,$todayDate);
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'';$now=date('Y-m-d H:i:s');
 $q=$pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND attendance_date=?");$q->execute([$id,$todayDate]);$row=$q->fetch();
 if($offReason && $action==='in'){flash('Today is a '.$offReason[1].'. No check-in is required.','info');}
 elseif($action==='in' && !$row){
  // Status is calculated on the server from the real time. INSERT IGNORE + the unique (user_id, attendance_date) key blocks duplicates, even on double-clicks.
  $status=att_compute_status($pdo,$now,null);
  $ins=$pdo->prepare("INSERT IGNORE INTO attendance(user_id,attendance_date,check_in,status) VALUES(?,?,?,?)");$ins->execute([$id,$todayDate,$now,$status]);
  if($ins->rowCount()) flash('Check-in recorded at '.date('h:i A',strtotime($now)).($status==='half_day'?' — marked as Half Day (after '.date('g:i A',strtotime(att_cutoff($pdo))).').':'.'));
  else flash('You have already checked in today.','warning');}
 elseif($action==='out' && $row && !$row['check_out']){
  $status=att_compute_status($pdo,$row['check_in'],$now);
  // "check_out IS NULL" makes a second check-out a no-op.
  $up=$pdo->prepare("UPDATE attendance SET check_out=?,status=? WHERE id=? AND user_id=? AND check_out IS NULL");$up->execute([$now,$status,$row['id'],$id]);
  if($up->rowCount()) $_SESSION['checkout_summary']=['in'=>$row['check_in'],'out'=>$now,'status'=>$status]; // shown as a pop-up on the next page load
  else flash('You have already checked out today.','warning');}
 else flash('This attendance action is not allowed.','warning');
 $then=$_POST['then']??'';  // where to go afterwards: sign out, back to the dashboard, or this page
 redirect($then==='logout'?'/anvayo/auth/logout.php':($then==='dashboard'?'/anvayo/employee/dashboard.php':'/anvayo/attendance.php'));}
// Monthly calendar (read-only for employees)
$calMonth=preg_match('/^\d{4}-\d{2}$/',$_GET['month']??'')?$_GET['month']:date('Y-m');[$cy,$cm]=array_map('intval',explode('-',$calMonth));if($cm<1||$cm>12){$cy=(int)date('Y');$cm=(int)date('n');}
$myReg=att_month_register($pdo,$cy,$cm,(int)$id);$myEmp=$myReg['employees'][0]??null;
$prevM=date('Y-m',strtotime($myReg['first'].' -1 month'));$nextM=date('Y-m',strtotime($myReg['first'].' +1 month'));
$q=$pdo->prepare("SELECT * FROM attendance WHERE user_id=? ORDER BY attendance_date DESC LIMIT 60");$q->execute([$id]);$rows=$q->fetchAll();$q=$pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND attendance_date=CURDATE()");$q->execute([$id]);$today=$q->fetch();
$coSummary=$_SESSION['checkout_summary']??null;unset($_SESSION['checkout_summary']);
$cutoff=att_cutoff($pdo);$cutLabel=date('g:i A',strtotime($cutoff));$stdHours=max(1,(float)att_setting($pdo,'standard_work_hours','8'));
function worked(?string $in, ?string $out): string { if(!$in||!$out) return '—'; $m=max(0,(int)round((strtotime($out)-strtotime($in))/60)); return intdiv($m,60).'h '.str_pad((string)($m%60),2,'0',STR_PAD_LEFT).'m'; }
require __DIR__.'/includes/header.php';?>
<div class="page-heading"><div><h1>My Attendance</h1><p>Record your daily check-in and check-out.</p></div></div>

<div class="hero">
  <div class="clock-card">
    <div>
      <div class="hero-chip mb-3"><i class="bi bi-calendar3"></i> <?=date('l, d F Y')?></div>
      <div class="clock-time" data-live-clock><?=date('h:i:s A')?></div>
      <div class="clock-meta">
        <div class="meta"><small>Status</small><strong><?= $today?att_label(att_record_code($today)).($today['check_out']?'':' · in progress'):($offReason?e($offReason[1]):'Not marked yet') ?></strong></div>
        <div class="meta"><small>Check in</small><strong><?=e(fmt_time($today['check_in']??null))?></strong></div>
        <div class="meta"><small>Check out</small><strong><?=e(fmt_time($today['check_out']??null))?></strong></div>
      </div>
    </div>
    <form method="post">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <?php if(!$today && $offReason):?>
        <button class="btn btn-punch" disabled><i class="bi bi-<?= $offReason[0]==='weekly_off'?'cup-hot':'stars' ?>"></i> <?= $offReason[0]==='weekly_off'?'Weekly Off':'Holiday' ?></button>
      <?php elseif(!$today):?>
        <button name="action" value="in" class="btn btn-punch"><i class="bi bi-box-arrow-in-right"></i> Check In</button>
      <?php elseif(!$today['check_out']):?>
        <button type="button" class="btn btn-punch out" data-bs-toggle="modal" data-bs-target="#checkoutModal"><i class="bi bi-box-arrow-left"></i> Check Out</button>
      <?php else:?>
        <button class="btn btn-punch" disabled><i class="bi bi-check2-circle"></i> Completed</button>
      <?php endif;?>
    </form>
  </div>
</div>

<?php if($today && !$today['check_out']):
  $inAfterCut = date('H:i:s',strtotime($today['check_in'])) > $cutoff;
  $previewStatus = att_compute_status($pdo,$today['check_in'],date('Y-m-d H:i:s')); ?>
<!-- ============ Check-out confirmation ============ -->
<div class="modal fade logout-modal" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutTitle" aria-hidden="true"
     data-checkin="<?=e(date('H:i:s',strtotime($today['check_in'])))?>" data-checkin-ms="<?=strtotime($today['check_in'])*1000?>"
     data-cutoff="<?=e($cutoff)?>" data-cutoff-label="<?=e($cutLabel)?>" data-std-hours="<?=e($stdHours)?>" data-tz="<?=e(date_default_timezone_get())?>" <?= isset($_GET['checkout'])?'data-auto-show':'' ?>>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="lo-head co-head">
        <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="lo-clock" data-live-clock><?=date('h:i:s A')?></div>
        <div class="lo-date"><?=date('l, d F Y')?></div>
        <div class="lo-avatar co-icon"><span><i class="bi bi-box-arrow-left"></i></span></div>
      </div>
      <div class="modal-body">
        <h2 id="checkoutTitle">Ready to check out?</h2>
        <div class="lo-who"><span><i class="bi bi-sunrise"></i> Your shift started at <strong><?=e(fmt_time($today['check_in']))?></strong></span></div>

        <div class="lo-section-label">Today's shift</div>
        <div class="lo-stats">
          <div class="lo-stat"><i class="bi bi-box-arrow-in-right ic-green"></i><strong><?=e(fmt_time($today['check_in']))?></strong><small>Check in</small></div>
          <div class="lo-stat"><i class="bi bi-stopwatch-fill ic-indigo"></i><strong data-worked-since="<?=strtotime($today['check_in'])*1000?>"><?=e(worked($today['check_in'],date('Y-m-d H:i:s')))?></strong><small>Worked</small></div>
          <div class="lo-stat"><i class="bi bi-<?= $previewStatus==='half_day'?'circle-half ic-amber':'patch-check-fill ic-green' ?>" data-co-status-icon></i><strong data-co-status><?=e(att_label($previewStatus))?></strong><small>Today's status</small></div>
        </div>

        <div class="co-progress-wrap">
          <div class="d-flex justify-content-between small fw-semibold mb-1"><span class="muted">Shift progress</span><span data-co-progress-label></span></div>
          <div class="att-progress"><div data-co-progress style="width:0%"></div></div>
        </div>

        <div class="lo-note <?= $previewStatus==='half_day'?'warn':'ok' ?>" data-co-note>
          <?php if($inAfterCut):?>
            <i class="bi bi-info-circle-fill"></i><div><strong>Today is a Half Day</strong>You checked in after <?=e($cutLabel)?>.</div>
          <?php elseif($previewStatus==='half_day'):?>
            <i class="bi bi-exclamation-triangle-fill"></i><div><strong>Leaving before <?=e($cutLabel)?>?</strong>Checking out now will mark today as a <b>Half Day</b>.</div>
          <?php else:?>
            <i class="bi bi-check-circle-fill"></i><div><strong>You're set for a full day</strong>Checking out now records today as <b>Present</b>.</div>
          <?php endif;?>
        </div>

        <form method="post" class="lo-actions">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="out">
          <div class="row-btns">
            <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal"><i class="bi bi-arrow-left"></i> Keep working</button>
            <button class="btn btn-success flex-fill" data-co-submit><i class="bi bi-box-arrow-left"></i> Confirm check-out</button>
          </div>
        </form>
      </div>
      <div class="lo-foot"><i class="bi bi-shield-check"></i> Check-out time is recorded by the server and can't be edited</div>
    </div>
  </div>
</div>
<script>
// Live preview of today's status inside the check-out pop-up (the server makes the final decision).
(() => {
  const m = document.getElementById('checkoutModal'); if (!m) return;
  const d = m.dataset, nowStr = () => new Date().toLocaleTimeString('en-GB', { timeZone: d.tz, hourCycle: 'h23' });
  const refresh = () => {
    const now = nowStr(), half = d.checkin > d.cutoff || now < d.cutoff;
    m.querySelector('[data-co-status]').textContent = half ? 'Half Day' : 'Present';
    m.querySelector('[data-co-status-icon]').className = 'bi bi-' + (half ? 'circle-half ic-amber' : 'patch-check-fill ic-green');
    const note = m.querySelector('[data-co-note]');
    note.className = 'lo-note ' + (half ? 'warn' : 'ok');
    note.innerHTML = d.checkin > d.cutoff
      ? `<i class="bi bi-info-circle-fill"></i><div><strong>Today is a Half Day</strong>You checked in after ${d.cutoffLabel}.</div>`
      : half
        ? `<i class="bi bi-exclamation-triangle-fill"></i><div><strong>Leaving before ${d.cutoffLabel}?</strong>Checking out now will mark today as a <b>Half Day</b>.</div>`
        : `<i class="bi bi-check-circle-fill"></i><div><strong>You're set for a full day</strong>Checking out now records today as <b>Present</b>.</div>`;
    const mins = Math.max(0, Math.round((Date.now() - Number(d.checkinMs)) / 60000)), target = Number(d.stdHours) * 60;
    m.querySelector('[data-co-progress]').style.width = Math.min(100, mins / target * 100) + '%';
    m.querySelector('[data-co-progress-label]').textContent = `${Math.floor(mins / 60)}h ${String(mins % 60).padStart(2, '0')}m of ${d.stdHours}h`;
  };
  m.addEventListener('show.bs.modal', refresh);
  setInterval(refresh, 30000);
  m.querySelector('form').addEventListener('submit', () => {          // prevent double submits
    const b = m.querySelector('[data-co-submit]'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Checking out…';
  });
})();
</script>
<?php endif; ?>

<?php if($coSummary): $coHalf=$coSummary['status']==='half_day'; ?>
<!-- ============ Shift completed summary ============ -->
<div class="modal fade logout-modal" id="shiftDoneModal" tabindex="-1" aria-labelledby="shiftDoneTitle" aria-hidden="true" data-auto-show>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="lo-head co-done-head">
        <span class="blob b1"></span><span class="blob b2"></span>
        <?php for($i=0;$i<14;$i++):?><span class="confetti" style="--x:<?=($i*7+5)?>%;--d:<?=($i%5)*0.18?>s;--c:<?=['#fde68a','#a7f3d0','#fff','#c7d2fe','#fbcfe8'][$i%5]?>"></span><?php endfor;?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="lo-clock"><?=e(fmt_time($coSummary['out']))?></div>
        <div class="lo-date">Checked out · <?=e(date('l, d F Y',strtotime($coSummary['out'])))?></div>
        <div class="lo-avatar co-icon done"><span><i class="bi bi-check-lg"></i></span></div>
      </div>
      <div class="modal-body">
        <h2 id="shiftDoneTitle"><?= $coHalf?'Checked out':'Shift completed!' ?></h2>
        <div class="lo-who"><span>Great work today, <?=e(strtok(user()['name'],' '))?>. See you next time!</span></div>

        <div class="lo-section-label">Shift summary</div>
        <div class="lo-stats">
          <div class="lo-stat"><i class="bi bi-box-arrow-in-right ic-green"></i><strong><?=e(fmt_time($coSummary['in']))?></strong><small>Check in</small></div>
          <div class="lo-stat"><i class="bi bi-box-arrow-left ic-pink"></i><strong><?=e(fmt_time($coSummary['out']))?></strong><small>Check out</small></div>
          <div class="lo-stat"><i class="bi bi-stopwatch-fill ic-indigo"></i><strong><?=e(worked($coSummary['in'],$coSummary['out']))?></strong><small>Worked</small></div>
        </div>

        <div class="co-result <?= $coHalf?'half':'full' ?>">
          <i class="bi bi-<?= $coHalf?'circle-half':'patch-check-fill' ?>"></i>
          <div><small>Today is recorded as</small><strong><?= $coHalf?'Half Day':'Present (Full Day)' ?></strong>
          <?php if($coHalf):?><span><?= date('H:i:s',strtotime($coSummary['in']))>$cutoff ? 'Checked in after '.e($cutLabel) : 'Checked out before '.e($cutLabel) ?></span><?php endif;?></div>
        </div>

        <button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal"><i class="bi bi-hand-thumbs-up"></i> Done</button>
      </div>
      <div class="lo-foot"><i class="bi bi-check-circle-fill"></i> Your attendance for today is saved</div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if($myEmp): $s=$myEmp['summary']; ?>
<div class="panel mb-4">
  <div class="panel-head flex-wrap">
    <div><h2 class="panel-title"><i class="bi bi-calendar3"></i> <?=e(date('F Y',strtotime($myReg['first'])))?></h2><div class="panel-sub">Check in after <?=e(date('g:i A',strtotime(att_cutoff($pdo))))?> or check out before it = Half Day · Sundays are weekly off</div></div>
    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-light btn-icon" href="?month=<?=$prevM?>" title="Previous month"><i class="bi bi-chevron-left"></i></a>
      <a class="btn btn-sm btn-light" href="?month=<?=date('Y-m')?>">This month</a>
      <a class="btn btn-sm btn-light btn-icon" href="?month=<?=$nextM?>" title="Next month"><i class="bi bi-chevron-right"></i></a>
    </div>
  </div>
  <div class="att-sum-grid mb-3">
    <div><small>Working days</small><strong><?=$s['working']?></strong></div>
    <div class="t-success"><small>Present</small><strong><?=$s['present']?></strong></div>
    <div class="t-warning"><small>Half days</small><strong><?=$s['half_day']?></strong></div>
    <div class="t-danger"><small>Absent</small><strong><?=$s['absent']?></strong></div>
    <div class="t-info"><small>Approved leave</small><strong><?=$s['on_leave']?></strong></div>
    <div><small>Weekly offs</small><strong><?=$s['weekly_off']?></strong></div>
    <div class="t-brand"><small>Attendance days</small><strong><?=att_num($s['attendance_days'])?></strong></div>
  </div>
  <?=att_legend()?>
  <?=att_calendar($myReg,$myEmp)?>
</div>
<?php endif;?>

<div class="panel">
  <div class="panel-head"><h2 class="panel-title"><i class="bi bi-clock-history"></i> Attendance history</h2><span class="muted small">Last 60 days</span></div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Date</th><th>Check in</th><th>Check out</th><th>Worked</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach($rows as $r):?>
        <tr>
          <td><strong><?=e(fmt_date($r['attendance_date']))?></strong><div class="small muted"><?=e(date('l',strtotime($r['attendance_date'])))?></div></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-in-right"></i><?=e(fmt_time($r['check_in']))?></span></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-left"></i><?=e(fmt_time($r['check_out']))?></span></td>
          <td class="fw-semibold"><?=e(worked($r['check_in'],$r['check_out']))?></td>
          <td><?=att_badge(att_record_code($r))?></td>
        </tr>
      <?php endforeach;?>
      <?php if(!$rows):?>
        <tr><td colspan="5" class="empty-state"><i class="bi bi-calendar-x"></i><strong>No attendance yet</strong>Your check-ins will appear here.</td></tr>
      <?php endif;?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__.'/includes/footer.php';?>
