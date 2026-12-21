<?php
require_once __DIR__ . '/_init.php'; admin_require();
$range = $_GET['r'] ?? '30';
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : null; $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : null;
if (!$from || !$to) { $n = in_array($range, ['7', '30', '90', '365'], true) ? (int) $range : 30; $from = date('Y-m-d', strtotime("-" . ($n - 1) . " day")); $to = date('Y-m-d'); }
$P = [$from, $to]; $base = "o.status <> 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?";
$q = function ($sql, $p = null) use ($pdo, $P) { $s = $pdo->prepare($sql); $s->execute($p ?? $P); return $s; };

if (($_GET['export'] ?? '') === 'orders') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="orders_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order', 'Date', 'Customer', 'Type', 'Table', 'Status', 'Payment', 'Method', 'Subtotal', 'Discount', 'GST', 'Service', 'Total']);
    foreach ($q("SELECT o.*, c.name cname FROM orders o LEFT JOIN customers c ON c.id=o.customer_id WHERE DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.id")->fetchAll() as $o)
        fputcsv($out, [$o['order_code'], $o['created_at'], $o['cname'] ?: 'Guest', $o['order_type'], $o['table_no'], $o['status'], $o['payment_status'], $o['payment_method'], $o['subtotal'], $o['discount_amount'], $o['tax_amount'], $o['service_charge'], $o['total_amount']]);
    exit;
}
$k = $q("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) rev, COALESCE(AVG(total_amount),0) avg, COALESCE(SUM(discount_amount),0) disc, COALESCE(SUM(tax_amount),0) tax FROM orders o WHERE $base")->fetch();
$cancel = (int) $q("SELECT COUNT(*) FROM orders o WHERE o.status='cancelled' AND DATE(o.created_at) BETWEEN ? AND ?")->fetchColumn();
$map = []; foreach ($q("SELECT DATE(o.created_at) d, SUM(o.total_amount) r FROM orders o WHERE $base GROUP BY d")->fetchAll() as $r) $map[$r['d']] = (float) $r['r'];
$labels = $vals = []; for ($t = strtotime($from); $t <= strtotime($to) && count($labels) < 400; $t += 86400) { $d = date('Y-m-d', $t); $labels[] = date('d M', $t); $vals[] = $map[$d] ?? 0; }
$hours = array_fill(0, 24, 0); foreach ($q("SELECT HOUR(o.created_at) h, COUNT(*) c FROM orders o WHERE $base GROUP BY h")->fetchAll() as $r) $hours[(int) $r['h']] = (int) $r['c'];
$cats = $q("SELECT c.name, SUM(oi.price*oi.quantity) r FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN menu_items m ON m.id=oi.menu_item_id JOIN categories c ON c.id=m.category_id WHERE $base GROUP BY c.id ORDER BY r DESC")->fetchAll();
$pm = $q("SELECT o.payment_method m, SUM(o.total_amount) t FROM orders o WHERE $base GROUP BY o.payment_method")->fetchAll();
$ot = $q("SELECT o.order_type m, COUNT(*) t FROM orders o WHERE $base GROUP BY o.order_type")->fetchAll();
$top = $q("SELECT COALESCE(m.name, oi.item_name) n, c.name cat, SUM(oi.quantity) q, SUM(oi.price*oi.quantity) r FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN menu_items m ON m.id=oi.menu_item_id LEFT JOIN categories c ON c.id=m.category_id WHERE $base GROUP BY COALESCE(m.name, oi.item_name), c.name ORDER BY q DESC LIMIT 10")->fetchAll();
$never = $pdo->query("SELECT m.name, c.name cat FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE c.status='active' AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.menu_item_id = m.id) ORDER BY RAND() LIMIT 8")->fetchAll();
$rat = $pdo->query("SELECT rating, COUNT(*) c FROM feedback WHERE status <> 'hidden' GROUP BY rating")->fetchAll(PDO::FETCH_KEY_PAIR);
$bestHour = array_search(max($hours), $hours);
admin_header($pdo, 'Analytics & reports', 'analytics', date('d M Y', strtotime($from)) . ' → ' . date('d M Y', strtotime($to)),
    '<a class="btn btn-outline btn-sm" href="?' . e(http_build_query(['from' => $from, 'to' => $to, 'export' => 'orders'])) . '">⬇ Export orders (CSV)</a><button class="btn btn-outline btn-sm" onclick="window.print()">🖨 Print report</button>');
?>
<form class="toolbar no-print" method="get">
    <?php foreach (['7' => '7 days', '30' => '30 days', '90' => '90 days', '365' => 'Year'] as $v => $l): ?><a class="btn <?= !isset($_GET['from']) && $range === (string) $v ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?r=<?= $v ?>"><?= $l ?></a><?php endforeach; ?>
    <span style="flex:1"></span><input class="glass-input" type="date" name="from" value="<?= e($from) ?>"><input class="glass-input" type="date" name="to" value="<?= e($to) ?>"><button class="btn btn-primary btn-sm">Apply</button>
</form>
<div class="kpi-grid">
    <div class="card glass kpi"><div class="ic">💰</div><div><small>Revenue</small><strong><?= money($k['rev']) ?></strong><em><?= (int) $k['n'] ?> orders</em></div></div>
    <div class="card glass kpi"><div class="ic">🧮</div><div><small>Average order</small><strong><?= money($k['avg']) ?></strong><em>GST collected <?= money($k['tax']) ?></em></div></div>
    <div class="card glass kpi"><div class="ic">🏷️</div><div><small>Discounts given</small><strong><?= money($k['disc']) ?></strong><em>via coupons</em></div></div>
    <div class="card glass kpi"><div class="ic">⏰</div><div><small>Peak hour</small><strong><?= max($hours) ? date('g A', strtotime("$bestHour:00")) : '—' ?></strong><em><?= $cancel ?> cancelled orders</em></div></div>
</div>
<div class="panel-grid pg-2">
    <div class="card glass panel"><h3>Revenue trend</h3><div class="chart-box"><canvas id="c1"></canvas></div></div>
    <div class="card glass panel"><h3>Sales by cuisine</h3><div class="chart-box"><canvas id="c2"></canvas></div></div>
</div>
<div class="panel-grid pg-3">
    <div class="card glass panel"><h3>Orders by hour</h3><div class="chart-box sm"><canvas id="c3"></canvas></div></div>
    <div class="card glass panel"><h3>Payment methods</h3><div class="chart-box sm"><canvas id="c4"></canvas></div></div>
    <div class="card glass panel"><h3>Dine-in vs takeaway</h3><div class="chart-box sm"><canvas id="c5"></canvas></div></div>
</div>
<div class="panel-grid pg-eq">
    <div class="card glass panel"><h3>🏆 Top 10 dishes</h3><div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>Dish</th><th>Sold</th><th>Revenue</th></tr></thead><tbody>
    <?php foreach ($top as $i => $t): ?><tr><td><?= $i + 1 ?></td><td><b><?= e($t['n']) ?></b><div class="sub"><?= e($t['cat']) ?></div></td><td><?= (int) $t['q'] ?></td><td><?= money($t['r']) ?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="4" class="muted center">No sales in this period.</td></tr><?php endif; ?></tbody></table></div></div>
    <div>
        <div class="card glass panel"><h3>⭐ Guest ratings</h3><?php $tot = array_sum($rat) ?: 1; for ($s = 5; $s >= 1; $s--): $c = (int) ($rat[$s] ?? 0); ?>
            <div style="display:flex;align-items:center;gap:10px;margin:6px 0;"><span style="width:28px"><?= $s ?> ★</span><div style="flex:1;height:10px;border-radius:8px;background:rgba(255,255,255,.1)"><div style="width:<?= round($c / $tot * 100) ?>%;height:100%;border-radius:8px;background:linear-gradient(90deg,var(--purple-2),var(--pink))"></div></div><span class="muted"><?= $c ?></span></div><?php endfor; ?></div>
        <div class="card glass panel" style="margin-top:18px;"><h3>💤 Never ordered (menu ideas)</h3><?php foreach ($never as $n): ?><span class="tag-pill" style="margin:3px;display:inline-block"><?= e($n['name']) ?></span><?php endforeach; if (!$never) echo '<p class="muted">Every dish has been ordered at least once.</p>'; ?></div>
    </div>
</div>
<?php admin_footer('<script src="../assets/vendor/chart.umd.min.js"></script><script src="../assets/js/admin-charts.js"></script><script>
SMChart.line("c1",' . json_encode($labels) . ',' . json_encode($vals) . ',"Revenue","₹");
SMChart.donut("c2",' . json_encode(array_column($cats, 'name')) . ',' . json_encode(array_map('floatval', array_column($cats, 'r'))) . ');
SMChart.bar("c3",' . json_encode(array_map(fn($h) => sprintf('%02d', $h), range(0, 23))) . ',' . json_encode(array_values($hours)) . ',"Orders");
SMChart.donut("c4",' . json_encode(array_map(fn($r) => strtoupper($r['m']), $pm)) . ',' . json_encode(array_map('floatval', array_column($pm, 't'))) . ');
SMChart.donut("c5",' . json_encode(array_map(fn($r) => $r['m'] === 'dine_in' ? 'Dine-in' : 'Takeaway', $ot)) . ',' . json_encode(array_map('intval', array_column($ot, 't'))) . ');
</script>'); ?>
