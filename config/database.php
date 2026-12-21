<?php
/**
 * config/database.php
 * Single shared PDO connection for the entire Person 1 module.
 */

$host   = "localhost";
$port = 3307;
$dbname = "smart_menu";
$dbuser = "root";
$dbpass = "";

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $dbuser,
        $dbpass
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
    $base = preg_replace('#/(customer|auth|admin|api)$#', '', $base);
    http_response_code(503);
    $missing = (int) $e->getCode() === 1049;
    die('<body style="font-family:system-ui;max-width:640px;margin:60px auto;line-height:1.6"><h2>' . ($missing ? '🗄️ Database not created yet' : '🔌 Cannot reach the database') . '</h2><p>'
        . ($missing ? 'The database <b>smart_menu</b> does not exist yet. Open <a href="' . $base . '/install.php">install.php</a> and press <b>Full install</b>.'
                    : 'Start <b>MySQL</b> in the XAMPP Control Panel, then refresh this page.') . '</p><p style="color:#888;font-size:.85rem">' . htmlspecialchars($e->getMessage()) . '</p></body>');
}

if (session_status() === PHP_SESSION_NONE) {
    // hardened session cookie: not readable by JavaScript, not sent on cross-site POSTs, strict ids only
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}

require_once __DIR__ . '/../includes/functions.php';
v3_boot($pdo);   // security headers, error log, maintenance mode

// QR table detection: remember ?table=N / ?t=token from a table QR code
require_once __DIR__ . '/../includes/table_context.php';

/**
 * Splash first: whichever page a visitor opens first (even customer/dashboard.php typed
 * or bookmarked), a new session is sent to index.php, which shows the splash page.
 * After "Get Started" the splash is marked as seen, so normal browsing is never interrupted.
 */
if (PHP_SAPI !== 'cli' && empty($_SESSION['splash_seen']) && empty($_SESSION['customer_id']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $__script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (!preg_match('#/(api|assets|admin)/|/(index|install|splash|manifest)\.php$|/customer/(track|pay|invoice)\.php$#', $__script)) {
        $__dir  = rtrim(dirname($__script), '/');
        $__root = in_array(basename($__dir), ['customer', 'auth'], true) ? dirname($__dir) : $__dir;
        $__qs = !empty($_SESSION['table_no']) ? '?table=' . (int) $_SESSION['table_no'] : '';
        header('Location: ' . rtrim($__root, '/\\') . '/index.php' . $__qs);
        exit;
    }
}
