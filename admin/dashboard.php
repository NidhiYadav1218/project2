<?php
require_once __DIR__ . '/_init.php'; admin_require();
$q = fn($sql, $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();
$one = fn($sql, $p = []) => $q($sql, $p)->fetchColumn();

$today = $q("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) rev FROM orders WHERE DATE(created_at) = CURDATE() AND status <> 'cancelled'")->fetch();
$yest  = (float) $one("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE DATE(created_at) = CURDATE() - INTERVAL 1 DAY AND status <> 'cancelled'");
$kpi = [
    'collected' => (float) $one("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE(paid_at) = CURDATE()"),
    'active'    => (int) $one("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed','preparing','ready')"),
    'avg'       => (float) $one("SELECT COALESCE(AVG(total_amount),0) FROM orders WHERE status <> 'cancelled' AND created_at >= NOW() - INTERVAL 30 DAY"),
    'customers' => (int) $one("SELECT COUNT(*) FROM customers"),
    'items'     => (int) $one("SELECT COUNT(*) FROM menu_items"),
    'rating'    => (float) $one("SELECT COALESCE(AVG(rating),0) FROM feedback WHERE status <> 'hidden'"),
];
$n = admin_counts($pdo);
// v3 KPIs: real kitchen speed (placed -> ready, from the status log), cancellations, floor pressure
$prep = $one("SELECT AVG(TIMESTAMPDIFF(MINUTE, a.created_at, b.created_at)) FROM order_status_log a JOIN order_status_log b ON b.order_id = a.order_id AND b.status = 'ready' WHERE a.status = 'placed' AND a.created_at >= NOW() - INTERVAL 14 DAY AND b.created_at >= a.created_at");
$cancelRate = (float) $one("SELECT COALESCE(SUM(status = 'cancelled') * 100 / NULLIF(COUNT(*), 0), 0) FROM orders WHERE created_at >= NOW() - INTERVAL 30 DAY");
$unpaidOpen = (int) $one("SELECT COUNT(*) FROM orders WHERE payment_status IN ('unpaid','failed') AND status IN ('served','ready')");
$todayRes = (int) $one("SELECT COUNT(*) FROM reservations WHERE res_date = CURDATE() AND status IN ('pending','confirmed')");
$delta = $yest > 0 ? round(($today['rev'] - $yest) / $yest * 100) : null;

// last 7 days revenue (zero-filled)
$map = []; foreach ($q("SELECT DATE(created_at) d, SUM(total_amount) r FROM orders WHERE status <> 'cancelled' AND created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d") as $r) $map[$r['d']] = (float) $r['r'];
$days = $rev = []; for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $days[] = date('D d', strtotime($d)); $rev[] = $map[$d] ?? 0; }
$status = $q("SELECT status, COUNT(*) c FROM orders WHERE created_at >= NOW() - INTERVAL 30 DAY GROUP BY status")->fetchAll();
$top = $q("SELECT COALESCE(m.name, oi.item_name) n, SUM(oi.quantity) q FROM order_items oi JOIN orders o ON o.id = oi.order_id LEFT JOIN menu_items m ON m.id = oi.menu_item_id WHERE o.status <> 'cancelled' GROUP BY COALESCE(m.name, oi.item_name) ORDER BY q DESC LIMIT 6")->fetchAll();
$cat = $q("SELECT c.name, SUM(oi.price * oi.quantity) r FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN menu_items m ON m.id = oi.menu_item_id JOIN categories c ON c.id = m.category_id WHERE o.status <> 'cancelled' GROUP BY c.id ORDER BY r DESC")->fetchAll();
$recent = $q("SELECT o.*, c.name cname FROM orders o LEFT JOIN customers c ON c.id = o.customer_id ORDER BY o.id DESC LIMIT 7")->fetchAll();
$low = $q("SELECT m.id, m.name, m.stock_qty, m.low_stock_alert FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status='active' AND m.stock_qty <= m.low_stock_alert ORDER BY m.stock_qty ASC LIMIT 6")->fetchAll();
$fbs = $q("SELECT f.*, c.name cname FROM feedback f LEFT JOIN customers c ON c.id = f.customer_id ORDER BY f.id DESC LIMIT 4")->fetchAll();

admin_header($pdo, 'Dashboard', 'dashboard', 'Welcome back, ' . ($_SESSION['admin_name'] ?? 'Admin') . ' — here is how the restaurant is doing today.',
    '<a class="btn btn-primary btn-sm" href="kitchen.php">👨‍🍳 Open kitchen</a><a class="btn btn-outline btn-sm" href="orders.php">All orders</a>');
?>
<div class="kpi-grid">
    <div class="card glass kpi"><div class="ic">💰</div><div><small>Today's sales</small><strong><?= money($today['rev']) ?></strong><em><?= $delta === null ? 'No sales yesterday' : ($delta >= 0 ? '▲ ' : '▼ ') . abs($delta) . '% vs yesterday' ?></em></div></div>
    <div class="card glass kpi"><div class="ic">🧾</div><div><small>Orders today</small><strong><?= (int) $today['n'] ?></strong><em><?= $kpi['active'] ?> in progress now</em></div></div>
    <div class="card glass kpi"><div class="ic">✅</div><div><small>Money collected today</small><strong><?= money($kpi['collected']) ?></strong><em><?= $n['payments'] ?> payment(s) to verify</em></div></div>
    <div class="card glass kpi"><div class="ic">🛒</div><div><small>Avg order value (30d)</small><strong><?= money($kpi['avg']) ?></strong><em><?= $kpi['customers'] ?> registered customers</em></div></div>
    <div class="card glass kpi"><div class="ic">📦</div><div><small>Low / out of stock</small><strong><?= $n['stock'] ?></strong><em><?= $kpi['items'] ?> dishes on the menu</em></div></div>
    <div class="card glass kpi"><div class="ic">⭐</div><div><small>Guest rating</small><strong><?= $kpi['rating'] ? number_format($kpi['rating'], 1) . ' / 5' : '—' ?></strong><em><?= $n['feedback'] ?> new review(s)</em></div></div>
    <div class="card glass kpi"><div class="ic">⏱️</div><div><small>Avg kitchen time (14d)</small><strong><?= $prep !== null && $prep !== false ? round((float) $prep) . ' min' : '—' ?></strong><em>placed → ready</em></div></div>
    <div class="card glass kpi"><div class="ic">❌</div><div><small>Cancel rate (30d)</small><strong><?= number_format($cancelRate, 1) ?>%</strong><em><?= $unpaidOpen ?> served/ready but unpaid</em></div></div>
    <a class="card glass kpi" href="requests.php" style="text-decoration:none;color:inherit"><div class="ic">🛎️</div><div><small>Open service requests</small><strong><?= $n['requests'] ?></strong><em>waiter · bill · water</em></div></a>
    <a class="card glass kpi" href="reservations.php?tab=today" style="text-decoration:none;color:inherit"><div class="ic">📅</div><div><small>Reservations today</small><strong><?= $todayRes ?></strong><em><?= $n['reserve'] ?> waiting for confirmation</em></div></a>
</div>

<div class="panel-grid pg-2">
    <div class="card glass panel"><h3>Revenue — last 7 days <a href="analytics.php">Full analytics →</a></h3><div class="chart-box"><canvas id="c-rev"></canvas></div></div>
    <div class="card glass panel"><h3>Orders by status (30 days)</h3><div class="chart-box"><canvas id="c-status"></canvas></div></div>
</div>
<div class="panel-grid pg-eq">
    <div class="card glass panel"><h3>Best sellers</h3><div class="chart-box sm"><canvas id="c-top"></canvas></div></div>
    <div class="card glass panel"><h3>Sales by cuisine</h3><div class="chart-box sm"><canvas id="c-cat"></canvas></div></div>
</div>

<div class="panel-grid pg-2">
    <div class="card glass panel"><h3>Latest orders <a href="orders.php">View all →</a></h3>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Where</th><th>Total</th><th>Status</th><th>Payment</th></tr></thead><tbody>
        <?php foreach ($recent as $o): ?>
            <tr><td><a href="order-view.php?id=<?= $o['id'] ?>" style="color:var(--purple-3);font-weight:600"><?= e($o['order_code']) ?></a><div class="sub"><?= date('d M, h:i A', strtotime($o['created_at'])) ?></div></td>
                <td><?= e($o['cname'] ?: 'Guest') ?></td><td><?= $o['order_type'] === 'dine_in' ? '🪑 T' . (int) $o['table_no'] : '🛍️ Takeaway' ?></td>
                <td><b><?= money($o['total_amount']) ?></b></td><td><?= status_badge($o['status']) ?></td><td><?= pay_badge($o['payment_status']) ?></td></tr>
        <?php endforeach; if (!$recent): ?><tr><td colspan="6" class="muted center">No orders yet — place one from the customer site.</td></tr><?php endif; ?>
        </tbody></table></div></div>
    <div>
        <div class="card glass panel"><h3>⚠️ Stock alerts <a href="inventory.php">Inventory →</a></h3>
            <?php foreach ($low as $l): ?><div class="sum-line"><span><?= e($l['name']) ?></span><span class="st-badge" style="--c:<?= $l['stock_qty'] <= 0 ? '#ef4444' : '#f59e0b' ?>"><?= (int) $l['stock_qty'] ?> left</span></div><?php endforeach; if (!$low): ?><p class="muted">All dishes are well stocked. 🎉</p><?php endif; ?></div>
        <div class="card glass panel" style="margin-top:18px;"><h3>🕵️ Live customer activity <a href="activity.php">All →</a></h3>
            <?php foreach ($pdo->query("SELECT * FROM customer_activity WHERE action <> 'page_view' ORDER BY id DESC LIMIT 7")->fetchAll() as $__a): [$__l, $__i, $__c] = activity_meta($__a['action']); ?>
            <div style="margin-bottom:9px;font-size:.88rem"><span class="st-badge" style="--c:<?= $__c ?>"><?= $__i ?> <?= e($__l) ?></span> <b><?= e($__a['customer_name'] ?: 'Guest') ?></b><div class="sub"><?= e($__a['detail']) ?> · <?= date('h:i A', strtotime($__a['created_at'])) ?></div></div>
            <?php endforeach; ?>
        </div>
        <div class="card glass panel" style="margin-top:18px;"><h3>Latest feedback <a href="feedback.php">All →</a></h3>
            <?php foreach ($fbs as $f): ?><div style="margin-bottom:12px;"><span style="color:#fbbf24"><?= str_repeat('★', (int) $f['rating']) . str_repeat('☆', 5 - (int) $f['rating']) ?></span> <b><?= e($f['cname'] ?: 'Guest') ?></b><div class="muted"><?= e(mb_strimwidth((string) $f['comment'], 0, 90, '…')) ?></div></div><?php endforeach; if (!$fbs): ?><p class="muted">No reviews yet.</p><?php endif; ?></div>
    </div>
</div>
<?php admin_footer('<script src="../assets/vendor/chart.umd.min.js"></script><script src="../assets/js/admin-charts.js"></script><script>
SMChart.line("c-rev", ' . json_encode($days) . ', ' . json_encode($rev) . ', "Revenue", "₹");
SMChart.donut("c-status", ' . json_encode(array_map(fn($r) => status_label($r['status']), $status)) . ', ' . json_encode(array_map(fn($r) => (int) $r['c'], $status)) . ');
SMChart.hbar("c-top", ' . json_encode(array_column($top, 'n')) . ', ' . json_encode(array_map('intval', array_column($top, 'q'))) . ', "Sold");
SMChart.donut("c-cat", ' . json_encode(array_column($cat, 'name')) . ', ' . json_encode(array_map('floatval', array_column($cat, 'r'))) . ');
</script>'); ?>
