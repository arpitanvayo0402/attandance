<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');$pageTitle='Employees';

if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'add';
 if($action==='add'){
  $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$password=$_POST['password']??'';
  if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<10){keep_old(['name','email']);flash('Enter valid details and a password of at least 10 characters.','danger');}
  elseif(email_owner($email)){keep_old(['name','email']);flash(email_in_use_message(),'danger');}
  else{try{$q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role,status) VALUES(?,?,?,'employee','active')");$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);flash('Employee '.$name.' created.');}
   catch(PDOException $e){keep_old(['name','email']);flash(is_duplicate_error($e)?email_in_use_message():'Could not create the employee. Please try again.','danger');}}
 }
 elseif($action==='edit'){
  $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');$email=trim($_POST['email']??'');
  $status=($_POST['status']??'active')==='inactive'?'inactive':'active';$password=$_POST['password']??'';$confirm=$_POST['password_confirm']??'';
  if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)) flash('Enter a valid name and email address.','danger');
  elseif($password!=='' && strlen($password)<10) flash('New password must be at least 10 characters.','danger');
  elseif($password!=='' && !hash_equals($password,$confirm)) flash('The two passwords do not match.','danger');
  elseif(email_owner($email,$id)) flash(email_in_use_message(),'danger');
  else{
   try{
    if($password!==''){$q=$pdo->prepare("UPDATE users SET name=?,email=?,status=?,password_hash=? WHERE id=? AND role='employee'");$q->execute([$name,$email,$status,password_hash($password,PASSWORD_DEFAULT),$id]);}
    else{$q=$pdo->prepare("UPDATE users SET name=?,email=?,status=? WHERE id=? AND role='employee'");$q->execute([$name,$email,$status,$id]);}
    $exists=$pdo->prepare("SELECT COUNT(*) FROM users WHERE id=? AND role='employee'");$exists->execute([$id]);
    if(!$exists->fetchColumn()) flash('Employee not found.','danger');
    else flash('Employee '.$name.' updated.'.($password!==''?' Password changed.':'').($status==='inactive'?' Sign-in is now blocked.':''));
   }catch(PDOException $e){flash(is_duplicate_error($e)?email_in_use_message():'Could not save the changes. Please try again.','danger');}
  }
 }
 elseif($action==='delete'){
  $id=(int)($_POST['id']??0);
  try{
   $pdo->beginTransaction();
   $q=$pdo->prepare("SELECT name FROM users WHERE id=? AND role='employee' FOR UPDATE");$q->execute([$id]);$name=$q->fetchColumn();
   if($name===false){$pdo->rollBack();flash('Employee not found.','danger');}
   else{
    // tasks.assigned_to / created_by are ON DELETE RESTRICT, so remove this employee's tasks first.
    // Attendance, leave requests and notifications are removed by ON DELETE CASCADE.
    $pdo->prepare("DELETE FROM tasks WHERE assigned_to=? OR created_by=?")->execute([$id,$id]);
    $pdo->prepare("DELETE FROM users WHERE id=? AND role='employee'")->execute([$id]);
    $pdo->commit();flash('Employee '.$name.' and all their records were deleted.');
   }
  }catch(PDOException $e){if($pdo->inTransaction())$pdo->rollBack();flash('Could not delete this employee.','danger');}
 }
 redirect('/anvayo/admin/employees.php');
}

$rows=$pdo->query("SELECT u.id,u.name,u.email,u.avatar_path,u.status,u.created_at,
  (SELECT COUNT(*) FROM attendance a WHERE a.user_id=u.id) att_count,
  (SELECT COUNT(*) FROM leave_requests l WHERE l.user_id=u.id) leave_count,
  (SELECT COUNT(*) FROM tasks t WHERE t.assigned_to=u.id OR t.created_by=u.id) task_count
  FROM users u WHERE u.role='employee' ORDER BY u.created_at DESC")->fetchAll();
$activeCount=count(array_filter($rows,fn($r)=>$r['status']==='active'));
require __DIR__.'/../includes/header.php';?>
<div class="page-heading">
  <div><h1>Employees</h1><p>Create employee login accounts and manage your team.</p></div>
  <span class="badge-soft"><i class="bi bi-people-fill"></i> <?=$activeCount?> active<?= count($rows)>$activeCount ? ' · '.(count($rows)-$activeCount).' inactive' : '' ?></span>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="panel sticky-panel">
      <div class="panel-head"><div><h2 class="panel-title"><i class="bi bi-person-plus-fill"></i> Add employee</h2><div class="panel-sub">They can sign in right away.</div></div></div>
      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add">
        <label class="form-label">Full name</label>
        <div class="input-icon mb-3"><i class="bi bi-person"></i><input name="name" class="form-control" placeholder="e.g. Priya Sharma" value="<?=e(old('name'))?>" required></div>
        <label class="form-label">Email</label>
        <div class="mb-3"><div class="input-icon"><i class="bi bi-envelope"></i><input name="email" type="email" class="form-control" placeholder="name@company.com" value="<?=e(old('email'))?>" data-email-check required></div></div>
        <label class="form-label">Temporary password <span class="muted fw-normal">(10+ chars)</span></label>
        <div class="input-icon pw-field mb-4"><i class="bi bi-key"></i><input name="password" type="password" minlength="10" class="form-control" autocomplete="new-password" required><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
        <button class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> Create employee</button>
      </form>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-person-lines-fill"></i> Team directory</h2></div>
      <?= list_tools('Search by name or email…',[['all','All'],['active','Active'],['inactive','Inactive']]) ?>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Joined</th><th class="text-end">Action</th></tr></thead>
          <tbody>
          <?php foreach($rows as $r):?>
            <tr data-status="<?=e($r['status'])?>">
              <td><div class="cell-user"><?=avatar($r['name'],'',$r['avatar_path'])?><strong class="<?= $r['status']==='inactive'?'muted':'' ?>"><?=e($r['name'])?></strong></div></td>
              <td class="muted"><?=e($r['email'])?></td>
              <td><?=status_badge($r['status'])?></td>
              <td class="muted"><?=e(fmt_date($r['created_at']))?></td>
              <td class="text-end">
                <div class="d-inline-flex gap-1">
                  <button type="button" class="btn btn-sm btn-outline-primary btn-icon" title="Edit" data-bs-toggle="modal" data-bs-target="#editEmpModal"
                    data-id="<?=$r['id']?>" data-name="<?=e($r['name'])?>" data-email="<?=e($r['email'])?>" data-status="<?=e($r['status'])?>"><i class="bi bi-pencil"></i></button>
                  <button type="button" class="btn btn-sm btn-outline-danger btn-icon" title="Delete" data-bs-toggle="modal" data-bs-target="#deleteEmpModal"
                    data-id="<?=$r['id']?>" data-name="<?=e($r['name'])?>" data-email="<?=e($r['email'])?>" data-status="<?=e($r['status'])?>"
                    data-att="<?=(int)$r['att_count']?>" data-leaves="<?=(int)$r['leave_count']?>" data-tasks="<?=(int)$r['task_count']?>"><i class="bi bi-trash"></i></button>
                </div>
              </td>
            </tr>
          <?php endforeach;?>
          <?php if(!$rows):?>
            <tr><td colspan="5" class="empty-state"><i class="bi bi-people"></i><strong>No employees yet</strong>Add your first team member using the form.</td></tr>
          <?php endif;?>
          </tbody>
        </table>
      </div>
      <div class="small muted mt-3"><i class="bi bi-info-circle"></i> Set an employee to <strong>Inactive</strong> to block sign-in but keep their attendance history. Deleting removes everything.</div>
    </div>
  </div>
</div>

<!-- Edit -->
<div class="modal fade logout-modal" id="editEmpModal" tabindex="-1" aria-labelledby="editEmpTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body text-start" style="padding:28px">
        <div class="d-flex align-items-center gap-3 mb-4">
          <span class="stat-icon ic-indigo"><i class="bi bi-pencil-square"></i></span>
          <div><h2 id="editEmpTitle" class="mb-0">Edit employee</h2><div class="muted small">Leave the password blank to keep it unchanged.</div></div>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form method="post" autocomplete="off">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id">
          <label class="form-label">Full name</label>
          <div class="input-icon mb-3"><i class="bi bi-person"></i><input name="name" class="form-control" required></div>
          <label class="form-label">Email</label>
          <div class="mb-3"><div class="input-icon"><i class="bi bi-envelope"></i><input name="email" type="email" class="form-control" data-email-check required></div></div>
          <label class="form-label">Status</label>
          <select name="status" class="form-select mb-3"><option value="active">Active — can sign in</option><option value="inactive">Inactive — sign-in blocked, history kept</option></select>
          <div class="row g-2 mb-4">
            <div class="col-sm-6"><label class="form-label">New password</label><div class="pw-field position-relative"><input name="password" type="password" minlength="10" class="form-control" placeholder="Unchanged" autocomplete="new-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div></div>
            <div class="col-sm-6"><label class="form-label">Confirm new password</label><div class="pw-field position-relative"><input name="password_confirm" type="password" minlength="10" class="form-control" placeholder="Unchanged" autocomplete="new-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div></div>
          </div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary flex-fill"><i class="bi bi-check-lg"></i> Save changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Delete -->
<div class="modal fade logout-modal" id="deleteEmpModal" tabindex="-1" aria-labelledby="deleteEmpTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body" style="padding:28px">
        <div class="d-flex align-items-start gap-3 mb-3">
          <span class="stat-icon" style="background:linear-gradient(135deg,#ef4444,#e11d48)"><i class="bi bi-person-x"></i></span>
          <div class="text-start"><h2 id="deleteEmpTitle" class="mb-1">Delete employee?</h2><p class="muted mb-0"><strong data-fill="name"></strong> will lose access immediately. This can't be undone.</p></div>
        </div>
        <div class="lo-section-label">This will also permanently delete</div>
        <div class="lo-stats">
          <div class="lo-stat"><i class="bi bi-calendar-check-fill ic-green"></i><strong data-fill="att"></strong><small>Attendance records</small></div>
          <div class="lo-stat"><i class="bi bi-airplane-fill ic-sky"></i><strong data-fill="leaves"></strong><small>Leave requests</small></div>
          <div class="lo-stat"><i class="bi bi-kanban-fill ic-pink"></i><strong data-fill="tasks"></strong><small>Tasks</small></div>
        </div>
        <form method="post" class="lo-note info" data-deactivate>
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="edit">
          <input type="hidden" name="id"><input type="hidden" name="name"><input type="hidden" name="email"><input type="hidden" name="status" value="inactive">
          <i class="bi bi-lightbulb-fill"></i>
          <div class="text-start"><strong>Want to keep their history?</strong>Deactivate instead — sign-in is blocked but reports stay complete.
            <div class="mt-2"><button class="btn btn-sm btn-light"><i class="bi bi-person-dash"></i> Deactivate instead</button></div></div>
        </form>
        <form method="post" class="d-flex gap-2">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id">
          <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-danger-grad flex-fill"><i class="bi bi-trash"></i> Delete permanently</button>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
document.getElementById('editEmpModal').addEventListener('show.bs.modal', e => {
  const d = e.relatedTarget.dataset, form = e.target.querySelector('form'), f = form.elements;
  form.reset();
  f['id'].value = d.id; f['name'].value = d.name; f['email'].value = d.email; f['status'].value = d.status;
});
document.getElementById('deleteEmpModal').addEventListener('show.bs.modal', e => {
  const d = e.relatedTarget.dataset, m = e.target;
  ['name','att','leaves','tasks'].forEach(k => m.querySelector(`[data-fill="${k}"]`).textContent = d[k]);
  m.querySelectorAll('form').forEach(form => { form.elements['id'].value = d.id; });
  const deact = m.querySelector('[data-deactivate]');
  deact.elements['name'].value = d.name; deact.elements['email'].value = d.email;
  deact.style.display = d.status === 'active' ? '' : 'none';   // already inactive → nothing to suggest
});
</script>
<?php require __DIR__.'/../includes/footer.php';?>
