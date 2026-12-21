<?php
/** admin/kot.php?id=ORDER_ID — Kitchen Order Ticket, sized for an 80 mm receipt printer (also fine on A4). */
require_once __DIR__ . '/_init.php'; admin_require();
$st = $pdo->prepare("SELECT o.*, c.name cname FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ?"); $st->execute([(int) ($_GET['id'] ?? 0)]); $o = $st->fetch();
if (!$o) { http_response_code(404); die('Order not found'); }
$it = $pdo->prepare("SELECT item_name, quantity FROM order_items WHERE order_id = ?"); $it->execute([$o['id']]); $items = $it->fetchAll();
admin_log($pdo, 'kot_print', $o['order_code']);
?><!DOCTYPE html><html><head><meta charset="utf-8"><title>KOT <?= e($o['order_code']) ?></title>
<style>body{font-family:'Courier New',monospace;margin:0;padding:10px;width:76mm;color:#000;background:#fff}h1{font-size:18px;text-align:center;margin:0}.c{text-align:center}.big{font-size:22px;font-weight:bold;text-align:center;margin:6px 0}hr{border:0;border-top:1px dashed #000}.row{display:flex;gap:8px;font-size:16px;margin:4px 0}.q{font-weight:bold;min-width:34px}.note{border:1px solid #000;padding:5px;margin-top:8px;font-size:14px}@media screen{body{margin:20px auto;border:1px solid #ccc}.no-print{text-align:center;margin-bottom:10px}}@media print{.no-print{display:none}}</style></head><body>
<div class="no-print"><button onclick="window.print()">🖨 Print</button></div>
<h1>KITCHEN ORDER</h1><div class="c"><?= e(setting($pdo, 'restaurant_name', 'Smart Menu')) ?></div><hr>
<div class="big"><?= $o['order_type'] === 'dine_in' ? 'TABLE ' . (int) $o['table_no'] : 'TAKEAWAY' ?></div>
<div class="c"><?= e($o['order_code']) ?> · <?= date('d M h:i A', strtotime($o['created_at'])) ?></div><hr>
<?php foreach ($items as $i): ?><div class="row"><span class="q"><?= (int) $i['quantity'] ?> ×</span><span><?= e($i['item_name']) ?></span></div><?php endforeach; ?>
<?php if ($o['customer_note']): ?><div class="note"><b>NOTE:</b> <?= e($o['customer_note']) ?></div><?php endif; ?><hr>
<div class="c">Payment: <?= e(strtoupper($o['payment_method'])) ?> · <?= e($o['payment_status']) ?></div>
<script>if (location.hash === '#print') window.print();</script></body></html>
