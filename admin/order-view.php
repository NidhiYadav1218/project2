<?php
require_once __DIR__ . '/_init.php'; admin_require();
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT o.*, c.name cname, c.mobile, c.email FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ?"); $st->execute([$id]);
$o = $st->fetch();
if (!$o) { flash('err', 'Order not found.'); header('Location: orders.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? ''; $by = 'admin:' . ($_SESSION['admin_name'] ?? '');
    if ($act === 'cancel' && !in_array($o['status'], ['completed', 'cancelled'], true)) {
        order_set_status($pdo, $id, 'cancelled', $by, trim($_POST['reason'] ?? '') ?: 'Cancelled by restaurant');
        if ($o['payment_status'] === 'paid') { $pdo->prepare("UPDATE orders SET payment_status='refunded' WHERE id=?")->execute([$id]); $pdo->prepare("UPDATE payments SET status='refunded' WHERE order_id=?")->execute([$id]); }
        admin_log($pdo, 'order_cancel', $o['order_code']); flash('ok', 'Order cancelled and stock released.');
    } elseif ($act === 'mark_paid' && $o['payment_status'] !== 'paid') {
        $m = in_array($_POST['method'] ?? '', ['cash', 'card', 'upi'], true) ? $_POST['method'] : 'cash';
        payment_mark_paid($pdo, $o, $m, null, $by, 'confirmed by staff');
        admin_log($pdo, 'payment_paid', $o['order_code'] . ' ' . $m); flash('ok', 'Payment recorded.');
    } elseif ($act === 'reject_payment') {
        payment_mark_failed($pdo, $o, 'The restaurant could not verify this UPI payment', $by, 'upi');
        admin_log($pdo, 'payment_reject', $o['order_code']); flash('ok', 'Payment rejected — customer can try again.');
    } elseif ($act === 'eta') {
        $pdo->prepare("UPDATE orders SET eta_minutes = ? WHERE id = ?")->execute([max(5, min(180, (int) $_POST['eta'])), $id]); flash('ok', 'ETA updated.');
    }
    header('Location: order-view.php?id=' . $id); exit;
}
$items = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?"); $items->execute([$id]); $items = $items->fetchAll();
$log = $pdo->prepare("SELECT * FROM order_status_log WHERE order_id = ? ORDER BY id DESC"); $log->execute([$id]); $log = $log->fetchAll();
$pay = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1"); $pay->execute([$id]); $pay = $pay->fetch();
$next = ['placed' => 'confirmed', 'confirmed' => 'preparing', 'preparing' => 'ready', 'ready' => 'served', 'served' => 'completed'];
admin_header($pdo, 'Order ' . $o['order_code'], 'orders', date('d M Y, h:i A', strtotime($o['created_at'])) . ' · ' . ($o['order_type'] === 'dine_in' ? 'Table ' . (int) $o['table_no'] : 'Takeaway'),
    '<a class="btn btn-outline btn-sm" href="orders.php">← Orders</a><a class="btn btn-outline btn-sm" target="_blank" href="../customer/invoice.php?code=' . urlencode($o['order_code']) . '">🧾 Invoice</a><a class="btn btn-outline btn-sm" target="_blank" href="kot.php?id=' . (int) $o['id'] . '">🖨 KOT</a>');
?>
<div class="panel-grid pg-2">
  <div>
    <div class="card glass panel"><h3>Items <span><?= status_badge($o['status']) ?> <?= pay_badge($o['payment_status']) ?></span></h3>
        <?php foreach ($items as $it): ?><div class="sum-line"><span><?= (int) $it['quantity'] ?> × <?= e($it['item_name']) ?></span><span><?= money2($it['price'] * $it['quantity']) ?></span></div><?php endforeach; ?>
        <hr class="hr">
        <div class="sum-line"><span>Subtotal</span><span><?= money2($o['subtotal'] ?: $o['total_amount']) ?></span></div>
        <?php if ($o['discount_amount'] > 0): ?><div class="sum-line"><span>Discount <?= e($o['coupon_code']) ?></span><span>− <?= money2($o['discount_amount']) ?></span></div><?php endif; ?>
        <?php if ($o['tax_amount'] > 0): ?><div class="sum-line"><span>GST</span><span><?= money2($o['tax_amount']) ?></span></div><?php endif; ?>
        <?php if ($o['service_charge'] > 0): ?><div class="sum-line"><span>Service charge</span><span><?= money2($o['service_charge']) ?></span></div><?php endif; ?>
        <div class="sum-line total"><span>Total</span><span><?= money2($o['total_amount']) ?></span></div>
        <?php if ($o['customer_note']): ?><div class="alert alert-success" style="margin-top:14px;background:rgba(251,191,36,.14);border-color:rgba(251,191,36,.4);color:var(--text-main)">📝 Customer note: <?= e($o['customer_note']) ?></div><?php endif; ?>
    </div>
    <div class="card glass panel" style="margin-top:18px;"><h3>Timeline</h3><div class="tl">
        <?php foreach ($log as $l): ?><div class="tl-row"><span class="tl-dot"></span><div><b><?= e(status_label($l['status'])) ?></b> <span class="muted">· <?= e($l['note']) ?> · by <?= e($l['changed_by']) ?></span><div class="muted" style="font-size:.78rem"><?= date('d M, h:i:s A', strtotime($l['created_at'])) ?></div></div></div><?php endforeach; ?></div></div>
  </div>
  <div>
    <div class="card glass panel"><h3>Actions</h3>
        <?php if (isset($next[$o['status']])): ?><button class="btn btn-primary" style="width:100%;margin-bottom:10px;" onclick="setStatus('<?= $next[$o['status']] ?>')">Move to “<?= e(status_label($next[$o['status']])) ?>” →</button><?php endif; ?>
        <?php if (!in_array($o['status'], ['completed', 'cancelled'], true)): ?>
        <form method="post" data-confirm="Cancel this order? Stock will be released." style="display:flex;gap:8px;"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input class="glass-input" name="reason" placeholder="Reason (optional)"><button class="btn btn-danger btn-sm">Cancel</button></form>
        <form method="post" style="display:flex;gap:8px;margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="act" value="eta"><input class="glass-input" type="number" name="eta" min="5" max="180" value="<?= (int) $o['eta_minutes'] ?>"><button class="btn btn-outline btn-sm">Set ETA (min)</button></form>
        <?php endif; ?>
    </div>
    <div class="card glass panel" style="margin-top:18px;"><h3>Payment <?= pay_badge($o['payment_status']) ?></h3>
        <div class="sum-line"><span>Method</span><b><?= strtoupper(e($o['payment_method'])) ?><?= !empty($pay['card_last4']) ? ' · ' . e($pay['card_brand'] ?? '') . ' ••••' . e($pay['card_last4']) : '' ?></b></div>
        <?php if (!empty($pay['failure_reason']) && $o['payment_status'] === 'failed'): ?><div class="sum-line"><span>Failure</span><b style="color:#ef4444"><?= e($pay['failure_reason']) ?></b></div><?php endif; ?>
        <?php if (!empty($pay['attempts'])): ?><div class="sum-line"><span>Attempts</span><b><?= (int) $pay['attempts'] ?></b></div><?php endif; ?>
        <?php if ($pay && $pay['txn_ref']): ?><div class="sum-line"><span>UPI ref (UTR)</span><b><?= e($pay['txn_ref']) ?></b></div><?php endif; ?>
        <?php if ($pay && $pay['paid_at']): ?><div class="sum-line"><span>Paid at</span><span><?= date('d M, h:i A', strtotime($pay['paid_at'])) ?></span></div><?php endif; ?>
        <?php if ($o['payment_status'] === 'verifying'): ?>
            <div style="display:flex;gap:8px;margin-top:12px;">
              <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="mark_paid"><input type="hidden" name="method" value="upi"><button class="btn btn-ok btn-sm">✔ Confirm UPI received</button></form>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="reject_payment"><button class="btn btn-danger btn-sm">✖ Reject</button></form></div>
        <?php elseif (pay_needed($o['payment_status']) && $o['status'] !== 'cancelled'): ?>
            <form method="post" style="display:flex;gap:8px;margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="act" value="mark_paid">
              <select class="glass-input" name="method"><option value="cash">Cash</option><option value="card">Card</option><option value="upi">UPI</option></select><button class="btn btn-ok btn-sm">Mark as paid</button></form>
        <?php endif; ?>
    </div>
    <div class="card glass panel" style="margin-top:18px;"><h3>Customer</h3>
        <div class="sum-line"><span>Name</span><b><?= e($o['cname'] ?: 'Guest') ?></b></div><div class="sum-line"><span>Mobile</span><span><?= e($o['mobile'] ?? '—') ?></span></div><div class="sum-line"><span>Email</span><span><?= e($o['email'] ?? '—') ?></span></div>
    </div>
  </div>
</div>
<?php admin_footer('<script>async function setStatus(s){const d=await adminPost("api.php?a=status",{id:' . $id . ',status:s});if(d.ok)location.reload();else alert(d.msg);}</script>'); ?>
