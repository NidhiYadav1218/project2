<?php
/**
 * install.php — open http://localhost/person1/install.php once.
 * Runs full_setup.sql statement by statement and shows exactly what worked / failed.
 * DELETE this file after a successful install.
 */
header('Content-Type: text/html; charset=utf-8');
set_time_limit(300);

$host = "localhost"; $dbuser = "root"; $dbpass = "";
$run = isset($_POST['go']);
$mode = in_array($_POST['go'] ?? '', ['photos','photos2','names','dedupe','upgrade','upgrade3','upgrade4','upgrade5','demo'], true) ? $_POST['go'] : 'full';

echo '<body style="font-family:Arial;background:#12091f;color:#eee;padding:30px;max-width:820px;margin:auto">';
echo '<h2>Smart Menu installer</h2>';

/* SAFETY LOCK: once the site is installed, only a logged-in admin may use the installer (it can reset the whole database). */
session_start();
try {
    $lockPdo = new PDO("mysql:host=$host;charset=utf8mb4", $dbuser, $dbpass);
    $isInstalled = (bool) $lockPdo->query("SELECT COUNT(*) FROM smart_menu.admin")->fetchColumn();
} catch (Throwable $e) { $isInstalled = false; }
if (!$isInstalled) $_SESSION['installer_ok'] = true;   // whoever opens the installer on an EMPTY site is the person setting it up; they keep access for this session only
if ($isInstalled && empty($_SESSION['admin_id']) && empty($_SESSION['installer_ok'])) {
    die('<p style="color:#fbbf24"><b>Already installed.</b> For safety the installer is locked. Log in to the <a style="color:#c084fc" href="admin/login.php">admin panel</a> in this browser first, then reopen this page. (Best: delete install.php when you are done.)</p>');
}

if (!$run) {
    $b = 'padding:12px 24px;font-size:16px;color:#fff;border:0;border-radius:8px;cursor:pointer;margin-right:10px';
    echo '<p><b>Upgrade to v2</b> (keeps everything): admin panel tables (login <code>admin</code> / <code>admin123</code>), payments, order tracking, inventory, feedback, settings and 12 QR tables.</p>
          <form method="post"><button name="go" value="upgrade" style="' . $b . 'background:#ec4899">Upgrade to v2 (admin + payments + QR)</button></form>
          <p><b>Upgrade to v3</b> (keeps everything): rate limiting, reviews, reservations, service requests, roles, loyalty and 60+ new features. Run this once after v2.</p>
          <form method="post"><button name="go" value="upgrade3" style="' . $b . 'background:#8b5cf6">Upgrade to v3 (new features)</button></form>
          <form method="post"><button name="go" value="upgrade4" style="' . $b . 'background:#06b6d4">Upgrade to v4 (payment flow + customer activity)</button></form>
          <form method="post"><button name="go" value="upgrade5" style="' . $b . 'background:#f59e0b">Upgrade to v5 (table lock + waiter + suggestions)</button></form>
          <p style="margin-top:22px"><b>Demo data</b> (optional, for viva/screenshots): 14 days of sample orders, reviews and live kitchen orders so charts are not empty.</p>
          <form method="post"><button name="go" value="demo" style="' . $b . 'background:#06b6d4">Add demo orders &amp; reviews</button></form>
          <p style="margin-top:22px"><b>Korean &amp; Mexican photos</b> (keeps everything):</p>
          <form method="post"><button name="go" value="photos" style="' . $b . 'background:#10b981">Add Korean + Mexican photos</button></form>
          <p style="margin-top:22px"><b>Italian, Japanese &amp; Indian photos</b> (keeps everything):</p>
          <form method="post"><button name="go" value="photos2" style="' . $b . 'background:#10b981">Add Italian + Japanese + Indian photos</button></form>
          <p style="margin-top:22px"><b>English names</b> (keeps everything): adds the english_name column and fills in English titles for dishes that need one.</p>
          <form method="post"><button name="go" value="names" style="' . $b . 'background:#3b82f6">Add English names only</button></form>
          <p style="margin-top:22px"><b>Fix duplicate items</b> (keeps everything): removes any dish or combo that got inserted twice and stops it happening again.</p>
          <form method="post"><button name="go" value="dedupe" style="' . $b . 'background:#f59e0b">Fix duplicate items</button></form>
          <p style="margin-top:26px"><b>Full install</b> (<span style="color:#f87171">resets the whole database</span>, including accounts): 5 cuisines, 194 dishes, combos, every photo and English names.</p>
          <form method="post"><button name="go" value="full" style="' . $b . 'background:#a855f7">Full install</button></form>';
    exit;
}

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $dbuser, $dbpass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die('<p style="color:#f87171">Cannot connect to MySQL: ' . htmlspecialchars($e->getMessage()) . ' — start MySQL in XAMPP.</p>'); }

if ($mode === 'demo') {
    $pdo->exec("USE smart_menu");
    chdir(__DIR__); require_once __DIR__ . '/config/database.php'; require_once __DIR__ . '/includes/demo_seed.php';
    echo '<p style="color:#34d399"><b>' . htmlspecialchars(sm_demo_seed($pdo)) . '</b></p><p>Open <a style="color:#c084fc" href="admin/login.php">the admin panel</a>.</p>'; exit;
}
$sqlFile = ['photos' => '/images_setup.sql', 'photos2' => '/images_setup2.sql', 'names' => '/names_setup.sql', 'dedupe' => '/dedupe_setup.sql', 'upgrade' => '/upgrade_v2.sql', 'upgrade3' => '/upgrade_v3.sql', 'upgrade4' => '/upgrade_v4.sql', 'upgrade5' => '/upgrade_v5.sql'][$mode] ?? '/full_setup.sql';
$sql = file_get_contents(__DIR__ . $sqlFile);
if ($sql === false) die($sqlFile . ' not found next to install.php');
if ($mode !== 'full') { $pdo->exec("USE smart_menu"); }

// split into statements, respecting quotes and comments
$stmts = []; $cur = ''; $len = strlen($sql); $q = null;
for ($i = 0; $i < $len; $i++) {
    $c = $sql[$i];
    if ($q) {
        $cur .= $c;
        if ($c === '\\' && $i + 1 < $len) { $cur .= $sql[++$i]; }
        elseif ($c === $q) { $q = null; }
        continue;
    }
    if ($c === "'" || $c === '"') { $q = $c; $cur .= $c; continue; }
    if ($c === '-' && ($sql[$i+1] ?? '') === '-') {           // line comment
        while ($i < $len && $sql[$i] !== "\n") $i++;
        continue;
    }
    if ($c === ';') { if (trim($cur) !== '') $stmts[] = trim($cur); $cur = ''; continue; }
    $cur .= $c;
}
if (trim($cur) !== '') $stmts[] = trim($cur);

$ok = 0; $errors = [];
foreach ($stmts as $n => $st) {
    try { $pdo->exec($st); $ok++; }
    catch (PDOException $e) {
        if (strpos($e->getMessage(), '1061') !== false || strpos($e->getMessage(), '1062') !== false) { $ok++; continue; } // index or row already there
        // MySQL (non-MariaDB) has no "ADD COLUMN IF NOT EXISTS": retry without it, ignore duplicate-column
        if (stripos($st, 'IF NOT EXISTS') !== false && stripos($st, 'ALTER TABLE') === 0) {
            $plain = preg_replace('/ADD COLUMN IF NOT EXISTS/i', 'ADD COLUMN', $st);
            $parts = preg_split('/,\s*(?=ADD COLUMN)/i', $plain);
            $prefix = preg_match('/^ALTER TABLE\s+\w+/i', $parts[0], $m) ? $m[0] : '';
            foreach ($parts as $k => $part) {
                $one = $k === 0 ? $part : $prefix . ' ' . $part;
                try { $pdo->exec($one); } catch (PDOException $e2) { if (strpos($e2->getMessage(), '1060') === false) $errors[] = [$n + 1, substr($one, 0, 90), $e2->getMessage()]; }
            }
            $ok++;
        } else {
            $errors[] = [$n + 1, substr(preg_replace('/\s+/', ' ', $st), 0, 90), $e->getMessage()];
        }
    }
}

echo "<p>Ran <b>" . count($stmts) . "</b> statements — <b style='color:#34d399'>$ok OK</b>, <b style='color:#f87171'>" . count($errors) . " errors</b>.</p>";
foreach ($errors as [$n, $st, $msg]) echo "<pre style='background:#2a1030;padding:10px;white-space:pre-wrap'>#$n  $st...\n" . htmlspecialchars($msg) . "</pre>";

try {
    $pdo->exec("USE smart_menu");
    $rows = $pdo->query("SELECT c.name, COUNT(m.id) n FROM categories c LEFT JOIN menu_items m ON m.category_id=c.id WHERE c.status='active' GROUP BY c.id ORDER BY c.sort_order")->fetchAll(PDO::FETCH_ASSOC);
    echo '<h3>Active categories</h3><ul>';
    foreach ($rows as $r) echo '<li>' . htmlspecialchars($r['name']) . ' — ' . $r['n'] . ' dishes</li>';
    echo '</ul>';
    if (!$errors) echo '<p style="color:#34d399"><b>Done.</b> Delete install.php, then <a style="color:#c084fc" href="index.php">open the site</a> and register a new account.</p>';
} catch (PDOException $e) { echo '<p style="color:#f87171">' . htmlspecialchars($e->getMessage()) . '</p>'; }
