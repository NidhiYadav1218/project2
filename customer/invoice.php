<?php
require_once "../config/database.php";
$code = trim($_GET['code'] ?? '');
$st = $pdo->prepare("SELECT o.*, c.name AS cname, c.mobile FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.order_code = ?"); $st->execute([$code]);
$o = $st->fetch();
if (!$o) { http_response_code(404); die('Invoice not found'); }
$items = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?"); $items->execute([$o['id']]); $items = $items->fetchAll();
$pay = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1"); $pay->execute([$o['id']]); $pay = $pay->fetch();
$rn = setting($pdo, 'restaurant_name', 'Smart Menu');
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Invoice <?= e($code) ?></title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">
<style>
body{font-family:'Segoe UI',Arial,sans-serif;background:#eee;margin:0;padding:24px;color:#1a1625}
.bill{max-width:420px;margin:0 auto;background:#fff;padding:26px;border-radius:14px;box-shadow:0 10px 40px rgba(0,0,0,.15);position:relative}
h1{margin:0;text-align:center;font-size:1.4rem}.c{text-align:center;color:#666;font-size:.82rem;line-height:1.5}
hr{border:0;border-top:1px dashed #bbb;margin:14px 0}table{width:100%;border-collapse:collapse;font-size:.9rem}td{padding:4px 0}td:last-child,th:last-child{text-align:right}
th{text-align:left;font-size:.75rem;color:#777;padding-bottom:6px}.t td{font-weight:800;font-size:1.05rem;padding-top:8px}
.stamp.no{border-color:#dc2626;color:#dc2626}.stamp.wait{border-color:#d97706;color:#d97706}.btns a{display:inline-block;padding:10px 22px;border-radius:10px;background:#e5e7eb;color:#111;font-weight:600;text-decoration:none;margin-right:8px}.stamp{position:absolute;right:20px;top:110px;border:3px solid #16a34a;color:#16a34a;padding:4px 12px;border-radius:8px;font-weight:800;transform:rotate(-12deg);opacity:.8}
.btns{max-width:420px;margin:14px auto;text-align:center}button{padding:10px 22px;border:0;border-radius:10px;background:#7c3aed;color:#fff;font-weight:600;cursor:pointer}
@media print{body{background:#fff;padding:0}.bill{box-shadow:none}.btns{display:none}}
</style></head><body>
<div class="bill">
  <h1><?= e($rn) ?></h1>
  <div class="c"><?= e(setting($pdo, 'address', '')) ?><br><?= e(setting($pdo, 'phone', '')) ?></div>
  <?php if ($o['payment_status'] === 'paid'): ?><div class="stamp">PAID</div><?php elseif ($o['payment_status'] === 'verifying'): ?><div class="stamp wait">VERIFYING</div><?php elseif ($o['payment_status'] === 'refunded'): ?><div class="stamp no">REFUNDED</div><?php else: ?><div class="stamp no"><?= $o['payment_status'] === 'failed' ? 'PAYMENT FAILED' : 'UNPAID' ?></div><?php endif; ?>
  <hr>
  <table>
    <tr><td>Invoice</td><td><?= e($code) ?></td></tr>
    <tr><td>Date</td><td><?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></td></tr>
    <tr><td>Customer</td><td><?= e($o['cname'] ?: 'Guest') ?></td></tr>
    <tr><td>Type</td><td><?= $o['order_type'] === 'dine_in' ? 'Dine-in · Table ' . (int) $o['table_no'] : 'Takeaway' ?></td></tr>
  </table>
  <hr>
  <table><tr><th>Item</th><th>Qty</th><th>Amount</th></tr>
  <?php foreach ($items as $it): ?><tr><td><?= e($it['item_name']) ?></td><td><?= (int) $it['quantity'] ?></td><td><?= money2($it['price'] * $it['quantity']) ?></td></tr><?php endforeach; ?>
  </table>
  <hr>
  <table>
    <tr><td>Subtotal</td><td><?= money2($o['subtotal'] ?: $o['total_amount']) ?></td></tr>
    <?php if ($o['discount_amount'] > 0): ?><tr><td>Discount</td><td>− <?= money2($o['discount_amount']) ?></td></tr><?php endif; ?>
    <?php if ($o['tax_amount'] > 0): ?><tr><td>GST (<?= e(setting($pdo, 'tax_percent', 5)) ?>%)</td><td><?= money2($o['tax_amount']) ?></td></tr><?php endif; ?>
    <?php if ($o['service_charge'] > 0): ?><tr><td>Service charge</td><td><?= money2($o['service_charge']) ?></td></tr><?php endif; ?>
    <tr class="t"><td>TOTAL</td><td><?= money2($o['total_amount']) ?></td></tr>
  </table>
  <hr>
  <div class="c">Payment: <b><?= strtoupper(e($o['payment_method'])) ?></b> · <?= e(pay_human($o, $pay ?: [])[1]) ?><?= $pay && $pay['txn_ref'] ? '<br>Ref: ' . e($pay['txn_ref']) : '' ?><br><br>Thank you for dining with us!</div>
</div>
<div class="btns"><a href="track.php?code=<?= urlencode($code) ?>" onclick="if(history.length>1){history.back();return false;}">← Back</a><a href="dashboard.php">🏠 Home</a><button onclick="window.print()">🖨 Print / Save as PDF</button></div>
</body></html>
