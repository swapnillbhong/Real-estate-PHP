<?php
// =============================================
// EstateHub — Configuration
// =============================================

define('DB_HOST',    'sql211.infinityfree.com');
define('DB_NAME',    'if0_41298992_realestate');
define('DB_USER',    'if0_41298992');
define('DB_PASS',    'HXbL8sI2jH4gEc8');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME',    'EstateHub');
define('APP_TAGLINE', 'Find Your Dream Property');
define('APP_URL',     '');
define('APP_VERSION', '1.0.0');

define('UPLOAD_PATH',    __DIR__ . '/../assets/uploads/');
define('UPLOAD_URL',     APP_URL . '/assets/uploads/');
define('PROP_IMG_PATH',  UPLOAD_PATH . 'properties/');
define('AVATAR_PATH',    UPLOAD_PATH . 'avatars/');
define('LOGO_PATH',      UPLOAD_PATH . 'logos/');
define('MAX_FILE_SIZE',  5 * 1024 * 1024);   // 5MB
define('MAX_IMG_SIZE',   8 * 1024 * 1024);   // 8MB

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    $dsn = "mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=".DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    die('<!DOCTYPE html><html><head><title>DB Error</title>
    <style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f1f5f9;margin:0}
    .box{background:#fff;padding:40px;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.1);text-align:center;max-width:500px}
    h2{color:#ef4444;margin-bottom:16px}p{color:#6b7280;margin-bottom:8px}code{background:#f3f4f6;padding:4px 8px;border-radius:4px}
    a{display:inline-block;margin-top:20px;padding:10px 24px;background:#1e40af;color:#fff;border-radius:8px;text-decoration:none}
    </style></head><body><div class="box">
    <h2>Database Connection Failed</h2>
    <p>Could not connect to MySQL.</p>
    <p><code>' . $e->getMessage() . '</code></p>
    <a href="' . APP_URL . '/install.php">Run Installer</a>
    </div></body></html>');
}
