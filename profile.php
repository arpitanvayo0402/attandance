<?php
require_once __DIR__.'/includes/bootstrap.php';require_login();$pageTitle='My Profile';$meId=(int)user()['id'];

const PW_MIN_LENGTH     = 10;   // same rule used when admins create accounts
const PW_MAX_FAILS      = 5;    // wrong current-password attempts allowed...
const PW_LOCK_SECONDS   = 300;  // ...before a 5-minute pause
const PW_VERIFY_SECONDS = 300;  // after step 1 succeeds, step 2 must be completed within 5 minutes

/*
 * Two-step change password:
 *   action=verify_current   → checks the current password; on success the SERVER remembers it for 5 minutes
 *   action=change_password  → only works if that server-side verification exists and is still valid
 *   action=reset_verify     → forgets the verification (sent when the pop-up is opened again)
 * Requests sent by the pop-up's JavaScript get JSON back; plain form posts (no JS) redirect back to this page.
 */
/* ---------- Edit profile: name, email, phone, job title (each user edits only their own) ---------- */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='update_profile'){
 verify_csrf();
 $name=trim((string)($_POST['name']??''));$email=trim((string)($_POST['email']??''));
 $phone=trim((string)($_POST['phone']??''));$job=trim((string)($_POST['job_title']??''));$pw=(string)($_POST['current_password']??'');
 $q=$pdo->prepare("SELECT email,password_hash FROM users WHERE id=?");$q->execute([$meId]);$cur=$q->fetch();
 $emailChanged=strcasecmp($email,(string)$cur['email'])!==0;
 $err=null;
 if(mb_strlen($name)<2||mb_strlen($name)>120)                $err='Please enter your full name (2–120 characters).';
 elseif(!filter_var($email,FILTER_VALIDATE_EMAIL))           $err='Please enter a valid email address.';
 elseif($emailChanged && email_owner($email,$meId))           $err=email_in_use_message();
 elseif($phone!=='' && (!preg_match('/^[0-9+\-\s().]{7,25}$/',$phone) || preg_match_all('/\d/',$phone)<7)) $err='Please enter a valid phone number (at least 7 digits).';
 elseif(mb_strlen($job)>80)                                   $err='Job title can be at most 80 characters.';
 elseif($emailChanged){
  // Your email is your sign-in, so changing it needs your current password (same lockout as Change Password).
  $fails=$_SESSION['pw_fails']??['count'=>0,'until'=>0];
  if($fails['until']>time())                                  $err='Too many incorrect attempts. Please wait '.ceil(($fails['until']-time())/60).' minute(s) and try again.';
  elseif($pw==='')                                            $err='Enter your current password to change your email address.';
  elseif(!password_verify($pw,$cur['password_hash'])){
   $fails['count']++;
   if($fails['count']>=PW_MAX_FAILS){$fails=['count'=>0,'until'=>time()+PW_LOCK_SECONDS];$err='Current password is incorrect. Too many attempts — please wait 5 minutes.';}
   else $err='Current password is incorrect. '.(PW_MAX_FAILS-$fails['count']).' attempt(s) left.';
   $_SESSION['pw_fails']=$fails;
  } else unset($_SESSION['pw_fails']);
 }
 if(!$err){
  try{
   $pdo->prepare("UPDATE users SET name=?,email=?,phone=?,job_title=? WHERE id=?")->execute([$name,$email,$phone!==''?$phone:null,$job!==''?$job:null,$meId]);
   flash('Your profile has been updated.'.($emailChanged?' Use '.$email.' the next time you sign in.':''));
  }catch(PDOException $e){ $err=is_duplicate_error($e)?email_in_use_message():'Your profile could not be saved. Please try again.'; }
 }
 if($err){ $_SESSION['profile_error']=$err; keep_old(['name','email','phone','job_title']); }
 redirect('/anvayo/profile.php');
}

/* ---------- Profile photo: upload / remove (each user can only change their own) ---------- */
if($_SERVER['REQUEST_METHOD']==='POST' && in_array($_POST['action']??'',['upload_photo','remove_photo'],true)){
 verify_csrf();
 $q=$pdo->prepare("SELECT avatar_path FROM users WHERE id=?");$q->execute([$meId]);$oldPhoto=$q->fetchColumn()?:null;
 if($_POST['action']==='remove_photo'){
  $pdo->prepare("UPDATE users SET avatar_path=NULL WHERE id=?")->execute([$meId]);
  delete_profile_photo($oldPhoto);
  flash('Your profile photo was removed.');
 } else {
  try{
   $newPhoto=save_profile_photo($_FILES['photo']??[],$meId);
   $pdo->prepare("UPDATE users SET avatar_path=? WHERE id=?")->execute([$newPhoto,$meId]);
   delete_profile_photo($oldPhoto);
   flash('Your profile photo has been updated.');
  }catch(RuntimeException $e){ $_SESSION['photo_error']=$e->getMessage(); }
 }
 redirect('/anvayo/profile.php');
}

if($_SERVER['REQUEST_METHOD']==='POST' && in_array($_POST['action']??'',['verify_current','change_password','reset_verify'],true)){
 verify_csrf();
 $action=$_POST['action'];
 $isAjax=($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='fetch';
 $respond=function(bool $ok,string $message,array $extra=[]) use($isAjax,$action){
  if($isAjax){header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode(['ok'=>$ok,'message'=>$message]+$extra);exit;}
  if($ok && $action==='change_password'){flash($message);unset($_SESSION['pw_step']);}
  else{ $_SESSION['pw_step']=($extra['step']??1); if(!$ok) $_SESSION['pw_error']=$message; }
  redirect('/anvayo/profile.php');
 };
 $currentHash=function() use($pdo,$meId){$q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND status='active' LIMIT 1");$q->execute([$meId]);return $q->fetchColumn();};

 if($action==='reset_verify'){unset($_SESSION['pw_verified']);$respond(true,'',['step'=>1]);}

 if($action==='verify_current'){
  unset($_SESSION['pw_verified']);
  $fails=$_SESSION['pw_fails']??['count'=>0,'until'=>0];
  if($fails['until']>time()) $respond(false,'Too many incorrect attempts. Please wait '.ceil(($fails['until']-time())/60).' minute(s) and try again.',['step'=>1,'locked'=>true]);
  $current=(string)($_POST['current_password']??'');
  if($current==='') $respond(false,'Please enter your current password.',['step'=>1]);
  // Verify against the hash stored in the database — never against anything in the session or the browser.
  $hash=$currentHash();
  if($hash===false || !password_verify($current,$hash)){
   $fails['count']++;
   if($fails['count']>=PW_MAX_FAILS){$_SESSION['pw_fails']=['count'=>0,'until'=>time()+PW_LOCK_SECONDS];$respond(false,'Current password is incorrect. Too many attempts — please wait 5 minutes.',['step'=>1,'locked'=>true]);}
   $_SESSION['pw_fails']=$fails;
   $respond(false,'Current password is incorrect. '.(PW_MAX_FAILS-$fails['count']).' attempt(s) left.',['step'=>1]);
  }
  unset($_SESSION['pw_fails']);
  // Remember the verification on the server, tied to this exact password hash.
  $_SESSION['pw_verified']=['until'=>time()+PW_VERIFY_SECONDS,'hash'=>$hash];
  $respond(true,'Current password verified.',['step'=>2]);
 }

 // action === change_password
 $v=$_SESSION['pw_verified']??null;
 $hash=$currentHash();
 if(!$v || $v['until']<time() || $hash===false || !hash_equals($v['hash'],(string)$hash)){
  unset($_SESSION['pw_verified']);
  $respond(false,'Please verify your current password first.',['step'=>1,'reverify'=>true]);
 }
 $new=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');
 if($new===''||$confirm==='')            $respond(false,'Please fill in both new password fields.',['step'=>2]);
 if(strlen($new)<PW_MIN_LENGTH)          $respond(false,'New password must be at least '.PW_MIN_LENGTH.' characters.',['step'=>2]);
 if(strlen($new)>72)                     $respond(false,'New password must be 72 characters or fewer.',['step'=>2]); // bcrypt limit
 if(!hash_equals($new,$confirm))         $respond(false,'New password and Confirm New Password do not match.',['step'=>2]);
 if(password_verify($new,$hash))         $respond(false,'New password must be different from your current password.',['step'=>2]);
 // Hash and save. WHERE on the old hash makes the update fail safely if the password changed meanwhile.
 $up=$pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND password_hash=?");
 $up->execute([password_hash($new,PASSWORD_DEFAULT),$meId,$hash]);
 if($up->rowCount()!==1){unset($_SESSION['pw_verified']);$respond(false,'Your password could not be changed. Please verify again.',['step'=>1,'reverify'=>true]);}
 unset($_SESSION['pw_verified'],$_SESSION['pw_fails']);
 session_regenerate_id(true); // new session id after a credential change
 $respond(true,'Your password has been changed successfully.',['step'=>3]);
}

$q=$pdo->prepare("SELECT name,email,phone,job_title,avatar_path,role,status,created_at,updated_at FROM users WHERE id=?");$q->execute([$meId]);$acc=$q->fetch();
$profileError=$_SESSION['profile_error']??null;unset($_SESSION['profile_error']);
$photoError=$_SESSION['photo_error']??null;unset($_SESSION['photo_error']);
$hasPhoto=(bool)$acc['avatar_path'];
// Quick figures for the profile card
if($acc['role']==='super_admin'){
 $pStats=[
  ['people-fill','ic-indigo',(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='employee' AND status='active'")->fetchColumn(),'Employees'],
  ['hourglass-split','ic-amber',(int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn(),'Pending leaves'],
  ['kanban-fill','ic-pink',(int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status<>'completed'")->fetchColumn(),'Open tasks'],
 ];
} else {
 $reg=att_month_register($pdo,(int)date('Y'),(int)date('n'),$meId);$ms=$reg['employees'][0]['summary']??['percent'=>0,'attendance_days'=>0];
 $t=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assigned_to=? AND status<>'completed'");$t->execute([$meId]);
 $l=$pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id=? AND status='pending'");$l->execute([$meId]);
 $pStats=[
  ['calendar-check-fill','ic-green',$ms['percent'].'%','Attendance'],
  ['kanban-fill','ic-indigo',(int)$t->fetchColumn(),'Open tasks'],
  ['airplane-fill','ic-pink',(int)$l->fetchColumn(),'Pending leaves'],
 ];
}
$memberDays=max(0,(int)floor((time()-strtotime($acc['created_at']))/86400));
// No-JavaScript fallback: re-open the pop-up on the right step after a form post
$pwError=$_SESSION['pw_error']??null;unset($_SESSION['pw_error']);
$pwStep=(int)($_SESSION['pw_step']??0);unset($_SESSION['pw_step']);
if($pwStep===2 && (($_SESSION['pw_verified']['until']??0)<time())) $pwStep=1;
$isAdminRole=$acc['role']==='super_admin';
require __DIR__.'/includes/header.php';?>
<div class="page-heading"><div><h1>My Profile</h1><p>Your account details and security settings.</p></div></div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="panel profile-card h-100">
      <div class="profile-banner">
        <span class="pb-blob a"></span><span class="pb-blob b"></span><span class="pb-dots"></span>
        <span class="pb-tag"><i class="bi bi-<?= $isAdminRole?'shield-lock-fill':'person-badge-fill' ?>"></i> <?=e($isAdminRole?'Super Admin':'Employee')?></span>
      </div>
      <div class="profile-body">
        <div class="profile-photo">
          <button type="button" class="pp-frame" data-bs-toggle="modal" data-bs-target="#photoModal" title="<?= $hasPhoto?'Change photo':'Add a photo' ?>">
            <?=avatar($acc['name'],'xl',$acc['avatar_path'])?>
            <span class="pp-hover"><i class="bi bi-camera-fill"></i><?= $hasPhoto?'Change':'Add photo' ?></span>
          </button>
          <button type="button" class="pp-cam" data-bs-toggle="modal" data-bs-target="#photoModal" aria-label="<?= $hasPhoto?'Change photo':'Add a photo' ?>"><i class="bi bi-camera-fill"></i></button>
        </div>
        <h2><?=e($acc['name'])?></h2>
        <?php if($acc['job_title']):?><div class="profile-job"><?=e($acc['job_title'])?></div><?php endif;?>
        <div class="profile-email"><i class="bi bi-envelope"></i> <?=e($acc['email'])?></div>
        <div class="d-flex justify-content-center gap-2 flex-wrap mt-2">
          <?=status_badge($acc['status'])?>
          <span class="pill pill-neutral"><i class="bi bi-calendar-heart" style="font-size:11px"></i> <?=$memberDays?> day<?=$memberDays===1?'':'s'?> with us</span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary mt-3" data-bs-toggle="modal" data-bs-target="#editProfileModal"><i class="bi bi-pencil-square"></i> Edit profile</button>
        <?php if(!$hasPhoto):?>
          <button type="button" class="pp-nudge" data-bs-toggle="modal" data-bs-target="#photoModal"><i class="bi bi-person-bounding-box"></i> Add a profile photo so your team can recognise you</button>
        <?php endif;?>

        <div class="profile-stats">
          <?php foreach($pStats as [$ic,$cls,$val,$lbl]):?>
            <div class="ps-tile"><span class="stat-icon <?=$cls?>"><i class="bi bi-<?=$ic?>"></i></span><strong><?=e((string)$val)?></strong><small><?=e($lbl)?></small></div>
          <?php endforeach;?>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-7 d-flex flex-column gap-4">
    <div class="panel">
      <div class="panel-head">
        <div><h2 class="panel-title"><i class="bi bi-person-vcard"></i> Personal details</h2><div class="panel-sub">This is how you appear to your team.</div></div>
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editProfileModal"><i class="bi bi-pencil-square"></i> Edit profile</button>
      </div>
      <div class="pd-grid">
        <?php foreach([['person','Full name',$acc['name']],['envelope','Email (sign-in)',$acc['email']],['telephone','Phone',$acc['phone']],['briefcase','Job title',$acc['job_title']]] as [$ic,$lbl,$val]):?>
          <div class="pd-item"><span class="pi-ic"><i class="bi bi-<?=$ic?>"></i></span><div><small><?=e($lbl)?></small>
            <?php if($val!==null && $val!==''):?><strong><?=e($val)?></strong><?php else:?><button type="button" class="pd-add" data-bs-toggle="modal" data-bs-target="#editProfileModal"><i class="bi bi-plus-circle"></i> Add <?=e(strtolower($lbl))?></button><?php endif;?>
          </div></div>
        <?php endforeach;?>
      </div>
    </div>
    <div class="panel flex-fill">
      <div class="panel-head"><div><h2 class="panel-title"><i class="bi bi-shield-lock"></i> Security</h2><div class="panel-sub">Keep your account safe with a strong, unique password.</div></div></div>
      <div class="security-row">
        <span class="stat-icon ic-indigo"><i class="bi bi-key-fill"></i></span>
        <div class="flex-fill"><strong>Password</strong><div class="muted small">Use at least <?=PW_MIN_LENGTH?> characters. You'll need your current password to change it.</div></div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#changePwModal"><i class="bi bi-pencil-square"></i> Change Password</button>
      </div>
      <div class="lo-note info mt-4 mb-0"><i class="bi bi-lightbulb-fill"></i><div><strong>Tips for a strong password</strong>Mix upper- and lower-case letters, numbers and a symbol. Don't reuse a password from another site.</div></div>
    </div>
  </div>
</div>

<?php $pv=fn(string $k,$def)=>array_key_exists($k,$GLOBALS['__old']??[])?(string)$GLOBALS['__old'][$k]:(string)$def; ?>
<!-- Edit profile pop-up -->
<div class="modal fade logout-modal" id="editProfileModal" tabindex="-1" aria-labelledby="editProfileTitle" aria-hidden="true" <?= ($profileError||isset($_GET['edit']))?'data-auto-show':'' ?>>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="lo-head pw-head">
        <span class="blob b1"></span><span class="blob b2"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="pw-head-text"><h2 id="editProfileTitle">Edit Profile</h2><p>Keep your details up to date for your team.</p></div>
        <div class="lo-avatar co-icon pw-icon"><span><i class="bi bi-person-vcard-fill"></i></span></div>
      </div>
      <div class="modal-body text-start pw-body">
        <?php if($profileError):?><div class="alert alert-danger mb-3" role="alert"><i class="bi bi-x-octagon-fill"></i><span><?=e($profileError)?></span></div><?php endif;?>
        <form method="post" autocomplete="off" data-profile-form data-original-email="<?=e($acc['email'])?>">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_profile">
          <label class="form-label" for="pfName">Full name <span class="req">*</span></label>
          <div class="input-icon mb-3"><i class="bi bi-person"></i><input id="pfName" name="name" class="form-control" maxlength="120" required value="<?=e($pv('name',$acc['name']))?>"></div>

          <label class="form-label" for="pfEmail">Email <span class="req">*</span> <span class="fw-normal muted">— you sign in with this</span></label>
          <div class="input-icon mb-3"><i class="bi bi-envelope"></i><input id="pfEmail" name="email" type="email" class="form-control" required value="<?=e($pv('email',$acc['email']))?>"></div>

          <div class="pf-confirm mb-3" data-pf-confirm hidden>
            <div class="pf-confirm-note"><i class="bi bi-shield-lock-fill"></i> You're changing your sign-in email. Please confirm with your current password.</div>
            <div class="input-icon pw-field"><i class="bi bi-lock"></i><input name="current_password" type="password" class="form-control" placeholder="Current password" autocomplete="current-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
          </div>

          <div class="row g-2 mb-4">
            <div class="col-sm-6"><label class="form-label" for="pfPhone">Phone <span class="fw-normal muted">(optional)</span></label>
              <div class="input-icon"><i class="bi bi-telephone"></i><input id="pfPhone" name="phone" type="tel" class="form-control" maxlength="25" placeholder="+91 98765 43210" value="<?=e($pv('phone',$acc['phone']))?>"></div></div>
            <div class="col-sm-6"><label class="form-label" for="pfJob">Job title <span class="fw-normal muted">(optional)</span></label>
              <div class="input-icon"><i class="bi bi-briefcase"></i><input id="pfJob" name="job_title" class="form-control" maxlength="80" placeholder="e.g. Sales Executive" value="<?=e($pv('job_title',$acc['job_title']))?>"></div></div>
          </div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary flex-fill"><i class="bi bi-check-lg"></i> Save changes</button>
          </div>
        </form>
      </div>
      <div class="lo-foot"><i class="bi bi-info-circle-fill"></i> Your role and status can only be changed by a Super Admin</div>
    </div>
  </div>
</div>
<script>
(() => {
  const form = document.querySelector('[data-profile-form]'); if (!form) return;
  const email = form.elements['email'], box = form.querySelector('[data-pf-confirm]'), pw = form.elements['current_password'];
  const original = (form.dataset.originalEmail || '').toLowerCase();
  const sync = () => { const changed = email.value.trim().toLowerCase() !== original; box.hidden = !changed; pw.required = changed; if (!changed) pw.value = ''; };
  email.addEventListener('input', sync); sync();
  document.getElementById('editProfileModal').addEventListener('shown.bs.modal', () => form.elements['name'].focus());
})();
</script>

<!-- Profile photo pop-up: choose → crop & adjust → save -->
<link href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css" rel="stylesheet">
<div class="modal fade logout-modal photo-modal" id="photoModal" tabindex="-1" aria-labelledby="photoTitle" aria-hidden="true" <?= $photoError?'data-auto-show':'' ?>>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="lo-head pw-head">
        <span class="blob b1"></span><span class="blob b2"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="pw-head-text"><h2 id="photoTitle" data-ph-title>Profile Photo</h2><p data-ph-sub>A clear photo of your face works best.</p></div>
        <div class="lo-avatar co-icon pw-icon"><span><i class="bi bi-camera-fill" data-ph-icon></i></span></div>
      </div>
      <div class="modal-body text-start pw-body">
        <?php if($photoError):?><div class="alert alert-danger mb-3" role="alert"><i class="bi bi-x-octagon-fill"></i><span><?=e($photoError)?></span></div><?php endif;?>
        <div class="alert alert-danger mb-3" role="alert" data-photo-error hidden><i class="bi bi-x-octagon-fill"></i><span></span></div>

        <form method="post" enctype="multipart/form-data" data-photo-form>
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="upload_photo">
          <input type="hidden" name="MAX_FILE_SIZE" value="<?=AVATAR_MAX_BYTES?>">

          <!-- STEP A: choose -->
          <div data-ph-choose>
            <div class="photo-preview-wrap">
              <div class="photo-preview"><?=avatar($acc['name'],'xxl',$acc['avatar_path'])?></div>
            </div>
            <label class="photo-drop" data-photo-drop>
              <input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-input>
              <span class="pd-ic"><i class="bi bi-cloud-arrow-up-fill"></i></span>
              <strong>Click to choose a photo</strong>
              <small>or drag and drop it here · JPG, PNG, WebP or GIF · max <?=AVATAR_MAX_BYTES/1048576?> MB</small>
            </label>
            <?php if($hasPhoto):?>
              <button type="button" class="ph-adjust-current" data-ph-edit-current><i class="bi bi-sliders"></i> Adjust current photo</button>
            <?php endif;?>
          </div>

          <!-- STEP B: crop & adjust -->
          <div data-ph-editor hidden>
            <div class="ph-stage"><img alt="Photo to crop" data-ph-img></div>
            <div class="ph-tabs" role="tablist">
              <button type="button" class="active" data-ph-tab="crop"><i class="bi bi-crop"></i> Crop</button>
              <button type="button" data-ph-tab="adjust"><i class="bi bi-sliders2"></i> Adjust</button>
            </div>
            <div data-ph-panel="crop">
              <div class="ph-zoom">
                <button type="button" class="ph-tool sm" data-ph-act="zoom-out" title="Zoom out"><i class="bi bi-zoom-out"></i></button>
                <input type="range" class="form-range" min="0" max="100" value="0" data-ph-zoom aria-label="Zoom">
                <button type="button" class="ph-tool sm" data-ph-act="zoom-in" title="Zoom in"><i class="bi bi-zoom-in"></i></button>
              </div>
              <div class="ph-tools">
                <button type="button" class="ph-tool" data-ph-act="rotate-left" title="Rotate left"><i class="bi bi-arrow-counterclockwise"></i><span>Rotate</span></button>
                <button type="button" class="ph-tool" data-ph-act="rotate-right" title="Rotate right"><i class="bi bi-arrow-clockwise"></i><span>Rotate</span></button>
                <button type="button" class="ph-tool" data-ph-act="flip" title="Flip horizontally"><i class="bi bi-symmetry-vertical"></i><span>Flip</span></button>
                <button type="button" class="ph-tool" data-ph-act="reset" title="Reset"><i class="bi bi-arrow-repeat"></i><span>Reset</span></button>
              </div>
              <div class="pw-hint justify-content-center"><i class="bi bi-arrows-move"></i> Drag to reposition · scroll or use the slider to zoom</div>
            </div>
            <div data-ph-panel="adjust" hidden>
              <?php foreach([['brightness','brightness-high','Brightness'],['contrast','circle-half','Contrast'],['saturate','palette','Saturation']] as [$k,$ic,$lbl]):?>
                <div class="ph-adjust-row">
                  <label for="ph-<?=$k?>"><i class="bi bi-<?=$ic?>"></i> <?=$lbl?></label>
                  <input type="range" class="form-range" id="ph-<?=$k?>" min="50" max="150" value="100" data-ph-filter="<?=$k?>">
                  <span class="ph-val" data-ph-val="<?=$k?>">0</span>
                </div>
              <?php endforeach;?>
              <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 fw-semibold" data-ph-act="reset-adjust"><i class="bi bi-arrow-counterclockwise"></i> Reset adjustments</button>
            </div>
          </div>

          <div class="d-flex gap-2 mt-4">
            <button type="button" class="btn btn-light flex-fill" data-ph-cancel>Cancel</button>
            <button class="btn btn-primary flex-fill" data-photo-save disabled><i class="bi bi-check-lg"></i> Save Photo</button>
          </div>
        </form>
        <?php if($hasPhoto):?>
          <form method="post" class="text-center mt-3" data-ph-remove data-confirm="Your initials will be shown instead. You can add a new photo any time." data-confirm-title="Remove your profile photo?" data-confirm-ok="Remove photo" data-confirm-tone="danger" data-confirm-icon="person-x-fill">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="remove_photo">
            <button class="btn btn-link btn-sm text-danger text-decoration-none fw-semibold"><i class="bi bi-trash3"></i> Remove current photo</button>
          </form>
        <?php endif;?>
      </div>
      <div class="lo-foot"><i class="bi bi-eye-fill"></i> Your photo is visible to your team inside ANVAYO</div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
<script>
(() => {
  const modal = document.getElementById('photoModal'); if (!modal) return;
  const $ = s => modal.querySelector(s);
  const form = $('[data-photo-form]'), input = $('[data-photo-input]'), drop = $('[data-photo-drop]');
  const chooseBox = $('[data-ph-choose]'), editor = $('[data-ph-editor]'), img = $('[data-ph-img]');
  const save = $('[data-photo-save]'), errBox = $('[data-photo-error]'), zoom = $('[data-ph-zoom]'), removeForm = $('[data-ph-remove]');
  const MAX = <?=AVATAR_MAX_BYTES?>, OK = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
  const CURRENT = <?= json_encode($hasPhoto ? '/anvayo/'.$acc['avatar_path'].'?v='.@filemtime(__DIR__.'/'.$acc['avatar_path']) : null) ?>;
  const OUT = 800;                       // exported size (the server re-encodes it to 400×400)
  const SAVE_LABEL = '<i class="bi bi-check-lg"></i> Save Photo';
  let cropper = null, objectUrl = null, baseRatio = 1, flipped = false, sourceName = 'photo';
  const filters = { brightness: 100, contrast: 100, saturate: 100 };

  const showErr = msg => { errBox.hidden = !msg; errBox.querySelector('span').textContent = msg || ''; };
  const head = (t, s, i) => { $('[data-ph-title]').textContent = t; $('[data-ph-sub]').textContent = s; $('[data-ph-icon]').className = 'bi bi-' + i; };
  const filterCss = () => `brightness(${filters.brightness}%) contrast(${filters.contrast}%) saturate(${filters.saturate}%)`;
  const paintFilters = () => modal.querySelectorAll('.cropper-container img').forEach(el => { el.style.filter = filterCss(); });

  const destroy = () => {
    if (cropper) { cropper.destroy(); cropper = null; }
    if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
  };
  const resetAdjust = () => {
    Object.keys(filters).forEach(k => { filters[k] = 100; $(`[data-ph-filter="${k}"]`).value = 100; $(`[data-ph-val="${k}"]`).textContent = '0'; });
    paintFilters();
  };
  const toChoose = () => {
    destroy(); form.reset(); showErr('');
    editor.hidden = true; chooseBox.hidden = false; save.disabled = true; save.innerHTML = SAVE_LABEL;
    if (removeForm) removeForm.hidden = false;
    head('Profile Photo', 'A clear photo of your face works best.', 'camera-fill');
    resetAdjust();
  };
  const switchTab = name => {
    modal.querySelectorAll('[data-ph-tab]').forEach(b => b.classList.toggle('active', b.dataset.phTab === name));
    modal.querySelectorAll('[data-ph-panel]').forEach(p => { p.hidden = p.dataset.phPanel !== name; });
  };

  // Open the crop & adjust editor for an image URL
  const openEditor = (url, name) => {
    if (typeof Cropper === 'undefined') { save.disabled = false; showErr(''); return; } // library missing → plain upload (server centre-crops)
    if (cropper) { cropper.destroy(); cropper = null; }   // only the old cropper — NOT the image URL we're about to show
    sourceName = name || 'photo'; flipped = false;
    chooseBox.hidden = true; editor.hidden = false; save.disabled = true; switchTab('crop');
    if (removeForm) removeForm.hidden = true;
    head('Crop & Adjust', 'Drag, zoom and tune your photo until it looks right.', 'crop');
    img.src = url;
    cropper = new Cropper(img, {
      aspectRatio: 1, viewMode: 1, dragMode: 'move', autoCropArea: 0.9,
      cropBoxMovable: false, cropBoxResizable: false, toggleDragModeOnDblclick: false,
      background: false, guides: false, center: false, highlight: false, responsive: true,
      ready() {
        const d = cropper.getImageData(); baseRatio = d.width / d.naturalWidth;
        zoom.value = 0; save.disabled = false; paintFilters();
      },
      zoom(e) {                                       // keep the slider in step with wheel / pinch zoom, within limits
        const pct = Math.round(Math.log(e.detail.ratio / baseRatio) / Math.log(4) * 100);
        if (pct < 0 || pct > 100) { e.preventDefault(); return; }
        zoom.value = pct;
      },
    });
  };

  const choose = file => {
    if (!file) return;
    if (!OK.includes(file.type)) { toChoose(); showErr('Please choose a JPG, PNG, WebP or GIF image.'); return; }
    if (file.size > 15 * 1024 * 1024) { toChoose(); showErr('That photo is too large to edit. Please use one under 15 MB.'); return; }
    showErr('');
    destroy();                                            // release any previous photo first
    objectUrl = URL.createObjectURL(file);
    openEditor(objectUrl, file.name.replace(/\.[^.]+$/, ''));
  };

  input.addEventListener('change', () => choose(input.files[0]));
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('drag'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('drag'); }));
  drop.addEventListener('drop', e => { const f = e.dataTransfer.files[0]; if (f) choose(f); });
  const editCurrent = $('[data-ph-edit-current]');
  if (editCurrent && CURRENT) editCurrent.addEventListener('click', () => openEditor(CURRENT, 'photo'));

  // Toolbar
  zoom.addEventListener('input', () => { if (cropper) cropper.zoomTo(baseRatio * Math.pow(4, zoom.value / 100)); });
  modal.querySelectorAll('[data-ph-act]').forEach(btn => btn.addEventListener('click', () => {
    const act = btn.dataset.phAct;
    if (act === 'reset-adjust') { resetAdjust(); return; }
    if (!cropper) return;
    if (act === 'zoom-in')      { zoom.value = Math.min(100, +zoom.value + 10); zoom.dispatchEvent(new Event('input')); }
    if (act === 'zoom-out')     { zoom.value = Math.max(0, +zoom.value - 10);   zoom.dispatchEvent(new Event('input')); }
    if (act === 'rotate-left')  cropper.rotate(-90);
    if (act === 'rotate-right') cropper.rotate(90);
    if (act === 'flip')         { flipped = !flipped; cropper.scaleX(flipped ? -1 : 1); }
    if (act === 'reset')        { cropper.reset(); flipped = false; zoom.value = 0; }
  }));
  modal.querySelectorAll('[data-ph-tab]').forEach(b => b.addEventListener('click', () => switchTab(b.dataset.phTab)));
  modal.querySelectorAll('[data-ph-filter]').forEach(r => r.addEventListener('input', () => {
    filters[r.dataset.phFilter] = +r.value;
    const v = r.value - 100; $(`[data-ph-val="${r.dataset.phFilter}"]`).textContent = (v > 0 ? '+' : '') + v;
    paintFilters();
  }));

  // Save: draw the cropped + adjusted square in the browser, put it in the form, then upload normally.
  form.addEventListener('submit', e => {
    if (!cropper) {                                   // no editor available: upload the original file as before
      if (!input.files.length) { e.preventDefault(); showErr('Please choose a photo to upload.'); }
      return;
    }
    e.preventDefault();
    save.disabled = true; save.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…';
    const fail = msg => { save.disabled = false; save.innerHTML = SAVE_LABEL; showErr(msg); };
    const cropped = cropper.getCroppedCanvas({ width: OUT, height: OUT, imageSmoothingQuality: 'high', fillColor: '#fff' });
    if (!cropped) { fail('Could not prepare the photo. Please try another one.'); return; }
    const out = document.createElement('canvas'); out.width = out.height = OUT;
    const ctx = out.getContext('2d'); ctx.filter = filterCss(); ctx.drawImage(cropped, 0, 0);
    out.toBlob(blob => {
      if (!blob) { fail('Could not prepare the photo. Please try another one.'); return; }
      if (blob.size > MAX) { fail('The edited photo is too large. Try zooming out a little.'); return; }
      const dt = new DataTransfer(); dt.items.add(new File([blob], sourceName + '-cropped.jpg', { type: 'image/jpeg' }));
      input.files = dt.files;
      form.submit();                                  // normal POST: the server validates and re-encodes as before
    }, 'image/jpeg', 0.92);
  });

  $('[data-ph-cancel]').addEventListener('click', () => {
    if (!editor.hidden) toChoose();                   // in the editor → back to choosing
    else bootstrap.Modal.getInstance(modal)?.hide();
  });
  modal.addEventListener('hidden.bs.modal', toChoose);
})();
</script>

<!-- Change password pop-up: step 1 verify → step 2 new password → step 3 done -->
<div class="modal fade logout-modal" id="changePwModal" tabindex="-1" aria-labelledby="changePwTitle" aria-hidden="true"
     data-start-step="<?= $pwStep ?: 1 ?>" <?= ($pwStep||isset($_GET['password']))?'data-auto-show':'' ?>>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="lo-head pw-head">
        <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="pw-head-text">
          <h2 id="changePwTitle" data-pw-title>Change Password</h2>
          <p data-pw-subtitle>Enter your current password to confirm it's you.</p>
        </div>
        <div class="lo-avatar co-icon pw-icon"><span><i class="bi bi-shield-lock-fill" data-pw-icon></i></span></div>
      </div>

      <div class="modal-body text-start pw-body">
        <div class="pw-steps" data-pw-steps>
          <span data-step-dot="1"><i class="bi bi-1-circle-fill"></i> Verify</span><i class="bi bi-chevron-right"></i>
          <span data-step-dot="2"><i class="bi bi-2-circle-fill"></i> New password</span><i class="bi bi-chevron-right"></i>
          <span data-step-dot="3"><i class="bi bi-3-circle-fill"></i> Done</span>
        </div>

        <!-- STEP 1: current password only -->
        <form method="post" class="pw-pane" data-pane="1" autocomplete="off" novalidate>
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="verify_current">
          <input type="text" name="username" value="<?=e($acc['email'])?>" autocomplete="username" hidden>
          <div class="alert alert-danger mb-3" role="alert" data-pw-error <?= ($pwError && $pwStep===1)?'':'hidden' ?>><i class="bi bi-x-octagon-fill"></i><span><?= ($pwError && $pwStep===1)?e($pwError):'' ?></span></div>
          <label class="form-label" for="pwCurrent">Current Password</label>
          <div class="input-icon pw-field"><i class="bi bi-lock"></i><input id="pwCurrent" name="current_password" type="password" class="form-control" autocomplete="current-password" placeholder="Enter your current password" required><button type="button" class="pw-toggle" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
          <div class="pw-hint"><i class="bi bi-info-circle"></i> We'll check this before letting you choose a new password.</div>
          <div class="d-flex gap-2 mt-4">
            <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary flex-fill" data-pw-submit>Continue <i class="bi bi-arrow-right"></i></button>
          </div>
        </form>

        <!-- STEP 2: new password (only reachable after the server verified step 1) -->
        <form method="post" class="pw-pane" data-pane="2" autocomplete="off" novalidate hidden>
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="change_password">
          <input type="text" name="username" value="<?=e($acc['email'])?>" autocomplete="username" hidden>
          <div class="pw-verified"><i class="bi bi-patch-check-fill"></i><div><strong>Identity verified</strong>Now choose your new password.</div></div>
          <div class="alert alert-danger mb-3" role="alert" data-pw-error <?= ($pwError && $pwStep===2)?'':'hidden' ?>><i class="bi bi-x-octagon-fill"></i><span><?= ($pwError && $pwStep===2)?e($pwError):'' ?></span></div>
          <label class="form-label" for="pwNew">New Password</label>
          <div class="input-icon pw-field"><i class="bi bi-key"></i><input id="pwNew" name="new_password" type="password" class="form-control" minlength="<?=PW_MIN_LENGTH?>" maxlength="72" autocomplete="new-password" placeholder="At least <?=PW_MIN_LENGTH?> characters" required><button type="button" class="pw-toggle" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
          <div class="pw-strength mt-2"><div class="att-progress"><div data-pw-bar style="width:0%"></div></div><small class="muted" data-pw-label>At least <?=PW_MIN_LENGTH?> characters</small></div>
          <label class="form-label mt-3" for="pwConfirm">Confirm New Password</label>
          <div class="input-icon pw-field"><i class="bi bi-key-fill"></i><input id="pwConfirm" name="confirm_password" type="password" class="form-control" minlength="<?=PW_MIN_LENGTH?>" maxlength="72" autocomplete="new-password" placeholder="Type it again" required><button type="button" class="pw-toggle" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
          <div class="email-feedback" data-pw-match></div>
          <div class="d-flex gap-2 mt-4">
            <button type="button" class="btn btn-light flex-fill" data-pw-back><i class="bi bi-arrow-left"></i> Back</button>
            <button class="btn btn-primary flex-fill" data-pw-submit><i class="bi bi-check-lg"></i> Update Password</button>
          </div>
        </form>

        <!-- STEP 3: success -->
        <div class="pw-pane pw-done" data-pane="3" hidden>
          <div class="pw-done-icon"><i class="bi bi-check-lg"></i></div>
          <h3>Password updated!</h3>
          <p class="muted">Your password has been changed successfully. Use your new password the next time you sign in.</p>
          <button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal"><i class="bi bi-hand-thumbs-up"></i> Done</button>
        </div>
      </div>
      <div class="lo-foot"><i class="bi bi-shield-lock-fill"></i> Your password is stored securely as an encrypted hash</div>
    </div>
  </div>
</div>
<script>
(() => {
  const modal = document.getElementById('changePwModal'); if (!modal) return;
  const min = <?=PW_MIN_LENGTH?>;
  const panes = { 1: modal.querySelector('[data-pane="1"]'), 2: modal.querySelector('[data-pane="2"]'), 3: modal.querySelector('[data-pane="3"]') };
  const head = {
    1: ['Change Password', "Enter your current password to confirm it's you.", 'shield-lock-fill'],
    2: ['Choose a New Password', 'Pick something strong that you haven\'t used before.', 'key-fill'],
    3: ['All Done!', 'Your account is secured with the new password.', 'check-lg'],
  };
  const csrfOf = f => f.elements['csrf'].value;

  const showError = (form, msg) => {
    const box = form.querySelector('[data-pw-error]');
    if (!box) return;
    box.hidden = !msg; box.querySelector('span').textContent = msg || '';
    if (msg) { box.classList.remove('pw-shake'); void box.offsetWidth; box.classList.add('pw-shake'); }
  };
  const goTo = step => {
    Object.entries(panes).forEach(([n, p]) => { p.hidden = Number(n) !== step; });
    modal.querySelectorAll('[data-step-dot]').forEach(d => {
      const n = Number(d.dataset.stepDot);
      d.classList.toggle('active', n === step); d.classList.toggle('done', n < step);
      d.querySelector('i').className = 'bi bi-' + (n < step || step === 3 ? 'check-circle-fill' : n + '-circle-fill');
    });
    const [t, s, i] = head[step];
    modal.querySelector('[data-pw-title]').textContent = t;
    modal.querySelector('[data-pw-subtitle]').textContent = s;
    modal.querySelector('[data-pw-icon]').className = 'bi bi-' + i;
    modal.querySelector('.pw-icon').classList.toggle('success', step === 3);
    const first = panes[step].querySelector('input:not([type=hidden]):not([hidden])');
    if (first) setTimeout(() => first.focus(), 150);
  };

  // show / hide password
  modal.querySelectorAll('.pw-toggle').forEach(btn => btn.addEventListener('click', () => {
    const inp = btn.parentElement.querySelector('input'), show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.innerHTML = `<i class="bi bi-eye${show ? '-slash' : ''}"></i>`;
  }));

  // strength meter + match check on step 2 (guidance only — the server enforces the rules)
  const f2 = panes[2], nw = f2.elements['new_password'], cf = f2.elements['confirm_password'];
  const bar = f2.querySelector('[data-pw-bar]'), label = f2.querySelector('[data-pw-label]'), match = f2.querySelector('[data-pw-match]');
  const strength = () => {
    const v = nw.value; let s = 0;
    if (v.length >= min) s++; if (v.length >= 14) s++;
    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
    const levels = [['Too short', '#ef4444'], ['Weak', '#f97316'], ['Fair', '#f59e0b'], ['Good', '#10b981'], ['Strong', '#059669'], ['Very strong', '#047857']];
    const [txt, col] = v.length < min ? levels[0] : levels[Math.min(s, 5)];
    bar.style.width = v ? Math.max(12, (v.length < min ? 1 : s) / 5 * 100) + '%' : '0%';
    bar.style.background = col;
    label.textContent = v ? txt + (v.length < min ? ` — ${min - v.length} more character(s)` : '') : `At least ${min} characters`;
  };
  const checkMatch = () => {
    const bad = cf.value !== '' && cf.value !== nw.value;
    cf.classList.toggle('is-invalid', bad);
    match.innerHTML = bad ? '<i class="bi bi-exclamation-circle-fill"></i> New password and Confirm New Password do not match.' : '';
    return !bad;
  };
  nw.addEventListener('input', () => { strength(); checkMatch(); });
  cf.addEventListener('input', checkMatch);

  // submit a step to the server without reloading the page
  const send = async (form) => {
    const btn = form.querySelector('[data-pw-submit]'), label0 = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Please wait…';
    try {
      const res = await fetch('/anvayo/profile.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
      return await res.json();
    } catch (e) {
      return { ok: false, message: 'Could not reach the server. Please try again.' };
    } finally { btn.disabled = false; btn.innerHTML = label0; }
  };

  panes[1].addEventListener('submit', async e => {
    e.preventDefault();
    const cur = panes[1].elements['current_password'];
    if (!cur.value) { showError(panes[1], 'Please enter your current password.'); cur.focus(); return; }
    const r = await send(panes[1]);
    if (r.ok) { showError(panes[1], ''); cur.value = ''; f2.reset(); strength(); checkMatch(); showError(f2, ''); goTo(2); }
    else { showError(panes[1], r.message); cur.select(); }
  });

  panes[2].addEventListener('submit', async e => {
    e.preventDefault();
    if (nw.value.length < min) { showError(f2, `New password must be at least ${min} characters.`); nw.focus(); return; }
    if (!checkMatch()) { cf.focus(); return; }
    const r = await send(f2);
    if (r.ok) { f2.reset(); goTo(3); }
    else if (r.reverify) { goTo(1); showError(panes[1], r.message); }
    else showError(f2, r.message);
  });

  modal.querySelector('[data-pw-back]').addEventListener('click', () => {
    // going back forgets the verification — the current password must be entered again
    const fd = new FormData(); fd.append('csrf', csrfOf(panes[1])); fd.append('action', 'reset_verify');
    fetch('/anvayo/profile.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
    showError(panes[1], ''); goTo(1);
  });

  // every time the pop-up opens: start at step 1 and clear any earlier verification
  let firstOpen = true;
  modal.addEventListener('show.bs.modal', () => {
    const start = firstOpen ? Number(modal.dataset.startStep || 1) : 1;
    if (!firstOpen) Object.values(panes).forEach(p => { if (p.tagName === 'FORM') { p.reset(); showError(p, ''); } });
    if (start === 1) {   // starting over → the server forgets any earlier verification too
      const fd = new FormData(); fd.append('csrf', csrfOf(panes[1])); fd.append('action', 'reset_verify');
      fetch('/anvayo/profile.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
    }
    modal.querySelectorAll('.pw-field input').forEach(i => i.type = 'password');
    modal.querySelectorAll('.pw-toggle').forEach(b => b.innerHTML = '<i class="bi bi-eye"></i>');
    strength(); checkMatch(); goTo(start); firstOpen = false;
  });
  goTo(Number(modal.dataset.startStep || 1));
})();
</script>
<?php require __DIR__.'/includes/footer.php';?>
