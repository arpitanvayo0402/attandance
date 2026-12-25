<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');
$pageTitle='Overview';
$stats=[
'Employees'=>(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='employee' AND status='active'")->fetchColumn(),
'Present Today'=>(int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE() AND check_in IS NOT NULL")->fetchColumn(),
'Pending Leaves'=>(int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn(),
'Open Tasks'=>(int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status<>'completed'")->fetchColumn()
];
$recent=$pdo->query("SELECT a.*,u.name,u.avatar_path FROM attendance a JOIN users u ON u.id=a.user_id WHERE a.attendance_date=CURDATE() ORDER BY a.check_in DESC LIMIT 8")->fetchAll();
$statMeta=[
'Employees'=>['people-fill','ic-indigo','Active team members','/anvayo/admin/employees.php'],
'Present Today'=>['person-check-fill','ic-green','Checked in today','/anvayo/admin/attendance.php'],
'Pending Leaves'=>['hourglass-split','ic-amber','Awaiting your review','/anvayo/admin/leaves.php'],
'Open Tasks'=>['kanban-fill','ic-pink','Not yet completed','/anvayo/tasks.php'],
];
$rate=$stats['Employees']>0?min(100,round($stats['Present Today']/$stats['Employees']*100)):0;
require __DIR__.'/../includes/header.php';?>
<div class="hero">
  <div class="hero-row">
    <div>
      <h1><?=e(greeting())?>, <?=e(strtok(user()['name'],' '))?></h1>
      <p>Here is your company attendance and task overview for today.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <span class="hero-chip"><i class="bi bi-graph-up-arrow"></i> <?=$rate?>% attendance today</span>
      <a class="btn btn-light" href="/anvayo/tasks.php"><i class="bi bi-plus-lg"></i> New task</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
<?php foreach($stats as $k=>$v): [$icon,$cls,$hint,$href]=$statMeta[$k]; ?>
  <div class="col-6 col-xl-3">
    <a href="<?=$href?>" class="text-decoration-none">
      <div class="stat-card">
        <div class="stat-icon <?=$cls?>"><i class="bi bi-<?=$icon?>"></i></div>
        <div><div class="label"><?=e($k)?></div><div class="value"><?=e($v)?></div><div class="hint d-none d-sm-block"><?=e($hint)?></div></div>
      </div>
    </a>
  </div>
<?php endforeach;?>
</div>

<div class="panel">
  <div class="panel-head">
    <div><h2 class="panel-title"><i class="bi bi-clock-history"></i> Today's attendance</h2></div>
    <a href="/anvayo/admin/attendance.php" class="btn btn-sm btn-outline-primary">View all <i class="bi bi-arrow-right"></i></a>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Employee</th><th>Check in</th><th>Check out</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach($recent as $r):?>
        <tr>
          <td><div class="cell-user"><?=avatar($r['name'],'',$r['avatar_path'])?><strong><?=e($r['name'])?></strong></div></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-in-right"></i><?=e(fmt_time($r['check_in']))?></span></td>
          <td><span class="time-chip"><i class="bi bi-box-arrow-left"></i><?=e(fmt_time($r['check_out']))?></span></td>
          <td><?=status_badge($r['status'] ?? 'present')?></td>
        </tr>
      <?php endforeach;?>
      <?php if(!$recent):?>
        <tr><td colspan="4" class="empty-state"><i class="bi bi-calendar-x"></i><strong>No check-ins yet</strong>Attendance marked today will appear here.</td></tr>
      <?php endif;?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__.'/../includes/footer.php';?>
