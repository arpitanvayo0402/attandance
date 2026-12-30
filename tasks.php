<?php
require_once __DIR__.'/includes/bootstrap.php';require_login();$me=user();$admin=$me['role']==='super_admin';$pageTitle=$admin?'Task Management':'My Tasks';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'create';$taskId=(int)($_POST['task_id']??0);
 if($action==='delete'){if($admin){$pdo->prepare("DELETE FROM tasks WHERE id=?")->execute([$taskId]);}else{$pdo->prepare("DELETE FROM tasks WHERE id=? AND (created_by=? OR assigned_to=?)")->execute([$taskId,$me['id'],$me['id']]);}flash('Task deleted.');redirect('/anvayo/tasks.php');}
 if($action==='status'){$status=$_POST['status']??'pending';$allowed=['pending','in_progress','completed'];if(in_array($status,$allowed,true)){if($admin)$q=$pdo->prepare("UPDATE tasks SET status=? WHERE id=?");else $q=$pdo->prepare("UPDATE tasks SET status=? WHERE id=? AND assigned_to=?");$args=$admin?[$status,$taskId]:[$status,$taskId,$me['id']];$q->execute($args);}flash('Task status updated.');redirect('/anvayo/tasks.php');}
 $title=trim($_POST['title']??'');$description=trim($_POST['description']??'');$due=$_POST['due_date']?:null;$priority=$_POST['priority']??'medium';$assigned=$admin?(int)($_POST['assigned_to']??0):$me['id'];
 if($title && $assigned){if($action==='edit'){if($admin){$q=$pdo->prepare("UPDATE tasks SET title=?,description=?,assigned_to=?,due_date=?,priority=? WHERE id=?");$q->execute([$title,$description,$assigned,$due,$priority,$taskId]);}else{$q=$pdo->prepare("UPDATE tasks SET title=?,description=?,due_date=?,priority=? WHERE id=? AND (created_by=? OR assigned_to=?)");$q->execute([$title,$description,$due,$priority,$taskId,$me['id'],$me['id']]);}}else{$q=$pdo->prepare("INSERT INTO tasks(title,description,created_by,assigned_to,due_date,priority,status) VALUES(?,?,?,?,?,?,'pending')");$q->execute([$title,$description,$me['id'],$assigned,$due,$priority]);}flash('Task saved.');}else flash('Enter a task title and valid assignee.','danger');redirect('/anvayo/tasks.php');}
$employees=$admin?$pdo->query("SELECT id,name FROM users WHERE role='employee' AND status='active' ORDER BY name")->fetchAll():[];
$editTask=null; if(isset($_GET['edit'])){$editId=(int)$_GET['edit']; if($admin){$eq=$pdo->prepare("SELECT * FROM tasks WHERE id=?");$eq->execute([$editId]);}else{$eq=$pdo->prepare("SELECT * FROM tasks WHERE id=? AND (created_by=? OR assigned_to=?)");$eq->execute([$editId,$me['id'],$me['id']]);}$editTask=$eq->fetch() ?: null;}
if($admin){$rows=$pdo->query("SELECT t.*,u.name assignee,u.avatar_path assignee_photo,c.name creator,c.avatar_path creator_photo FROM tasks t JOIN users u ON u.id=t.assigned_to JOIN users c ON c.id=t.created_by ORDER BY t.created_at DESC")->fetchAll();}
else{$q=$pdo->prepare("SELECT t.*,u.name assignee,u.avatar_path assignee_photo,c.name creator,c.avatar_path creator_photo FROM tasks t JOIN users u ON u.id=t.assigned_to JOIN users c ON c.id=t.created_by WHERE t.assigned_to=? OR t.created_by=? ORDER BY t.created_at DESC");$q->execute([$me['id'],$me['id']]);$rows=$q->fetchAll();}
$tc=['pending'=>0,'in_progress'=>0,'completed'=>0];foreach($rows as $r){$tc[$r['status']]=($tc[$r['status']]??0)+1;}
require __DIR__.'/includes/header.php';?>
<div class="page-heading"><div><h1><?=e($pageTitle)?></h1><p><?= $admin?'Create, assign and manage employee tasks.':'Create your own tasks and update tasks assigned to you.'?></p></div></div>

<div class="row g-3 mb-4">
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-amber"><i class="bi bi-hourglass"></i></div><div><div class="label">Pending</div><div class="value"><?=$tc['pending']?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-sky"><i class="bi bi-arrow-repeat"></i></div><div><div class="label">In progress</div><div class="value"><?=$tc['in_progress']?></div></div></div></div>
  <div class="col-sm-4"><div class="stat-card"><div class="stat-icon ic-green"><i class="bi bi-check2-all"></i></div><div><div class="label">Completed</div><div class="value"><?=$tc['completed']?></div></div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-4 col-xxl-3">
    <div class="panel sticky-panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-<?= $editTask?'pencil-square':'plus-square' ?>"></i> <?= $editTask?'Edit task':'Create task' ?></h2></div>
      <?php if($editTask):?><div class="edit-banner" data-edit-banner><i class="bi bi-pencil-square"></i><div><small>You are editing</small><strong><?=e($editTask['title'])?></strong></div><a href="/anvayo/tasks.php" class="btn btn-sm btn-light">Cancel</a></div><?php endif;?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="<?= $editTask?'edit':'create' ?>">
        <?php if($editTask):?><input type="hidden" name="task_id" value="<?=$editTask['id']?>"><?php endif;?>
        <label class="form-label">Task title</label>
        <input name="title" class="form-control mb-3" value="<?=e($editTask['title']??'')?>" placeholder="What needs to be done?" required>
        <label class="form-label">Description</label>
        <textarea name="description" class="form-control mb-3" rows="3" placeholder="Add details (optional)"><?=e($editTask['description']??'')?></textarea>
        <?php if($admin):?>
          <label class="form-label">Assign to</label>
          <select name="assigned_to" class="form-select mb-3" required><option value="">Select employee</option><?php foreach($employees as $emp):?><option value="<?=$emp['id']?>" <?=((int)($editTask['assigned_to']??0)===(int)$emp['id'])?'selected':''?>><?=e($emp['name'])?></option><?php endforeach;?></select>
        <?php endif;?>
        <div class="row g-2 mb-4">
          <div class="col-6"><label class="form-label">Due date</label><input type="date" name="due_date" value="<?=e($editTask['due_date']??'')?>" class="form-control"></div>
          <div class="col-6"><label class="form-label">Priority</label><select name="priority" class="form-select"><option value="low" <?=($editTask['priority']??'medium')==='low'?'selected':''?>>Low</option><option value="medium" <?=($editTask['priority']??'medium')==='medium'?'selected':''?>>Medium</option><option value="high" <?=($editTask['priority']??'medium')==='high'?'selected':''?>>High</option></select></div>
        </div>
        <button class="btn btn-primary w-100"><i class="bi bi-<?= $editTask?'check-lg':'plus-lg' ?>"></i> <?= $editTask?'Save changes':'Add task' ?></button>
        <?php if($editTask):?><a class="btn btn-light w-100 mt-2" href="/anvayo/tasks.php">Cancel</a><?php endif;?>
      </form>
    </div>
  </div>
  <div class="col-lg-8 col-xxl-9">
    <div class="panel">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-list-check"></i> Tasks</h2><span class="muted small"><?=count($rows)?> total</span></div>
      <?= list_tools('Search tasks, people…',[['all','All'],['pending','Pending'],['in_progress','In progress'],['completed','Completed'],['overdue','Overdue']]) ?>
      <div class="table-responsive">
        <table class="table tasks-table">
          <thead><tr><th>Task</th><th>Due</th><th>Priority</th><th>Status</th><th class="text-end">Action</th></tr></thead>
          <tbody>
          <?php foreach($rows as $r): $overdue=$r['due_date'] && $r['status']!=='completed' && $r['due_date']<date('Y-m-d'); $mine=(int)$r['created_by']===(int)$me['id']; ?>
            <tr data-status="<?=e($r['status'])?>" data-flags="<?= $overdue?'overdue':'' ?>">
              <td>
                <strong><?=e($r['title'])?></strong>
                <?php if($r['description']):?><div class="small muted text-clamp"><?=e($r['description'])?></div><?php endif;?>
                <div class="task-meta">
                <?php if($admin):?><div class="task-creator assignee" title="Assigned to <?=e($r['assignee'])?>"><?=avatar($r['assignee'],'xs',$r['assignee_photo'])?><span>Assigned to <b><?=e($r['assignee'])?></b></span></div><?php endif;?>
                <div class="task-creator" title="Created by <?=e($r['creator'])?> on <?=e(fmt_date($r['created_at']))?>"><?=avatar($r['creator'],'xs',$r['creator_photo'])?><span>Created by <b><?=e($r['creator'])?></b><?php if($mine):?> <em>(You)</em><?php endif;?> · <?=e(date('d M',strtotime($r['created_at'])))?></span></div>
                </div>
              </td>
              <td class="text-nowrap <?= $overdue?'text-danger fw-semibold':'' ?>"><?php if($r['due_date']):?><i class="bi bi-<?= $overdue?'exclamation-circle':'calendar3' ?> me-1"></i><?=e(fmt_date($r['due_date']))?><?php else:?><span class="muted">—</span><?php endif;?></td>
              <td><?=status_badge($r['priority'])?></td>
              <td>
                <form method="post">
                  <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="task_id" value="<?=$r['id']?>">
                  <select name="status" class="form-select form-select-sm status-select" onchange="this.form.submit()"><?php foreach(['pending','in_progress','completed'] as $s):?><option value="<?=$s?>" <?=$r['status']===$s?'selected':''?>><?=ucwords(str_replace('_',' ',$s))?></option><?php endforeach;?></select>
                </form>
              </td>
              <td class="text-end">
              <?php if($admin || $mine || (int)$r['assigned_to']===(int)$me['id']):?>
                <div class="d-inline-flex gap-1">
                  <a class="btn btn-sm btn-outline-primary btn-icon" href="/anvayo/tasks.php?edit=<?=$r['id']?>" title="Edit"><i class="bi bi-pencil"></i></a>
                  <form method="post" data-confirm="&ldquo;<?=e($r['title'])?>&rdquo; will be permanently deleted for everyone." data-confirm-title="Delete this task?" data-confirm-ok="Delete task" data-confirm-tone="danger">
                    <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="task_id" value="<?=$r['id']?>">
                    <button class="btn btn-sm btn-outline-danger btn-icon" title="Delete"><i class="bi bi-trash"></i></button>
                  </form>
                </div>
              <?php else:?><span class="muted">—</span><?php endif;?>
              </td>
            </tr>
          <?php endforeach;?>
          <?php if(!$rows):?>
            <tr><td colspan="5" class="empty-state"><i class="bi bi-clipboard-check"></i><strong>No tasks yet</strong>Create one using the form to get started.</td></tr>
          <?php endif;?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__.'/includes/footer.php';?>
