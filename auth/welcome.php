<?php
// Short "login successful" animation shown once, right after signing in, then on to the dashboard.
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
$me=user();
$target=$me['role']==='super_admin'?'/anvayo/admin/dashboard.php':'/anvayo/employee/dashboard.php';
if(empty($_SESSION['show_welcome'])) redirect($target); // opened directly / refreshed → skip the animation
unset($_SESSION['show_welcome']);
$first=strtok($me['name'],' ');
?><!doctype html>
<html lang="en" data-theme="<?= current_theme() ?>" data-bs-theme="<?= current_theme() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="refresh" content="4;url=<?=e($target)?>"><!-- fallback if JavaScript is off -->
<title>Welcome | ANVAYO</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('css/app.css') ?>" rel="stylesheet">
<?= theme_head() ?>
</head>
<body class="welcome-page">
  <span class="wl-orb o1"></span><span class="wl-orb o2"></span><span class="wl-orb o3"></span>
  <?php for($i=0;$i<18;$i++):?><span class="wl-spark" style="--x:<?=($i*53)%100?>%;--y:<?=($i*37)%100?>%;--d:<?=($i%6)*0.25?>s"></span><?php endfor;?>

  <main class="wl-card" role="status" aria-live="polite">
    <div class="wl-photo">
      <span class="wl-photo-ring"></span>
      <span class="wl-photo-frame"><?=avatar($me['name'],'wl',$me['avatar_path']??null)?></span>
      <span class="wl-badge" aria-hidden="true">
        <svg viewBox="0 0 52 52">
          <circle class="wl-ring" cx="26" cy="26" r="24"/>
          <path class="wl-tick" d="M15 27.5l7.2 7.2L37.5 19"/>
        </svg>
      </span>
    </div>
    <div class="wl-eyebrow">Login successful</div>
    <h1>Welcome back, <span><?=e($first)?></span>!</h1>
    <div class="wl-user"><i class="bi bi-<?= $me['role']==='super_admin'?'shield-lock-fill':'person-badge-fill' ?>"></i><span><?=e($me['name'])?></span><em><?=e($me['role']==='super_admin'?'Super Admin':'Employee')?></em></div>
    <div class="wl-progress"><div></div></div>
    <p class="wl-note"><span class="spinner-grow spinner-grow-sm"></span> Taking you to your dashboard…</p>
    <a class="wl-skip" href="<?=e($target)?>">Go now <i class="bi bi-arrow-right"></i></a>
  </main>

<script>
// Redirect when the animation finishes (shorter if the user prefers reduced motion)
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
setTimeout(() => {
  document.body.classList.add('wl-leaving');
  setTimeout(() => { window.location.replace(<?=json_encode($target)?>); }, 350);
}, reduce ? 600 : 2200);
</script>
</body>
</html>
