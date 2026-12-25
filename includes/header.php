<?php require_once __DIR__.'/bootstrap.php'; require_login(); $me=user(); $isAdmin = $me['role']==='super_admin';
// Form values kept from a failed submit (see keep_old()); available via old() for this page only.
$GLOBALS['__old'] = $_SESSION['old'] ?? []; unset($_SESSION['old']); ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Dashboard') ?> | ANVAYO</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="/anvayo/">
      <span class="brand-mark">A</span>
      <span>ANVAYO<small>Workforce Suite</small></span>
    </a>

    <div class="nav-label">Workspace</div>
    <?= nav_link('/anvayo/', 'grid-1x2-fill', 'Dashboard') ?>
    <?php if($isAdmin): ?>
      <?= nav_link('/anvayo/admin/employees.php', 'people-fill', 'Employees') ?>
      <?= nav_link('/anvayo/admin/attendance.php', 'calendar-check-fill', 'Attendance') ?>
      <?= nav_link('/anvayo/admin/leaves.php', 'airplane-fill', 'Leave Requests') ?>
      <?= nav_link('/anvayo/tasks.php', 'kanban-fill', 'All Tasks') ?>
      <?= nav_link('/anvayo/admin/admins.php', 'shield-lock-fill', 'Administrators') ?>
    <?php else: ?>
      <?= nav_link('/anvayo/attendance.php', 'fingerprint', 'My Attendance') ?>
      <?= nav_link('/anvayo/leaves.php', 'airplane-fill', 'My Leaves') ?>
      <?= nav_link('/anvayo/tasks.php', 'kanban-fill', 'My Tasks') ?>
    <?php endif; ?>
    <div class="nav-label">Account</div>
    <?= nav_link('/anvayo/profile.php', 'person-circle', 'My Profile') ?>

    <div class="sidebar-bottom">
      <a class="user-chip" href="/anvayo/profile.php" title="My Profile">
        <?= avatar($me['name'], '', $me['avatar_path'] ?? null) ?>
        <div class="text-truncate"><strong class="text-truncate"><?= e($me['name']) ?></strong><small><?= e(str_replace('_',' ',$me['role'])) ?></small></div>
        <i class="bi bi-chevron-right ms-auto"></i>
      </a>
      <a class="nav-item logout" href="/anvayo/auth/logout.php" data-bs-toggle="modal" data-bs-target="#logoutModal"><i class="bi bi-box-arrow-right"></i><span>Sign out</span></a>
    </div>
  </aside>
  <div class="sidebar-backdrop" data-nav-close></div>

  <main class="main-content">
    <header class="topbar">
      <div class="d-flex align-items-center gap-3">
        <button class="menu-toggle" type="button" data-nav-toggle aria-label="Toggle menu"><i class="bi bi-list"></i></button>
        <div class="crumbs"><span>ANVAYO</span><i class="bi bi-chevron-right"></i><strong><?= e($pageTitle ?? 'Dashboard') ?></strong></div>
      </div>
      <div class="top-actions">
        <div class="top-date"><i class="bi bi-calendar3"></i><?= date('D, d M Y') ?></div>
        <div class="top-user"><?= avatar($me['name'], 'sm', $me['avatar_path'] ?? null) ?><span><?= e($me['name']) ?></span></div>
      </div>
    </header>

    <section class="page-wrap">
<?php if(!empty($_SESSION['flash'])): $f=$_SESSION['flash']; unset($_SESSION['flash']);
  $fIcon = ['success'=>'check-circle-fill','danger'=>'x-octagon-fill','warning'=>'exclamation-triangle-fill'][$f['type']] ?? 'info-circle-fill'; ?>
      <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show mb-4" role="alert">
        <i class="bi bi-<?= $fIcon ?>"></i><span><?= e($f['message']) ?></span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
<?php endif; ?>
