<?php
require_once __DIR__.'/../includes/bootstrap.php';
if(user()) redirect('/anvayo/');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $email=trim($_POST['email']??''); $password=$_POST['password']??'';
 $stmt=$pdo->prepare("SELECT id,name,email,password_hash,role,status FROM users WHERE email=? LIMIT 1");$stmt->execute([$email]);$u=$stmt->fetch();
 if($u && $u['status']==='active' && password_verify($password,$u['password_hash'])){
  session_regenerate_id(true);unset($u['password_hash']);$_SESSION['user']=$u;$_SESSION['login_at']=time();$_SESSION['show_welcome']=true;redirect('/anvayo/auth/welcome.php');
 } else $error='Invalid login details or inactive account.';
}
?><!doctype html>
<html lang="en" data-theme="<?= current_theme() ?>" data-bs-theme="<?= current_theme() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in | ANVAYO</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('css/app.css') ?>" rel="stylesheet">
<?= theme_head() ?>
</head>
<body class="login-page">
  <?= theme_toggle('login-theme-toggle') ?>
  <section class="login-art">
    <div class="brand"><span class="brand-mark">A</span><span>ANVAYO<small style="color:rgba(255,255,255,.75)">Workforce Suite</small></span></div>
    <div>
      <span class="login-eyebrow">Workforce suite</span>
      <h2>Your team's attendance, leave and tasks — <span class="hl">in one calm place.</span></h2>
      <p>Check in with a click, plan time off and keep work moving without the spreadsheets.</p>
      <div class="feature-list">
        <div><i class="bi bi-fingerprint"></i> One-click daily check-in &amp; check-out</div>
        <div><i class="bi bi-airplane"></i> Leave requests with quick approvals</div>
        <div><i class="bi bi-kanban"></i> Task assignment and progress tracking</div>
      </div>
    </div>
    <small style="opacity:.7">&copy; <?= date('Y') ?> ANVAYO</small>
  </section>

  <section class="login-form-wrap">
    <div class="login-card">
      <div class="brand d-lg-none"><span class="brand-mark">A</span><span>ANVAYO</span></div>
      <span class="login-eyebrow">Secure sign in</span>
      <h1>Welcome <span class="hl">back</span></h1>
      <p class="muted mb-4">Sign in to continue to your workspace.</p>
      <?php if($error):?><div class="alert alert-danger"><i class="bi bi-x-octagon-fill"></i><?=e($error)?></div><?php endif;?>
      <form method="post" data-login-form>
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <label class="form-label" for="email">Email address</label>
        <div class="input-icon mb-3"><i class="bi bi-envelope"></i><input id="email" class="form-control" type="email" name="email" placeholder="you@company.com" value="<?=e($_POST['email']??'')?>" required autofocus></div>
        <label class="form-label" for="password">Password</label>
        <div class="input-icon pw-field mb-4"><i class="bi bi-lock"></i><input id="password" class="form-control" type="password" name="password" placeholder="••••••••••" autocomplete="current-password" required><button type="button" class="pw-toggle" aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
        <button class="btn btn-primary btn-lg w-100" data-login-btn>Sign in <i class="bi bi-arrow-right"></i></button>
      </form>
    </div>
  </section>
<script>
// Show / hide the password
document.querySelectorAll('.pw-toggle').forEach(btn => btn.addEventListener('click', () => {
  const input = btn.parentElement.querySelector('input'), show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = `<i class="bi bi-eye${show ? '-slash' : ''}"></i>`;
  btn.title = show ? 'Hide password' : 'Show password';
  btn.setAttribute('aria-label', btn.title);
  input.focus();
}));
// Spinner on the Sign in button while the server checks the details
document.querySelector('[data-login-form]').addEventListener('submit', e => {
  const btn = e.target.querySelector('[data-login-btn]');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Signing in…';
});
</script>
</body>
</html>
