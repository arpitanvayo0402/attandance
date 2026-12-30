<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');$pageTitle='Leave Requests';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$id=(int)($_POST['id']??0);$status=$_POST['status']??'';$response=trim($_POST['response']??'');if(in_array($status,['approved','rejected'],true)){$q=$pdo->prepare("UPDATE leave_requests SET status=?,admin_response=?,reviewed_by=?,reviewed_at=NOW() WHERE id=? AND status='pending'");$q->execute([$status,$response,user()['id'],$id]);flash('Leave request '.$status.'.');}redirect('/anvayo/admin/leaves.php');}
$rows=$pdo->query("SELECT l.*,u.name,u.email,u.avatar_path FROM leave_requests l JOIN users u ON u.id=l.user_id ORDER BY FIELD(l.status,'pending','approved','rejected'),l.created_at DESC")->fetchAll();
$counts=['pending'=>0,'approved'=>0,'rejected'=>0];foreach($rows as $r){$counts[$r['status']]=($counts[$r['status']]??0)+1;}
require __DIR__.'/../includes/header.php';?>
<div class="page-heading"><div><h1>Leave Requests</h1><p>Review employee leave applications and record your decision.</p></div></div>

<div class="row g-3 mb-4">
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-amber"><i class="bi bi-hourglass-split"></i></div><div><div class="label">Pending</div><div class="value"><?=$counts['pending']?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-green"><i class="bi bi-check-circle-fill"></i></div><div><div class="label">Approved</div><div class="value"><?=$counts['approved']?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-pink"><i class="bi bi-x-circle-fill"></i></div><div><div class="label">Rejected</div><div class="value"><?=$counts['rejected']?></div></div></div></div>
</div>

<div class="panel">
  <?= list_tools('Search by employee, email or reason…',[['all','All'],['pending','Pending'],['approved','Approved'],['rejected','Rejected']],'pending') ?>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Employee</th><th>Dates</th><th>Reason</th><th>Status</th><th style="min-width:240px">Decision</th></tr></thead>
      <tbody>
      <?php foreach($rows as $r): $days=(int)((strtotime($r['end_date'])-strtotime($r['start_date']))/86400)+1; ?>
        <tr data-status="<?=e($r['status'])?>">
          <td><div class="cell-user"><?=avatar($r['name'],'',$r['avatar_path'])?><div><strong><?=e($r['name'])?></strong><small><?=e($r['email'])?></small></div></div></td>
          <td class="text-nowrap"><strong><?=e(fmt_date($r['start_date']))?></strong><div class="small muted">to <?=e(fmt_date($r['end_date']))?> · <?=$days?> day<?=$days===1?'':'s'?></div></td>
          <td><div class="text-clamp" title="<?=e($r['reason'])?>"><?=e($r['reason'])?></div></td>
          <td><?=status_badge($r['status'])?></td>
          <td>
          <?php if($r['status']==='pending'):?>
            <form method="post" class="d-flex flex-column gap-2">
              <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=$r['id']?>">
              <input name="response" class="form-control form-control-sm" placeholder="Optional response">
              <div class="d-flex gap-2">
                <button name="status" value="approved" class="btn btn-sm btn-success flex-fill"><i class="bi bi-check-lg"></i> Approve</button>
                <button name="status" value="rejected" class="btn btn-sm btn-outline-danger flex-fill"><i class="bi bi-x-lg"></i> Reject</button>
              </div>
            </form>
          <?php else:?>
            <span class="muted"><?=e($r['admin_response'] ?: '—')?></span>
          <?php endif;?>
          </td>
        </tr>
      <?php endforeach;?>
      <?php if(!$rows):?>
        <tr><td colspan="5" class="empty-state"><i class="bi bi-inbox"></i><strong>No leave requests</strong>New applications will show up here.</td></tr>
      <?php endif;?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__.'/../includes/footer.php';?>
