<?php
require_once __DIR__.'/includes/bootstrap.php';require_role('employee');$pageTitle='My Leave Requests';$id=user()['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$start=$_POST['start_date']??'';$end=$_POST['end_date']??'';$reason=trim($_POST['reason']??'');
 if($start && $end && $end >= $start && $reason!==''){$q=$pdo->prepare("INSERT INTO leave_requests(user_id,start_date,end_date,reason,status) VALUES(?,?,?,?,'pending')");$q->execute([$id,$start,$end,$reason]);flash('Leave request sent to Super Admin. Wait for approval.');}else flash('Please enter valid dates and a reason.','danger');redirect('/anvayo/leaves.php');}
$q=$pdo->prepare("SELECT * FROM leave_requests WHERE user_id=? ORDER BY created_at DESC");$q->execute([$id]);$rows=$q->fetchAll();require __DIR__.'/includes/header.php';?>
<div class="page-heading">
  <div><h1>Leave Requests</h1><p>Leave is valid only after Super Admin approval.</p></div>
  <span class="badge-soft"><i class="bi bi-airplane-fill"></i> <?=count($rows)?> request<?=count($rows)===1?'':'s'?></span>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="panel sticky-panel">
      <div class="panel-head"><div><h2 class="panel-title"><i class="bi bi-calendar-plus"></i> Apply for leave</h2><div class="panel-sub">Your manager will be notified.</div></div></div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label">From</label><input type="date" name="start_date" class="form-control" min="<?=date('Y-m-d')?>" required></div>
          <div class="col-6"><label class="form-label">To</label><input type="date" name="end_date" class="form-control" min="<?=date('Y-m-d')?>" required></div>
        </div>
        <div class="leave-summary" data-leave-summary hidden></div>
        <label class="form-label">Reason</label>
        <textarea name="reason" class="form-control mb-4" rows="4" placeholder="Briefly describe the reason for your leave" required></textarea>
        <button class="btn btn-primary w-100"><i class="bi bi-send-fill"></i> Submit request</button>
      </form>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-clock-history"></i> Request history</h2></div>
      <?= list_tools('Search your requests…',[['all','All'],['pending','Pending'],['approved','Approved'],['rejected','Rejected']]) ?>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Dates</th><th>Reason</th><th>Status</th><th>Admin response</th></tr></thead>
          <tbody>
          <?php foreach($rows as $r): $days=(int)((strtotime($r['end_date'])-strtotime($r['start_date']))/86400)+1; ?>
            <tr data-status="<?=e($r['status'])?>">
              <td class="text-nowrap"><strong><?=e(fmt_date($r['start_date']))?></strong><div class="small muted">to <?=e(fmt_date($r['end_date']))?> · <?=$days?> day<?=$days===1?'':'s'?></div></td>
              <td><div class="text-clamp" title="<?=e($r['reason'])?>"><?=e($r['reason'])?></div></td>
              <td><?=status_badge($r['status'])?></td>
              <td class="muted"><?=e($r['admin_response'] ?: '—')?></td>
            </tr>
          <?php endforeach;?>
          <?php if(!$rows):?>
            <tr><td colspan="4" class="empty-state"><i class="bi bi-sun"></i><strong>No leave requests yet</strong>Use the form to plan some time off.</td></tr>
          <?php endif;?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__.'/includes/footer.php';?>
