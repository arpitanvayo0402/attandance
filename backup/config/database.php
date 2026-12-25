
<?php
declare(strict_types=1);

// Hostinger Database Configuration

$host = 'localhost'; // Use Hostinger's actual MySQL hostname
$db   = 'u525483985_anvayo_att';
$user = 'u525483985_anvayo_user';
$pass = 'Anvayo@1974';

$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$db};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET NAMES utf8mb4");

} catch (PDOException $e) {
    error_log("Database Connection Error: " . $e->getMessage());

    http_response_code(500);
    exit('Database connection failed. Please check database configuration.');
}
