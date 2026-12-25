<?php
declare(strict_types=1);
// Company timezone — PHP and MySQL must agree, or check-in times and "worked" hours come out wrong.
date_default_timezone_set('Asia/Kolkata');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS'])]);
    session_start();
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/attendance.php';
$pdo->exec("SET time_zone = '" . date('P') . "'");
