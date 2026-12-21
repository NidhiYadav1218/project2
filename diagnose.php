<?php
// diagnose.php — open http://localhost/person1/diagnose.php to see WHY a page shows "HTTP ERROR 500".
// Delete this file when everything works.
ini_set('display_errors', '1'); error_reporting(E_ALL);
header('Content-Type: text/html; charset=utf-8');
echo '<body style="font-family:system-ui;max-width:760px;margin:30px auto;line-height:1.6"><h2>Smart Menu · diagnose</h2>';
$ok = fn($b, $t) => print('<div>' . ($b ? '✅' : '❌') . ' ' . htmlspecialchars($t) . '</div>');
$ok(version_compare(PHP_VERSION, '7.4', '>='), 'PHP version ' . PHP_VERSION . ' (needs 7.4 or newer)');
foreach (['pdo_mysql', 'mbstring', 'json', 'session'] as $x) $ok(extension_loaded($x), "PHP extension $x");
foreach (['config/database.php', 'includes/functions.php', 'includes/v3.php', 'includes/payments.php', 'includes/navbar.php', 'api/payment_api.php', 'customer/pay.php', 'admin/activity.php', 'assets/images/logo.svg'] as $f) $ok(is_file(__DIR__ . '/' . $f), "file $f");
echo '<hr>Loading the site core…<br>';
try {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start(); $_SESSION['splash_seen'] = 1;   // stop the splash redirect
    require_once __DIR__ . '/config/database.php';
    $ok(true, 'config/database.php loaded');
    $ok((int) $pdo->query('SELECT 1')->fetchColumn() === 1, 'database connection');
    foreach (['customer_activity', 'payments', 'orders'] as $t) { try { $pdo->query("SELECT 1 FROM $t LIMIT 1"); $ok(true, "table $t"); } catch (Throwable $e) { $ok(false, "table $t: " . $e->getMessage()); } }
    $ok(function_exists('log_activity') && function_exists('payment_mark_paid'), 'new v4 functions loaded');
    echo '<p><b>All good.</b> Open <a href="index.php">index.php</a>.</p>';
} catch (Throwable $e) {
    echo '<p style="color:#c00"><b>Found it:</b> ' . htmlspecialchars(get_class($e) . ': ' . $e->getMessage()) . '<br><small>' . htmlspecialchars($e->getFile() . ' line ' . $e->getLine()) . '</small></p>';
}

// ---- flow test: does "Get Started" really reach the home page? (follows the same steps as the browser) ----
echo '<hr><b>Flow test</b> (index → home page, like pressing Get Started)<br>';
$base = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$cookie = '';
$hit = function (string $path) use ($base, &$cookie) {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20, 'header' => $cookie ? "Cookie: $cookie\r\n" : '']]);
    $t = microtime(true); $body = @file_get_contents($base . '/' . $path, false, $ctx); $ms = round((microtime(true) - $t) * 1000);
    $h = $http_response_header ?? []; $status = $h[0] ?? 'NO RESPONSE (timeout / blocked)'; $loc = '';
    foreach ($h as $line) { if (stripos($line, 'Set-Cookie:') === 0) { $c = trim(explode(';', substr($line, 11))[0]); $cookie = $cookie ? $cookie . '; ' . $c : $c; } if (stripos($line, 'Location:') === 0) $loc = trim(substr($line, 9)); }
    $err = ''; if ($body && preg_match('/(Fatal error|Parse error|Warning|Uncaught)[^<]{0,300}/i', $body, $m)) $err = $m[0];
    return [$status, $loc, $ms, $err];
};
foreach (['index.php', 'customer/dashboard.php', 'customer/menu.php'] as $path) {
    [$st, $loc, $ms, $err] = $hit($path);
    $good = strpos($st, ' 200') !== false;
    echo '<div>' . ($good ? '✅' : '❌') . " $path → " . htmlspecialchars($st) . ($loc ? ' → redirects to <b>' . htmlspecialchars($loc) . '</b>' : '') . " ({$ms} ms)" . ($err ? '<br><span style="color:#c00">' . htmlspecialchars($err) . '</span>' : '') . '</div>';
}
echo '<p style="color:#666;font-size:.9rem">If customer/dashboard.php redirects to index.php, the browser is not keeping the session cookie. If it says NO RESPONSE or takes very long, a page is hanging.</p>';
