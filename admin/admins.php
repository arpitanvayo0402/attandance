<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');$pageTitle='Administrators';$meId=(int)user()['id'];

if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'';
 if($action==='add'){
  $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$password=$_POST['password']??'';$confirm=$_POST['password_confirm']??'';
  $err=null;
  if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)) $err='Enter a valid name and email address.';
  elseif(strlen($password)<10) $err='Password must be at least 10 characters.';
  elseif(!hash_equals($password,$confirm)) $err='The two passwords do not match.';
  elseif(email_owner($email)) $err=email_in_use_message();
  else{try{$pdo->prepare("INSERT INTO users(name,email,password_hash,role,status) VALUES(?,?,?,'super_admin','active')")->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);flash('Super Admin '.$name.' added.');}
   catch(PDOException $e){$err=is_duplicate_error($e)?email_in_use_message():'Could not add the Super Admin. Please try again.';}}
  if($err){keep_old(['name','email']);flash($err,'danger');}
 }
 elseif($action==='edit'){
  $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');$email=trim($_POST['email']??'');
  $status=($_POST['status']??'active')==='inactive'?'inactive':'active';$password=$_POST['password']??'';$confirm=$_POST['password_confirm']??'';
  if($id===$meId) $status='active'; // you can never deactivate yourself
  if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)) flash('Enter a valid name and email address.','danger');
  elseif($password!=='' && strlen($password)<10) flash('New password must be at least 10 characters.','danger');
  elseif($password!=='' && !hash_equals($password,$confirm)) flash('The two passwords do not match.','danger');
  elseif(email_owner($email,$id)) flash(email_in_use_message(),'danger');
  else{
   try{
    $pdo->beginTransaction();
    $admins=$pdo->query("SELECT id,status FROM users WHERE role='super_admin' FOR UPDATE")->fetchAll(PDO::FETCH_KEY_PAIR);
    $activeOthers=count(array_filter($admins,fn($s,$k)=>$s==='active'&&$k!==$id,ARRAY_FILTER_USE_BOTH));
    if(!isset($admins[$id])){$pdo->rollBack();flash('Super Admin not found.','danger');}
    elseif($status==='inactive' && $activeOthers<1){$pdo->rollBack();flash('At least one active Super Admin must remain.','danger');}
    else{
     if($password!==''){$pdo->prepare("UPDATE users SET name=?,email=?,status=?,password_hash=? WHERE id=? AND role='super_admin'")->execute([$name,$email,$status,password_hash($password,PASSWORD_DEFAULT),$id]);}
     else{$pdo->prepare("UPDATE users SET name=?,email=?,status=? WHERE id=? AND role='super_admin'")->execute([$name,$email,$status,$id]);}
     $pdo->commit();flash('Super Admin '.$name.' updated.'.($password!==''?' Password changed.':''));
    }
   }catch(PDOException $e){if($pdo->inTransaction())$pdo->rollBack();flash(is_duplicate_error($e)?email_in_use_message():'Could not save the changes. Please try again.','danger');}
  }
 }
 elseif($action==='delete'){
  $id=(int)($_POST['id']??0);
  if($id===$meId) flash('You cannot delete your own account.','danger');
  else{
   try{
    $pdo->beginTransaction();
    // Lock the admin rows so two admins can't delete each other at the same moment and leave none.
    $admins=$pdo->query("SELECT id,name FROM users WHERE role='super_admin' FOR UPDATE")->fetchAll(PDO::FETCH_KEY_PAIR);
    if(!isset($admins[$id])){$pdo->rollBack();flash('Super Admin not found.','danger');}
    elseif(count($admins)<=1){$pdo->rollBack();flash('At least one Super Admin must remain.','danger');}
    else{
     // tasks.created_by has no ON DELETE rule, so hand those tasks to the admin performing the delete.
     $pdo->prepare("UPDATE tasks SET created_by=? WHERE created_by=?")->execute([$meId,$id]);
     $pdo->prepare("DELETE FROM users WHERE id=? AND role='super_admin'")->execute([$id]);
     $pdo->commit();flash('Super Admin '.$admins[$id].' deleted. Their tasks were transferred to you.');
    }
   }catch(PDOException $e){if($pdo->inTransaction())$pdo->rollBack();flash('Could not delete this Super Admin.','danger');}
  }
 }
 redirect('/anvayo/admin/admins.php');
}

$rows=$pdo->query("SELECT u.id,u.name,u.email,u.avatar_path,u.status,u.created_at,(SELECT COUNT(*) FROM tasks t WHERE t.created_by=u.id) tasks_created FROM users u WHERE u.role='super_admin' ORDER BY u.created_at")->fetchAll();
$canDelete=count($rows)>1;
require __DIR__.'/../includes/header.php';?>
<div class="page-heading">
  <div><h1>Administrators</h1><p>Add or remove Super Admins who can manage employees, attendance, leaves and tasks.</p></div>
  <span class="badge-soft"><i class="bi bi-shield-lock-fill"></i> <?=count($rows)?> Super Admin<?=count($rows)===1?'':'s'?></span>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="panel sticky-panel">
      <div class="panel-head"><div><h2 class="panel-title"><i class="bi bi-shield-plus"></i> Add Super Admin</h2><div class="panel-sub">They get full access to everything.</div></div></div>
      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add">
        <label class="form-label">Full name</label>
        <div class="input-icon mb-3"><i class="bi bi-person"></i><input name="name" class="form-control" placeholder="e.g. Anjali Mehta" value="<?=e(old('name'))?>" required></div>
        <label class="form-label">Email</label>
        <div class="mb-3"><div class="input-icon"><i class="bi bi-envelope"></i><input name="email" type="email" class="form-control" placeholder="admin@company.com" value="<?=e(old('email'))?>" data-email-check required></div></div>
        <label class="form-label">Password <span class="muted fw-normal">(10+ chars)</span></label>
        <div class="input-icon pw-field mb-3"><i class="bi bi-key"></i><input name="password" type="password" minlength="10" class="form-control" autocomplete="new-password" required><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
        <label class="form-label">Confirm password</label>
        <div class="input-icon pw-field mb-4"><i class="bi bi-key-fill"></i><input name="password_confirm" type="password" minlength="10" class="form-control" autocomplete="new-password" required><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
        <button class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> Add Super Admin</button>
      </form>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-shield-lock"></i> Super Admins</h2></div>
      <?= list_tools('Search admins…',[['all','All'],['active','Active'],['inactive','Inactive']]) ?>
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Added</th><th class="text-end">Action</th></tr></thead>
          <tbody>
          <?php foreach($rows as $r): $isMe=(int)$r['id']===$meId; ?>
            <tr data-status="<?=e($r['status'])?>">
              <td><div class="cell-user"><?=avatar($r['name'],'',$r['avatar_path'])?><div><strong><?=e($r['name'])?></strong><?php if($isMe):?><small class="text-primary fw-bold">You</small><?php endif;?></div></div></td>
              <td class="muted"><?=e($r['email'])?></td>
              <td><?=status_badge($r['status'])?></td>
              <td class="muted"><?=e(fmt_date($r['created_at']))?></td>
              <td class="text-end">
                <div class="d-inline-flex gap-1">
                  <button type="button" class="btn btn-sm btn-outline-primary btn-icon" title="Edit" data-bs-toggle="modal" data-bs-target="#editAdminModal"
                    data-id="<?=$r['id']?>" data-name="<?=e($r['name'])?>" data-email="<?=e($r['email'])?>" data-status="<?=e($r['status'])?>" data-me="<?=$isMe?1:0?>"><i class="bi bi-pencil"></i></button>
                <?php if(!$isMe && $canDelete):?>
                  <button type="button" class="btn btn-sm btn-outline-danger btn-icon" title="Delete" data-bs-toggle="modal" data-bs-target="#deleteAdminModal"
                    data-id="<?=$r['id']?>" data-name="<?=e($r['name'])?>" data-tasks="<?=(int)$r['tasks_created']?>"><i class="bi bi-trash"></i></button>
                <?php endif;?>
                </div>
              </td>
            </tr>
          <?php endforeach;?>
          </tbody>
        </table>
      </div>
      <div class="small muted mt-3"><i class="bi bi-info-circle"></i> You can't delete your own account, and at least one Super Admin must always remain.</div>
    </div>
  </div>
</div>

<!-- Delete confirmation -->
<div class="modal fade logout-modal" id="deleteAdminModal" tabindex="-1" aria-labelledby="deleteAdminTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body" style="padding:28px">
        <div class="d-flex align-items-start gap-3 mb-3">
          <span class="stat-icon" style="background:linear-gradient(135deg,#ef4444,#e11d48)"><i class="bi bi-shield-x"></i></span>
          <div class="text-start"><h2 id="deleteAdminTitle" class="mb-1">Delete Super Admin?</h2><p class="muted mb-0"><strong data-fill="name"></strong> will lose access immediately. This can't be undone.</p></div>
        </div>
        <div class="lo-note warn" data-fill-show="tasks"><i class="bi bi-arrow-left-right"></i><div><strong><span data-fill="tasks"></span> task(s) created by this admin</strong>will be transferred to you.</div></div>
        <form method="post" class="d-flex gap-2">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" data-fill-value="id">
          <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-danger-grad flex-fill"><i class="bi bi-trash"></i> Delete</button>
        </form>
      </div>
    </div>
  </div>
</div>
<!-- Edit -->
<div class="modal fade logout-modal" id="editAdminModal" tabindex="-1" aria-labelledby="editAdminTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body text-start" style="padding:28px">
        <div class="d-flex align-items-center gap-3 mb-4">
          <span class="stat-icon ic-indigo"><i class="bi bi-pencil-square"></i></span>
          <div><h2 id="editAdminTitle" class="mb-0">Edit Super Admin</h2><div class="muted small">Leave the password blank to keep it unchanged.</div></div>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form method="post" autocomplete="off">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id">
          <label class="form-label">Full name</label>
          <div class="input-icon mb-3"><i class="bi bi-person"></i><input name="name" class="form-control" required></div>
          <label class="form-label">Email</label>
          <div class="mb-3"><div class="input-icon"><i class="bi bi-envelope"></i><input name="email" type="email" class="form-control" data-email-check required></div></div>
          <label class="form-label">Status</label>
          <select name="status" class="form-select mb-1"><option value="active">Active — can sign in</option><option value="inactive">Inactive — sign-in blocked</option></select>
          <div class="small muted mb-3" data-self-note>You can't deactivate your own account.</div>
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
<script>
document.getElementById('editAdminModal').addEventListener('show.bs.modal', e => {
  const d = e.relatedTarget.dataset, f = e.target.querySelector('form').elements, me = d.me === '1';
  e.target.querySelector('form').reset();
  f['id'].value = d.id; f['name'].value = d.name; f['email'].value = d.email; f['status'].value = d.status;
  f['status'].disabled = me;   // server also forces "active" for your own account
  e.target.querySelector('[data-self-note]').style.display = me ? '' : 'none';
});
document.getElementById('deleteAdminModal').addEventListener('show.bs.modal', e => {
  const b = e.relatedTarget, m = e.target;
  m.querySelector('[data-fill="name"]').textContent = b.dataset.name;
  m.querySelector('[data-fill="tasks"]').textContent = b.dataset.tasks;
  m.querySelector('[data-fill-show="tasks"]').style.display = Number(b.dataset.tasks) > 0 ? '' : 'none';
  m.querySelector('[data-fill-value="id"]').value = b.dataset.id;
});
</script>
<?php require __DIR__.'/../includes/footer.php';?>
