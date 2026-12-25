<?php
// Live "is this email already used?" check for the admin forms. Returns JSON.
require_once __DIR__.'/../includes/bootstrap.php';require_role('super_admin');
header('Content-Type: application/json');
header('Cache-Control: no-store');
$email = trim($_GET['email'] ?? '');
$except = (int)($_GET['except'] ?? 0) ?: null;
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['valid' => false, 'inUse' => false]); exit; }
$owner = email_owner($email, $except);
echo json_encode(['valid' => true, 'inUse' => (bool)$owner, 'message' => $owner ? email_in_use_message() : '']);
