<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('employee');$pageTitle='My Dashboard';$id=user()['id'];
$q=$pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND attendance_date=CURDATE()");$q->execute([$id]);$today=$q->fetch();
$q=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assigned_to=? AND status<>'completed'");$q->execute([$id]);$open=(int)$q->fetchColumn();
$q=$pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id=? AND status='pending'");$q->execute([$id]);$leaves=(int)$q->fetchColumn();
$offToday=att_non_working_reason($pdo,date('Y-m-d'));
$todayLabel=$today?($today['check_out']?att_label(att_record_code($today)):'Checked in'):($offToday?($offToday[0]==='weekly_off'?'Weekly Off':'Holiday'):'Not marked');
require __DIR__.'/../includes/header.php';?>
<div class="hero">
  <div class="hero-row">
    <div>
      <h1><?=e(greeting())?>, <?=e(strtok(user()['name'],' '))?></h1>
      <p>Here is your personal work summary for today.</p>
    </div>
    <?php if(!$today && !$offToday):?>
      <a class="btn btn-light btn-lg" href="/anvayo/attendance.php"><i class="bi bi-fingerprint"></i> Check in now</a>
    <?php else:?>
      <span class="hero-chip"><i class="bi bi-<?= $today?'check-circle-fill':'cup-hot-fill' ?>"></i> <?=e($todayLabel)?><?= $today?' at '.e(fmt_time($today['check_in'])):' — enjoy your day off' ?></span>
    <?php endif;?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="stat-card"><div class="stat-icon <?= $today?'ic-green':'ic-amber' ?>"><i class="bi bi-<?= $today?'person-check-fill':'clock-fill' ?>"></i></div><div><div class="label">Today's attendance</div><div class="value sm"><?=e($todayLabel)?></div><div class="hint"><?= $today?'In at '.e(fmt_time($today['check_in'])):($offToday?'No check-in needed today':'Remember to check in') ?></div></div></div></div>
  <div class="col-md-4"><div class="stat-card"><div class="stat-icon ic-indigo"><i class="bi bi-kanban-fill"></i></div><div><div class="label">Open tasks</div><div class="value"><?=$open?></div><div class="hint">Assigned to you</div></div></div></div>
  <div class="col-md-4"><div class="stat-card"><div class="stat-icon ic-pink"><i class="bi bi-airplane-fill"></i></div><div><div class="label">Pending leave requests</div><div class="value"><?=$leaves?></div><div class="hint">Awaiting approval</div></div></div></div>
</div>

<div class="panel">
  <div class="panel-head"><h2 class="panel-title"><i class="bi bi-lightning-charge-fill"></i> Quick actions</h2></div>
  <div class="action-grid">
    <a class="action-tile" href="/anvayo/attendance.php"><span class="stat-icon ic-green"><i class="bi bi-fingerprint"></i></span><span>Mark attendance<small>Check in or out</small></span><i class="bi bi-arrow-right"></i></a>
    <a class="action-tile" href="/anvayo/leaves.php"><span class="stat-icon ic-pink"><i class="bi bi-airplane"></i></span><span>Apply for leave<small>Request time off</small></span><i class="bi bi-arrow-right"></i></a>
    <a class="action-tile" href="/anvayo/tasks.php"><span class="stat-icon ic-indigo"><i class="bi bi-list-check"></i></span><span>View tasks<small>Update your progress</small></span><i class="bi bi-arrow-right"></i></a>
  </div>
</div>
<?php require __DIR__.'/../includes/footer.php';?>
