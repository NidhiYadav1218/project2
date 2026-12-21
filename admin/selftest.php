<?php
/** admin/selftest.php — one-click health check of the whole system (owner only). Every line is PASS / WARN / FAIL. */
require_once __DIR__ . '/_init.php'; admin_require();
$checks = [];   // [group, label, level(ok|warn|fail), detail]
$add = function (string $g, string $l, string $lv, string $d = '') use (&$checks) { $checks[] = [$g, $l, $lv, $d]; };
$val = fn($sql) => $pdo->query($sql)->fetchColumn();
$try = function (string $g, string $l, callable $f) use ($add) { try { $f(); } catch (Throwable $e) { $add($g, $l, 'fail', 'Error: ' . $e->getMessage()); } };

/* server */
$add('Server', 'PHP version', version_compare(PHP_VERSION, '8.0', '>=') ? 'ok' : 'warn', PHP_VERSION);
foreach (['pdo_mysql', 'mbstring', 'json', 'fileinfo'] as $ext) $add('Server', "PHP extension $ext", extension_loaded($ext) ? 'ok' : 'fail', extension_loaded($ext) ? 'loaded' : 'missing — enable it in php.ini');
foreach (['assets/uploads' => 'Photo uploads folder', 'storage' => 'Error-log folder'] as $d => $l) { $p = dirname(__DIR__) . '/' . $d; $add('Server', $l . " ($d)", is_dir($p) && is_writable($p) ? 'ok' : 'warn', is_writable($p) ? 'writable' : 'not writable — uploads/logging will fail'); }
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$add('Security', 'HTTPS', $https ? 'ok' : 'warn', $https ? 'on' : 'Not using HTTPS. Fine on a local network; use HTTPS on the internet (passwords travel in clear text otherwise).');
$add('Security', 'install.php removed', file_exists(dirname(__DIR__) . '/install.php') ? 'warn' : 'ok', file_exists(dirname(__DIR__) . '/install.php') ? 'The installer is still on the server — delete install.php when setup is finished.' : 'gone');
$weak = 0; foreach ($pdo->query("SELECT password FROM admin")->fetchAll(PDO::FETCH_COLUMN) as $h) if (password_verify('admin123', $h)) $weak++;
$add('Security', 'Staff accounts with the default password', $weak ? 'fail' : 'ok', $weak ? "$weak account(s) use admin123" : 'none');
$add('Security', 'Demo payment mode', setting($pdo, 'demo_mode', '1') === '1' ? 'warn' : 'ok', setting($pdo, 'demo_mode', '1') === '1' ? 'ON: customers can press "simulate payment" and the OTP shows on screen. Turn it OFF for real use (Settings).' : 'off');
$add('Security', 'Maintenance mode', setting($pdo, 'maintenance_mode', '0') === '1' ? 'warn' : 'ok', setting($pdo, 'maintenance_mode', '0') === '1' ? 'ON — customers see the "back soon" page' : 'off');

/* settings */
$add('Settings', 'UPI ID set', setting($pdo, 'upi_id', '') !== '' ? 'ok' : 'warn', setting($pdo, 'upi_id', '') ?: 'empty — UPI QR payments will not work');
$add('Settings', 'GST percentage', ($t = (float) setting($pdo, 'tax_percent', 5)) >= 0 && $t <= 40 ? 'ok' : 'warn', $t . '%');
$add('Settings', 'Restaurant contact details', setting($pdo, 'phone', '') && setting($pdo, 'address', '') ? 'ok' : 'warn', 'phone / address shown in the website footer');

/* database structure */
$need = ['categories', 'menu_items', 'menu_item_media', 'combos', 'combo_items', 'orders', 'order_items', 'payments', 'order_status_log', 'customers', 'admin', 'admin_log', 'settings', 'restaurant_tables', 'offers', 'feedback', 'favorites', 'password_resets', 'rate_limits', 'item_reviews', 'service_requests', 'reservations'];
$have = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN); $miss = array_diff($need, $have);
$add('Database', 'All tables present (' . count($need) . ')', $miss ? 'fail' : 'ok', $miss ? 'Missing: ' . implode(', ', $miss) . ' — run install.php → "Upgrade to v3".' : 'yes');
$cols = fn($t) => $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
foreach (['order_items' => 'combo_id', 'orders' => 'tip_amount', 'menu_items' => 'allergens', 'customers' => 'referral_code'] as $t => $c) if (in_array($t, $have, true)) $add('Database', "Column $t.$c", in_array($c, $cols($t), true) ? 'ok' : 'fail', in_array($c, $cols($t), true) ? 'present' : 'missing — run "Upgrade to v3"');

/* data integrity */
if (!$miss) {
    $n = fn($sql) => (int) $val($sql);
    $x = $n("SELECT COUNT(*) FROM menu_items WHERE stock_status = 'out_of_stock' AND stock_qty > 0"); $add('Data', 'Dishes marked sold out but still have stock', $x ? 'warn' : 'ok', $x ? "$x dish(es) — restock them in Inventory so customers can order" : 'none');
    $x = $n("SELECT COUNT(*) FROM menu_items WHERE stock_status = 'in_stock' AND stock_qty <= 0"); $add('Data', 'Dishes "in stock" with zero quantity', $x ? 'warn' : 'ok', $x ? "$x dish(es)" : 'none');
    $x = $n("SELECT COUNT(*) FROM menu_items WHERE price <= 0"); $add('Data', 'Dishes with price 0 or less', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM menu_items m LEFT JOIN categories c ON c.id = m.category_id WHERE c.id IS NULL"); $add('Data', 'Dishes with a missing cuisine', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM (SELECT category_id, LOWER(name) FROM menu_items GROUP BY category_id, LOWER(name) HAVING COUNT(*) > 1) d"); $add('Data', 'Duplicate dishes (same cuisine + name)', $x ? 'fail' : 'ok', $x ? "$x duplicated name(s) — Settings → Data health" : 'none');
    $x = $n("SELECT COUNT(*) FROM menu_items m WHERE NOT EXISTS (SELECT 1 FROM menu_item_media x WHERE x.menu_item_id = m.id)"); $add('Data', 'Dishes without a photo', $x ? 'warn' : 'ok', $x ? "$x dish(es) show an animated icon instead" : 'all have photos');
    $x = $n("SELECT COUNT(*) FROM (SELECT image_path FROM menu_item_media GROUP BY image_path HAVING COUNT(DISTINCT menu_item_id) > 1) s"); $add('Data', 'One photo used by several dishes', $x ? 'warn' : 'ok', "$x photo(s)");
    $miss = 0; foreach ($pdo->query("SELECT image_path FROM menu_item_media")->fetchAll(PDO::FETCH_COLUMN) as $pth) if (!is_file(dirname(__DIR__) . '/' . $pth)) $miss++; $add('Data', 'Photo files that are missing on disk', $miss ? 'fail' : 'ok', "$miss");
    $x = $n("SELECT COUNT(*) FROM menu_items WHERE allergens IS NULL"); $add('Data', 'Dishes without allergen information', $x ? 'warn' : 'ok', $x ? "$x — Menu tools → Allergens" : 'all labelled');
    $x = $n("SELECT COUNT(*) FROM combos c WHERE NOT EXISTS (SELECT 1 FROM combo_items i WHERE i.combo_id = c.id)"); $add('Data', 'Combos with no dishes inside', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM orders o WHERE NOT EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id)"); $add('Orders', 'Orders without any items', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM orders WHERE status = 'completed' AND payment_status <> 'paid'"); $add('Orders', 'Completed orders that were never paid', $x ? 'warn' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM orders o WHERE payment_status = 'paid' AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id)"); $add('Orders', 'Paid orders with no payment record', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND payment_status IN ('paid','verifying')"); $add('Orders', 'Cancelled orders still marked paid (refund not recorded)', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM orders WHERE payment_status = 'refunded'"); $add('Orders', 'Refunds recorded', 'ok', "$x (return the money, then it stays on record)");
    $x = $n("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed','preparing','ready','served') AND created_at < (NOW() - INTERVAL 6 HOUR)"); $add('Orders', 'Orders open for more than 6 hours', $x ? 'warn' : 'ok', $x ? "$x — close or cancel them" : 'none');
    $x = $n("SELECT COUNT(*) FROM service_requests WHERE status = 'open' AND created_at < (NOW() - INTERVAL 30 MINUTE)"); $add('Orders', 'Service requests waiting more than 30 min', $x ? 'warn' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM customers WHERE loyalty_points < 0"); $add('Data', 'Customers with negative loyalty points', $x ? 'fail' : 'ok', "$x");
    $x = $n("SELECT COUNT(*) FROM restaurant_tables"); $add('Data', 'Tables configured', $x ? 'ok' : 'warn', "$x");
}
/* error log */
$log = dirname(__DIR__) . '/storage/error.log'; $sz = is_file($log) ? filesize($log) : 0;
$add('Server', 'PHP error log', $sz > 200000 ? 'warn' : 'ok', $sz ? round($sz / 1024) . ' KB — open storage/error.log and look at the last lines' : 'empty (good)');

$cnt = ['ok' => 0, 'warn' => 0, 'fail' => 0]; foreach ($checks as $c) $cnt[$c[2]]++;
admin_header($pdo, 'System self-test', 'selftest', 'Automatic checks of server, security, settings, database and data. Green = good, amber = worth fixing, red = fix now.', '<a class="btn btn-primary btn-sm" href="selftest.php">↻ Run again</a>');
$col = ['ok' => '#22c55e', 'warn' => '#f59e0b', 'fail' => '#ef4444']; $ic = ['ok' => '✅', 'warn' => '⚠️', 'fail' => '❌'];
?>
<div class="kpi-grid"><div class="card glass kpi"><div class="ic">✅</div><div><small>Passed</small><strong><?= $cnt['ok'] ?></strong></div></div><div class="card glass kpi"><div class="ic">⚠️</div><div><small>Warnings</small><strong><?= $cnt['warn'] ?></strong></div></div><div class="card glass kpi"><div class="ic">❌</div><div><small>Failed</small><strong><?= $cnt['fail'] ?></strong></div></div></div>
<?php $by = []; foreach ($checks as $c) $by[$c[0]][] = $c; foreach ($by as $g => $rows): ?>
<div class="card glass panel" style="margin-bottom:14px"><h3><?= e($g) ?></h3>
<?php foreach ($rows as [, $l, $lv, $d]): ?><div class="st-row"><span><?= $ic[$lv] ?> <?= e($l) ?></span><span class="st-d" style="color:<?= $col[$lv] ?>"><?= e($d) ?></span></div><?php endforeach; ?></div>
<?php endforeach; admin_footer(); ?>
