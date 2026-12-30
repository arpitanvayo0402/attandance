    </section>
  </main>
</div>
<?php
/* ---------- Data for the sign-out pop-up ---------- */
$loAdmin = $me['role'] === 'super_admin';
$loSince = $_SESSION['login_at'] ?? null;
if ($loAdmin) {
    $loPresent = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE() AND check_in IS NOT NULL")->fetchColumn();
    $loLeaves  = (int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn();
    $loTasks   = (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status<>'completed'")->fetchColumn();
} else {
    $lq = $pdo->prepare("SELECT check_in,check_out FROM attendance WHERE user_id=? AND attendance_date=CURDATE()"); $lq->execute([$me['id']]); $loToday = $lq->fetch() ?: null;
    $lq = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assigned_to=? AND status<>'completed'"); $lq->execute([$me['id']]); $loTasks = (int)$lq->fetchColumn();
    $loIn  = $loToday['check_in'] ?? null;
    $loOff = att_non_working_reason($pdo, date('Y-m-d'));
    $loOut = $loToday['check_out'] ?? null;
}
?>
<div class="modal fade logout-modal" id="logoutModal" tabindex="-1" aria-labelledby="logoutTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

      <!-- Header -->
      <div class="lo-head">
        <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="lo-clock" data-live-clock><?= date('h:i:s A') ?></div>
        <div class="lo-date"><?= date('l, d F Y') ?></div>
        <div class="lo-avatar"><?= avatar($me['name'], '', $me['avatar_path'] ?? null) ?><span class="lo-badge"><i class="bi bi-power"></i></span></div>
      </div>

      <div class="modal-body">
        <!-- Who -->
        <h2 id="logoutTitle">Ready to leave, <?= e(strtok($me['name'], ' ')) ?>?</h2>
        <div class="lo-who">
          <span class="lo-role"><?= e(str_replace('_', ' ', $me['role'])) ?></span>
          <?php if ($loSince): ?><span><i class="bi bi-clock-history"></i> Signed in since <?= e(date('h:i A', (int)$loSince)) ?></span><?php endif; ?>
        </div>

        <!-- Today at a glance -->
        <div class="lo-section-label">Today at a glance</div>
        <div class="lo-stats">
        <?php if ($loAdmin): ?>
          <div class="lo-stat"><i class="bi bi-person-check-fill ic-green"></i><strong><?= $loPresent ?></strong><small>Present</small></div>
          <div class="lo-stat"><i class="bi bi-hourglass-split ic-amber"></i><strong><?= $loLeaves ?></strong><small>Pending leaves</small></div>
          <div class="lo-stat"><i class="bi bi-kanban-fill ic-pink"></i><strong><?= $loTasks ?></strong><small>Open tasks</small></div>
        <?php else: ?>
          <div class="lo-stat"><i class="bi bi-box-arrow-in-right ic-green"></i><strong><?= e(fmt_time($loIn)) ?></strong><small>Check in</small></div>
          <div class="lo-stat"><i class="bi bi-stopwatch-fill ic-indigo"></i><strong <?php if ($loIn && !$loOut): ?>data-worked-since="<?= strtotime($loIn) * 1000 ?>"<?php endif; ?>><?php
            if ($loIn) { $m = max(0, (int)round(((($loOut ? strtotime($loOut) : time())) - strtotime($loIn)) / 60)); echo intdiv($m, 60).'h '.str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT).'m'; } else echo '—';
          ?></strong><small>Worked</small></div>
          <div class="lo-stat"><i class="bi bi-list-check ic-pink"></i><strong><?= $loTasks ?></strong><small>Open tasks</small></div>
        <?php endif; ?>
        </div>

        <!-- Context note -->
        <?php if ($loAdmin): ?>
          <?php if ($loLeaves > 0): ?>
            <div class="lo-note warn"><i class="bi bi-exclamation-triangle-fill"></i><div><strong><?= $loLeaves ?> leave request<?= $loLeaves === 1 ? '' : 's' ?> waiting</strong>Your team is waiting for a decision. <a href="/anvayo/admin/leaves.php" class="text-reset">Review now</a></div></div>
          <?php else: ?>
            <div class="lo-note ok"><i class="bi bi-check-circle-fill"></i><div><strong>All caught up</strong>No leave requests are waiting for review.</div></div>
          <?php endif; ?>
        <?php elseif ($loIn && !$loOut): ?>
          <div class="lo-note warn"><i class="bi bi-alarm-fill"></i><div><strong>You haven't checked out yet</strong>Signing out does not end your shift. Check out first so your hours are recorded.</div></div>
        <?php elseif (!$loIn && $loOff): ?>
          <div class="lo-note ok"><i class="bi bi-cup-hot-fill"></i><div><strong><?= e($loOff[1]) ?></strong>No check-in is required today. Enjoy your day off!</div></div>
        <?php elseif ($loOut): ?>
          <div class="lo-note ok"><i class="bi bi-emoji-smile-fill"></i><div><strong>Shift completed — great work!</strong>Your attendance for today is fully recorded.</div></div>
        <?php else: ?>
          <div class="lo-note info"><i class="bi bi-info-circle-fill"></i><div><strong>No attendance today</strong>You didn't check in today. <a href="/anvayo/attendance.php" class="text-reset">Mark attendance</a></div></div>
        <?php endif; ?>

        <!-- Actions -->
        <div class="lo-actions">
          <?php if (!$loAdmin && $loIn && !$loOut): ?>
            <form method="post" action="/anvayo/attendance.php">
              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="out">
              <input type="hidden" name="then" value="logout">
              <button class="btn btn-primary w-100"><i class="bi bi-box-arrow-left"></i> Check out &amp; sign out</button>
            </form>
          <?php endif; ?>
          <div class="row-btns">
            <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal"><i class="bi bi-arrow-left"></i> Stay signed in</button>
            <a href="/anvayo/auth/logout.php" class="btn btn-danger-grad flex-fill"><i class="bi bi-box-arrow-right"></i> Sign out</a>
          </div>
        </div>
      </div>

      <div class="lo-foot"><i class="bi bi-shield-lock-fill"></i> Your session will be securely ended on this device</div>
    </div>
  </div>
</div>
<!-- Shared confirmation pop-up: used by any form or link with data-confirm="message" -->
<div class="modal fade cf-modal" id="confirmModal" tabindex="-1" aria-labelledby="cfTitle" aria-describedby="cfText" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="cf-body">
        <span class="cf-glow"></span>
        <div class="cf-icon" data-cf-icon-wrap><i class="bi bi-trash3-fill" data-cf-icon></i></div>
        <h2 id="cfTitle" data-cf-title>Are you sure?</h2>
        <p id="cfText" data-cf-text>This action can't be undone.</p>
        <div class="cf-actions">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal" data-cf-cancel>Cancel</button>
          <button type="button" class="btn cf-ok" data-cf-ok><i class="bi bi-trash3"></i> <span>Delete</span></button>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
