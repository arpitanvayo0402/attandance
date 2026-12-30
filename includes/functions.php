<?php
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!user()) { header('Location: /anvayo/auth/login.php'); exit; }
    // Re-check the account on every request so deleted or deactivated users are signed out immediately,
    // and role/name changes take effect without a fresh login.
    global $pdo;
    $q = $pdo->prepare("SELECT id,name,email,avatar_path,role,status FROM users WHERE id=? LIMIT 1");
    $q->execute([user()['id']]);
    $u = $q->fetch();
    if (!$u || $u['status'] !== 'active') {
        $_SESSION = [];
        session_destroy();
        header('Location: /anvayo/auth/login.php'); exit;
    }
    $_SESSION['user'] = $u;
}
function require_role(string $role): void { require_login(); if ((user()['role'] ?? '') !== $role) { http_response_code(403); exit('403 - Access denied'); } }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(403); exit('Invalid request token. Refresh and try again.'); /* 419 is non-standard; Apache turned it into a 500 */ } }
function flash(string $message, string $type='success'): void { $_SESSION['flash']=['message'=>$message,'type'=>$type]; }
function redirect(string $path): never { header('Location: '.$path); exit; }

/* ---------- View helpers (UI only) ---------- */
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) { $out .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $out ?: '?';
}
function avatar_color(string $seed): string {
    $palette = ['#6366f1','#0ea5e9','#10b981','#f59e0b','#ec4899','#8b5cf6','#14b8a6','#ef4444'];
    return $palette[abs(crc32($seed)) % count($palette)];
}
/** Avatar: the user's photo when they have one, otherwise coloured initials. */
function avatar(string $name, string $size = '', ?string $photo = null): string {
    if ($photo && preg_match('#^uploads/avatars/[A-Za-z0-9_]+\.(webp|jpg|png)$#', $photo) && is_file(__DIR__.'/../'.$photo)) {
        $v = filemtime(__DIR__.'/../'.$photo);
        return '<span class="avatar has-photo '.e($size).'"><img src="/anvayo/'.e($photo).'?v='.$v.'" alt="'.e($name).'" loading="lazy"></span>';
    }
    return '<span class="avatar '.e($size).'" style="--av:'.avatar_color($name).'">'.e(initials($name)).'</span>';
}

/* ---------- Profile photos ---------- */
const AVATAR_MAX_BYTES = 3 * 1024 * 1024;  // 3 MB upload limit
const AVATAR_SIZE      = 400;              // saved as a 400×400 square

/**
 * Validate an uploaded image, crop it to a centred square, resize and RE-ENCODE it with GD
 * (this strips metadata and anything hidden inside the file), then save it under a random name.
 * Returns the relative path, or throws RuntimeException with a user-friendly message.
 */
function save_profile_photo(array $file, int $userId): string {
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Please choose a photo to upload.');
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('That photo is too large. The maximum size is 3 MB.');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('The upload failed. Please try again.');
    if ($file['size'] > AVATAR_MAX_BYTES) throw new RuntimeException('That photo is too large. The maximum size is 3 MB.');

    // Trust the file's real content, never its name or the browser-supplied type.
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp', IMAGETYPE_GIF => 'imagecreatefromgif'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Please upload a JPG, PNG, WebP or GIF image.');
    [$w, $h] = $info;
    if ($w < 64 || $h < 64) throw new RuntimeException('That photo is too small. Please use one at least 64×64 pixels.');
    if ($w * $h > 40_000_000) throw new RuntimeException('That photo is too large to process. Please use a smaller one.');

    $src = @$types[$info[2]]($file['tmp_name']);
    if (!$src) throw new RuntimeException('That image could not be read. Please try another photo.');

    // Phone photos: respect the camera's rotation flag
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; $w = imagesx($src); $h = imagesy($src); } }
    }

    // Centre-crop to a square and resize
    $side = min($w, $h);
    $dst = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
    imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), AVATAR_SIZE, AVATAR_SIZE, $side, $side);
    imagedestroy($src);

    $dir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('The photo folder is not writable.');
    $useWebp = function_exists('imagewebp');
    $name = 'u' . $userId . '_' . bin2hex(random_bytes(8)) . ($useWebp ? '.webp' : '.jpg');
    $ok = $useWebp ? imagewebp($dst, "$dir/$name", 86) : imagejpeg($dst, "$dir/$name", 88);
    imagedestroy($dst);
    if (!$ok) throw new RuntimeException('The photo could not be saved. Please try again.');
    return 'uploads/avatars/' . $name;
}

/** Delete a stored photo file (only ever inside uploads/avatars). */
function delete_profile_photo(?string $path): void {
    if ($path && preg_match('#^uploads/avatars/[A-Za-z0-9_]+\.(webp|jpg|png)$#', $path)) @unlink(__DIR__ . '/../' . $path);
}
function fmt_time(?string $dt): string { return $dt ? date('h:i A', strtotime($dt)) : '—'; }
function fmt_date(?string $d): string { return $d ? date('d M Y', strtotime($d)) : '—'; }
function status_badge(?string $status): string {
    $map = [
        'present'=>'success','approved'=>'success','completed'=>'success','active'=>'success',
        'pending'=>'warning','late'=>'warning','half_day'=>'warning','medium'=>'warning',
        'in_progress'=>'info','on_leave'=>'info','low'=>'neutral',
        'absent'=>'danger','rejected'=>'danger','inactive'=>'danger','high'=>'danger',
    ];
    $s = (string)$status;
    return '<span class="pill pill-'.($map[$s] ?? 'neutral').'">'.e(ucwords(str_replace('_', ' ', $s))).'</span>';
}
function nav_link(string $href, string $icon, string $label, int $badge = 0): string {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $active = $href === '/anvayo/'
        ? ($path === '/anvayo/' || str_ends_with($path, '/dashboard.php'))
        : $path === $href;
    return '<a class="nav-item'.($active ? ' active' : '').'" href="'.e($href).'"><i class="bi bi-'.e($icon).'"></i><span>'.e($label).'</span>'
        .($badge > 0 ? '<span class="nav-badge" title="'.$badge.' need attention">'.($badge > 99 ? '99+' : $badge).'</span>' : '').'</a>';
}
function greeting(): string { $h = (int)date('G'); return $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening'); }

/* ---------- Email uniqueness ---------- */
/** Returns the account already using $email (optionally ignoring one user id), or null. Case-insensitive. */
function email_owner(string $email, ?int $exceptId = null): ?array {
    global $pdo;
    $q = $pdo->prepare("SELECT id,name,role FROM users WHERE LOWER(email)=LOWER(?) AND id<>? LIMIT 1");
    $q->execute([trim($email), $exceptId ?? 0]);
    return $q->fetch() ?: null;
}
function email_in_use_message(): string { return 'This email ID is already in use. Please use a different email address.'; }
/** True when a PDOException is a duplicate-key error (MySQL 1062). */
function is_duplicate_error(PDOException $e): bool { return ($e->errorInfo[1] ?? null) === 1062; }
/** Remember submitted form values for one redirect, so the user doesn't retype them. */
function keep_old(array $fields): void { $_SESSION['old'] = array_intersect_key($_POST, array_flip($fields)); }
function old(string $key): string { return (string)($GLOBALS['__old'][$key] ?? ''); }

/** URL for a file in /assets with a version stamp, so browsers re-download it whenever it changes. */
function asset(string $path): string {
    $file = __DIR__ . '/../assets/' . $path;
    return '/anvayo/assets/' . $path . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

/* ---------- Light / dark theme ---------- */
/** The visitor's chosen theme (stored in a cookie by the toggle). Light is the default. */
function current_theme(): string {
    $t = $_COOKIE['anvayo_theme'] ?? 'light';
    return in_array($t, ['light', 'dark'], true) ? $t : 'light';
}
/** <link> tags for both theme layers + the matching browser colour. */
function theme_head(): string {
    return '<link href="'.asset('css/theme-light.css').'" rel="stylesheet">'."\n"
         . '<link href="'.asset('css/theme-dark.css').'" rel="stylesheet">'."\n"
         . '<meta name="theme-color" content="'.(current_theme() === 'dark' ? '#0c0614' : '#f8f5fe').'">'."\n"
         . '<script src="'.asset('js/theme.js').'"></script>';
}
/** The sun/moon switch. */
function theme_toggle(string $extra = ''): string {
    return '<button type="button" class="theme-toggle '.e($extra).'" data-theme-toggle aria-label="Switch between light and dark theme" title="Switch theme">'
         . '<span class="tt-track"><i class="bi bi-sun-fill tt-sun"></i><i class="bi bi-moon-stars-fill tt-moon"></i><span class="tt-knob"></span></span></button>';
}

/**
 * Search box + filter chips for a list. Rows of the table in the same .panel need data-status="…"
 * (and optionally data-flags="overdue …"). Filtering happens instantly in the browser.
 */
function list_tools(string $placeholder, array $chips, string $start = 'all'): string {
    $h = '<div class="list-tools" data-list-tools data-start="'.e($start).'">'
       . '<div class="input-icon lt-search"><i class="bi bi-search"></i>'
       . '<input type="search" class="form-control" placeholder="'.e($placeholder).'" aria-label="'.e($placeholder).'" data-lt-search>'
       . '</div><div class="lt-chips" role="group" aria-label="Filter">';
    foreach ($chips as [$value, $label]) {
        $h .= '<button type="button" class="lt-chip" data-lt-filter="'.e($value).'">'.e($label).' <span data-lt-count>0</span></button>';
    }
    return $h . '</div><div class="lt-result" data-lt-result aria-live="polite"></div></div>';
}
