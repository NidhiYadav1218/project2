<?php
require_once __DIR__ . '/_init.php'; admin_require();
$today = date('Y-m-d');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : $today;
if ($to < $from) [$from, $to] = [$to, $from];
$P = [$from, $to];
// "sales" = orders that were actually paid and not cancelled
$base = "FROM orders o WHERE o.payment_status = 'paid' AND o.status <> 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?";
$q = function (string $sql, array $p = null) use ($pdo, $P) { $s = $pdo->prepare($sql); $s->execute($p ?? $P); return $s; };

if (($_GET['export'] ?? '') === 'gst' || ($_GET['export'] ?? '') === 'orders') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $_GET['export'] . "-$from-to-$to.csv\"");
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    if ($_GET['export'] === 'gst') {
        fputcsv($o, ['Date', 'Orders', 'Taxable value', 'CGST', 'SGST', 'Total GST', 'Service charge', 'Tips', 'Invoice total']);
        foreach ($q("SELECT DATE(o.created_at) d, COUNT(*) n, SUM(o.subtotal - o.discount_amount - o.points_discount) tv, SUM(o.tax_amount) tax, SUM(o.service_charge) sc, SUM(o.tip_amount) tip, SUM(o.total_amount) tot $base GROUP BY d ORDER BY d")->fetchAll() as $r)
            fputcsv($o, [$r['d'], $r['n'], round($r['tv'], 2), round($r['tax'] / 2, 2), round($r['tax'] / 2, 2), round($r['tax'], 2), round($r['sc'], 2), round($r['tip'], 2), round($r['tot'], 2)]);
    } else {
        fputcsv($o, ['Order', 'Date', 'Type', 'Table', 'Payment', 'Subtotal', 'Discount', 'Points discount', 'GST', 'Service', 'Tip', 'Total']);
        foreach ($q("SELECT o.* $base ORDER BY o.id")->fetchAll() as $r) fputcsv($o, [$r['order_code'], $r['created_at'], $r['order_type'], $r['table_no'], $r['payment_method'], $r['subtotal'], $r['discount_amount'], $r['points_discount'], $r['tax_amount'], $r['service_charge'], $r['tip_amount'], $r['total_amount']]);
    }
    exit;
}

$k = $q("SELECT COUNT(*) n, COALESCE(SUM(o.subtotal - o.discount_amount - o.points_discount),0) net, COALESCE(SUM(o.tax_amount),0) gst, COALESCE(SUM(o.service_charge),0) sc, COALESCE(SUM(o.tip_amount),0) tip, COALESCE(SUM(o.total_amount),0) tot, COALESCE(SUM(o.discount_amount + o.points_discount),0) disc $base")->fetch();
$aov = $k['n'] ? $k['tot'] / $k['n'] : 0;
$gstRows = $q("SELECT DATE(o.created_at) d, COUNT(*) n, SUM(o.subtotal - o.discount_amount - o.points_discount) tv, SUM(o.tax_amount) tax, SUM(o.total_amount) tot $base GROUP BY d ORDER BY d DESC LIMIT 40")->fetchAll();
$pay = $q("SELECT o.payment_method m, COUNT(*) n, SUM(o.total_amount) t $base GROUP BY o.payment_method ORDER BY t DESC")->fetchAll();
$hours = array_fill(0, 24, 0); foreach ($q("SELECT HOUR(o.created_at) h, COUNT(*) n $base GROUP BY h")->fetchAll() as $r) $hours[(int) $r['h']] = (int) $r['n'];
$days = array_fill(1, 7, 0); foreach ($q("SELECT DAYOFWEEK(o.created_at) d, COUNT(*) n $base GROUP BY d")->fetchAll() as $r) $days[(int) $r['d']] = (int) $r['n'];
$cats = $q("SELECT COALESCE(c.name, 'Combos') cat, SUM(oi.quantity) qty, SUM(oi.quantity * oi.price) rev FROM order_items oi JOIN orders o ON o.id = oi.order_id LEFT JOIN menu_items m ON m.id = oi.menu_item_id LEFT JOIN categories c ON c.id = m.category_id
           WHERE o.payment_status = 'paid' AND o.status <> 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY cat ORDER BY rev DESC")->fetchAll();
$top = $q("SELECT c.name, c.mobile, COUNT(*) n, SUM(o.total_amount) t FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.payment_status = 'paid' AND o.status <> 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.customer_id ORDER BY t DESC LIMIT 8")->fetchAll();
$canc = $q("SELECT COUNT(*) n, COALESCE(SUM(o.total_amount),0) amt, SUM(o.payment_status = 'refunded') refunded FROM orders o WHERE o.status = 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?")->fetch();
$allOrders = (int) $q("SELECT COUNT(*) FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?")->fetchColumn();
$cancRate = $allOrders ? round($canc['n'] * 100 / $allOrders, 1) : 0;
$maxH = max(1, max($hours)); $maxD = max(1, max($days)); $dn = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
$m = fn($v) => '₹' . number_format((float) $v, 0);
$qs = fn($f, $t) => '?from=' . $f . '&to=' . $t;
admin_header($pdo, 'Reports & GST', 'reports', 'Sales, GST (CGST / SGST), payment mix, busy hours and best customers for any date range.');
?>
<form class="toolbar" method="get">
  <input type="date" class="glass-input" name="from" value="<?= e($from) ?>" max="<?= $today ?>"> <span class="muted">to</span> <input type="date" class="glass-input" name="to" value="<?= e($to) ?>" max="<?= $today ?>">
  <button class="btn btn-primary btn-sm">Show</button>
  <a class="btn btn-outline btn-sm" href="<?= $qs($today, $today) ?>">Today</a>
  <a class="btn btn-outline btn-sm" href="<?= $qs(date('Y-m-d', strtotime('-6 days')), $today) ?>">Last 7 days</a>
  <a class="btn btn-outline btn-sm" href="<?= $qs(date('Y-m-01'), $today) ?>">This month</a>
  <a class="btn btn-outline btn-sm" href="<?= $qs(date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last month'))) ?>">Last month</a>
  <span style="flex:1"></span>
  <a class="btn btn-outline btn-sm" href="<?= $qs($from, $to) ?>&export=gst">⬇ GST CSV</a>
  <a class="btn btn-outline btn-sm" href="<?= $qs($from, $to) ?>&export=orders">⬇ Orders CSV</a>
</form>
<p class="muted" style="margin:-4px 0 14px">Counts paid orders only (cancelled orders are left out). Range: <?= date('d M Y', strtotime($from)) ?> – <?= date('d M Y', strtotime($to)) ?>.</p>
<div class="kpi-grid">
  <div class="card glass kpi"><div class="ic">🧾</div><div><small>Paid orders</small><strong><?= (int) $k['n'] ?></strong></div></div>
  <div class="card glass kpi"><div class="ic">💰</div><div><small>Net sales (before GST)</small><strong><?= $m($k['net']) ?></strong></div></div>
  <div class="card glass kpi"><div class="ic">🏛️</div><div><small>GST collected</small><strong><?= $m($k['gst']) ?></strong><em>CGST <?= $m($k['gst'] / 2) ?> · SGST <?= $m($k['gst'] / 2) ?></em></div></div>
  <div class="card glass kpi"><div class="ic">💳</div><div><small>Total billed</small><strong><?= $m($k['tot']) ?></strong><em>Avg order <?= $m($aov) ?></em></div></div>
  <div class="card glass kpi"><div class="ic">💝</div><div><small>Tips</small><strong><?= $m($k['tip']) ?></strong><em>Service <?= $m($k['sc']) ?></em></div></div>
  <div class="card glass kpi"><div class="ic">🏷️</div><div><small>Discounts given</small><strong><?= $m($k['disc']) ?></strong><em>coupons + points</em></div></div>
  <div class="card glass kpi"><div class="ic">❌</div><div><small>Cancelled</small><strong><?= (int) $canc['n'] ?></strong><em><?= $cancRate ?>% of orders · refunds due <?= (int) $canc['refunded'] ?></em></div></div>
</div>
<div class="panel-grid pg-eq">
  <div class="card glass panel"><h3>GST summary by day</h3><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Date</th><th>Orders</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>Total</th></tr></thead><tbody>
  <?php foreach ($gstRows as $r): ?><tr><td><?= date('d M', strtotime($r['d'])) ?></td><td><?= (int) $r['n'] ?></td><td><?= $m($r['tv']) ?></td><td><?= number_format($r['tax'] / 2, 2) ?></td><td><?= number_format($r['tax'] / 2, 2) ?></td><td><b><?= $m($r['tot']) ?></b></td></tr><?php endforeach; if (!$gstRows): ?><tr><td colspan="6" class="muted center" style="padding:20px">No paid orders in this range.</td></tr><?php endif; ?></tbody></table></div></div>
  <div class="card glass panel"><h3>Payment methods</h3>
  <?php foreach ($pay as $r): $pct = $k['tot'] ? round($r['t'] * 100 / $k['tot']) : 0; ?><div class="bar-row"><span><?= e(strtoupper($r['m'])) ?></span><i><b style="width:<?= $pct ?>%"></b></i><span><?= $m($r['t']) ?> <small>(<?= (int) $r['n'] ?>)</small></span></div><?php endforeach; if (!$pay) echo '<p class="muted">No data.</p>'; ?>
  <h3 style="margin-top:22px">Sales by cuisine</h3>
  <?php $mx = max(1, ...array_map(fn($r) => (float) $r['rev'], $cats ?: [['rev' => 1]])); foreach ($cats as $r): ?><div class="bar-row"><span><?= e($r['cat']) ?></span><i><b style="width:<?= round($r['rev'] * 100 / $mx) ?>%"></b></i><span><?= $m($r['rev']) ?> <small>(<?= (int) $r['qty'] ?>)</small></span></div><?php endforeach; if (!$cats) echo '<p class="muted">No data.</p>'; ?></div>
</div>
<div class="panel-grid pg-eq">
  <div class="card glass panel"><h3>Busy hours <small class="muted">orders per hour of the day</small></h3><div class="hours"><?php for ($h = 0; $h < 24; $h++): ?><div title="<?= date('g A', strtotime("$h:00")) ?>: <?= $hours[$h] ?> orders"><b style="height:<?= round($hours[$h] * 100 / $maxH) ?>%"></b><span><?= $h % 3 === 0 ? $h : '' ?></span></div><?php endfor; ?></div></div>
  <div class="card glass panel"><h3>Busy days</h3><div class="hours days"><?php for ($d = 1; $d <= 7; $d++): ?><div title="<?= $dn[$d] ?>: <?= $days[$d] ?> orders"><b style="height:<?= round($days[$d] * 100 / $maxD) ?>%"></b><span><?= $dn[$d] ?></span></div><?php endfor; ?></div></div>
</div>
<div class="card glass panel"><h3>Best customers <small class="muted">by money spent</small></h3><div class="tbl-wrap"><table class="tbl"><thead><tr><th>#</th><th>Customer</th><th>Orders</th><th>Spent</th></tr></thead><tbody>
<?php foreach ($top as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><b><?= e($r['name']) ?></b><div class="sub"><?= e($r['mobile']) ?></div></td><td><?= (int) $r['n'] ?></td><td><b><?= $m($r['t']) ?></b></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="4" class="muted center" style="padding:20px">No data.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_footer(); ?>
