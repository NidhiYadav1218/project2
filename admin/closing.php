<?php
require_once __DIR__ . '/_init.php'; admin_require();
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$s = fn($sql) => (function () use ($pdo, $sql, $date) { $x = $pdo->prepare($sql); $x->execute([$date]); return $x->fetchAll(); })();
$byPay = $s("SELECT payment_method m, COUNT(*) n, SUM(total_amount) t FROM orders WHERE payment_status = 'paid' AND status <> 'cancelled' AND DATE(created_at) = ? GROUP BY payment_method");
$tot = $s("SELECT COUNT(*) n, COALESCE(SUM(subtotal - discount_amount - points_discount),0) net, COALESCE(SUM(tax_amount),0) gst, COALESCE(SUM(service_charge),0) sc, COALESCE(SUM(tip_amount),0) tip, COALESCE(SUM(total_amount),0) tot, COALESCE(SUM(discount_amount),0) cp, COALESCE(SUM(points_discount),0) pd FROM orders WHERE payment_status = 'paid' AND status <> 'cancelled' AND DATE(created_at) = ?")[0];
$canc = $s("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(payment_status = 'refunded'),0) refunds, COALESCE(SUM(CASE WHEN payment_status = 'refunded' THEN total_amount END),0) refundAmt FROM orders WHERE status = 'cancelled' AND DATE(created_at) = ?")[0];
$open = $s("SELECT order_code, status, payment_status, total_amount, table_no FROM orders WHERE status NOT IN ('completed','cancelled') AND DATE(created_at) = ? ORDER BY id");
$unpaid = $s("SELECT order_code, total_amount, status FROM orders WHERE payment_status NOT IN ('paid','refunded') AND status <> 'cancelled' AND DATE(created_at) = ? ORDER BY id");
$cash = 0; foreach ($byPay as $r) if ($r['m'] === 'cash') $cash = (float) $r['t'];
$m = fn($v) => '₹' . number_format((float) $v, 2);
admin_header($pdo, 'Daily closing report', 'closing', 'End-of-day summary for the cash drawer and the books. Print it or save as PDF.', '<button class="btn btn-primary btn-sm" onclick="window.print()">🖨 Print</button>');
?>
<form class="toolbar no-print" method="get"><input type="date" class="glass-input" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>"><button class="btn btn-primary btn-sm">Show</button></form>
<div class="card glass panel closing-sheet">
  <h2 style="margin-bottom:2px"><?= e(setting($pdo, 'restaurant_name', 'Smart Menu')) ?> — Closing report</h2>
  <p class="muted"><?= date('l, d F Y', strtotime($date)) ?> · printed <?= date('d M Y, h:i A') ?> by <?= e($_SESSION['admin_name'] ?? '') ?></p><hr class="hr">
  <div class="sum-line"><span>Paid orders</span><span><b><?= (int) $tot['n'] ?></b></span></div>
  <div class="sum-line"><span>Net sales (before GST)</span><span><?= $m($tot['net']) ?></span></div>
  <div class="sum-line"><span>CGST</span><span><?= $m($tot['gst'] / 2) ?></span></div>
  <div class="sum-line"><span>SGST</span><span><?= $m($tot['gst'] / 2) ?></span></div>
  <div class="sum-line"><span>Service charge</span><span><?= $m($tot['sc']) ?></span></div>
  <div class="sum-line"><span>Tips</span><span><?= $m($tot['tip']) ?></span></div>
  <div class="sum-line total"><span>Total collected</span><span><?= $m($tot['tot']) ?></span></div>
  <p class="muted" style="margin-top:8px">Discounts given today: coupons <?= $m($tot['cp']) ?> · loyalty points <?= $m($tot['pd']) ?></p><hr class="hr">
  <h4>By payment method</h4>
  <?php foreach ($byPay as $r): ?><div class="sum-line"><span><?= e(strtoupper($r['m'])) ?> <small class="muted">(<?= (int) $r['n'] ?> orders)</small></span><span><?= $m($r['t']) ?></span></div><?php endforeach; if (!$byPay) echo '<p class="muted">No payments.</p>'; ?>
  <div class="closing-cash">💵 Cash that should be in the drawer: <b><?= $m($cash) ?></b> <span class="muted">(plus your opening float)</span></div><hr class="hr">
  <h4>Cancelled orders</h4>
  <div class="sum-line"><span>Cancelled</span><span><?= (int) $canc['n'] ?> orders (<?= $m($canc['t']) ?>)</span></div>
  <div class="sum-line"><span>Refunds to return</span><span><?= (int) $canc['refunds'] ?> orders (<?= $m($canc['refundAmt']) ?>)</span></div><hr class="hr">
  <h4>⚠️ Still open</h4>
  <?php foreach ($open as $r): ?><div class="sum-line"><span><?= e($r['order_code']) ?> · <?= e($r['status']) ?><?= $r['table_no'] ? ' · Table ' . (int) $r['table_no'] : '' ?></span><span><?= $m($r['total_amount']) ?> (<?= e($r['payment_status']) ?>)</span></div><?php endforeach; if (!$open) echo '<p class="muted">All orders are closed ✅</p>'; ?>
  <?php if ($unpaid): ?><h4 style="margin-top:14px">Not paid</h4><?php foreach ($unpaid as $r): ?><div class="sum-line"><span><?= e($r['order_code']) ?> · <?= e($r['status']) ?></span><span><?= $m($r['total_amount']) ?></span></div><?php endforeach; endif; ?>
</div>
<?php admin_footer(); ?>
