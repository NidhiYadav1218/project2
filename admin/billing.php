<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0); $act = $_POST['act'] ?? '';
    $o = $pdo->prepare("SELECT * FROM orders WHERE id = ?"); $o->execute([$id]); $o = $o->fetch();
    if ($o) {
        $by = 'admin:' . ($_SESSION['admin_name'] ?? '');
        if ($act === 'paid' && $o['payment_status'] !== 'paid') {
            $m = in_array($_POST['method'] ?? '', ['cash', 'card', 'upi'], true) ? $_POST['method'] : $o['payment_method'];
            payment_mark_paid($pdo, $o, $m, null, $by, 'confirmed by staff');
            admin_log($pdo, 'payment_paid', $o['order_code']); flash('ok', 'Payment recorded for ' . $o['order_code'] . '.');
        } elseif ($act === 'reject') {
            payment_mark_failed($pdo, $o, 'The restaurant could not find this UPI payment', $by, 'upi');
            admin_log($pdo, 'payment_reject', $o['order_code']); flash('ok', 'UPI payment rejected for ' . $o['order_code'] . '.');
        }
    }
    header('Location: billing.php'); exit;
}
$verify = $pdo->query("SELECT o.*, p.txn_ref, c.name cname FROM orders o JOIN payments p ON p.order_id = o.id LEFT JOIN customers c ON c.id = o.customer_id WHERE o.payment_status = 'verifying' AND o.status <> 'cancelled' ORDER BY o.id")->fetchAll();
$due = $pdo->query("SELECT o.*, c.name cname FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.payment_status IN ('unpaid','failed') AND o.status NOT IN ('cancelled') ORDER BY o.id")->fetchAll();
$paid = $pdo->query("SELECT o.*, p.txn_ref, p.paid_at, c.name cname FROM orders o JOIN payments p ON p.order_id = o.id LEFT JOIN customers c ON c.id = o.customer_id WHERE o.payment_status = 'paid' ORDER BY p.paid_at DESC LIMIT 12")->fetchAll();
$day = $pdo->query("SELECT method, COALESCE(SUM(amount),0) t, COUNT(*) c FROM payments WHERE status='paid' AND DATE(paid_at) = CURDATE() GROUP BY method")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
admin_header($pdo, 'Billing & payments', 'billing', 'Verify UPI payments, take cash/card at the counter and print bills.');
?>
<div class="kpi-grid">
<?php foreach (['upi' => ['📱', 'UPI today'], 'cash' => ['💵', 'Cash today'], 'card' => ['💳', 'Card today']] as $k => [$ic, $lb]): ?>
    <div class="card glass kpi"><div class="ic"><?= $ic ?></div><div><small><?= $lb ?></small><strong><?= money($day[$k]['t'] ?? 0) ?></strong><em><?= (int) ($day[$k]['c'] ?? 0) ?> payment(s)</em></div></div>
<?php endforeach; ?>
    <div class="card glass kpi"><div class="ic">⏳</div><div><small>Waiting for payment</small><strong><?= count($due) + count($verify) ?></strong><em><?= money(array_sum(array_column($due, 'total_amount')) + array_sum(array_column($verify, 'total_amount'))) ?> pending</em></div></div>
</div>

<div class="card glass panel" style="margin-bottom:18px;"><h3>🔍 UPI payments to verify <span class="st-badge" style="--c:#3b82f6"><?= count($verify) ?></span></h3>
<p class="muted" style="margin-bottom:12px;">Match the amount and UTR with your bank / UPI app statement, then confirm.</p>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>UTR submitted</th><th></th></tr></thead><tbody>
<?php foreach ($verify as $o): ?><tr><td><a style="color:var(--purple-3);font-weight:600" href="order-view.php?id=<?= $o['id'] ?>"><?= e($o['order_code']) ?></a></td><td><?= e($o['cname'] ?: 'Guest') ?></td><td><b><?= money2($o['total_amount']) ?></b></td><td><code><?= e($o['txn_ref']) ?></code></td>
<td><div class="actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="act" value="paid"><input type="hidden" name="method" value="upi"><button class="btn btn-ok btn-sm">✔ Confirm</button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="act" value="reject"><button class="btn btn-danger btn-sm">✖ Reject</button></form></div></td></tr>
<?php endforeach; if (!$verify): ?><tr><td colspan="5" class="muted center">Nothing to verify.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="card glass panel" style="margin-bottom:18px;"><h3>💵 Unpaid orders (collect at counter)</h3>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Where</th><th>Status</th><th>Chosen</th><th>Amount</th><th></th></tr></thead><tbody>
<?php foreach ($due as $o): ?><tr><td><a style="color:var(--purple-3);font-weight:600" href="order-view.php?id=<?= $o['id'] ?>"><?= e($o['order_code']) ?></a><div class="sub"><?= e($o['cname'] ?: 'Guest') ?></div></td>
<td><?= $o['order_type'] === 'dine_in' ? '🪑 T' . (int) $o['table_no'] : '🛍️ Takeaway' ?></td><td><?= status_badge($o['status']) ?></td><td><?= strtoupper(e($o['payment_method'])) ?></td><td><b><?= money2($o['total_amount']) ?></b></td>
<td><form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="act" value="paid">
<select class="glass-input" name="method" style="width:auto;padding:7px 10px;"><?php foreach (['cash', 'card', 'upi'] as $m): ?><option value="<?= $m ?>" <?= $o['payment_method'] === $m ? 'selected' : '' ?>><?= ucfirst($m) ?></option><?php endforeach; ?></select><button class="btn btn-ok btn-sm">Mark paid</button>
<a class="btn btn-outline btn-sm" target="_blank" href="../customer/invoice.php?code=<?= urlencode($o['order_code']) ?>">🧾</a></form></td></tr>
<?php endforeach; if (!$due): ?><tr><td colspan="6" class="muted center">No unpaid orders. 🎉</td></tr><?php endif; ?></tbody></table></div></div>

<div class="card glass panel"><h3>Recent payments</h3>
<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Method</th><th>Reference</th><th>Paid at</th><th>Amount</th><th></th></tr></thead><tbody>
<?php foreach ($paid as $o): ?><tr><td><?= e($o['order_code']) ?></td><td><?= e($o['cname'] ?: 'Guest') ?></td><td><?= strtoupper(e($o['payment_method'])) ?></td><td><code><?= e($o['txn_ref'] ?: '—') ?></code></td><td><?= $o['paid_at'] ? date('d M, h:i A', strtotime($o['paid_at'])) : '' ?></td><td><b><?= money2($o['total_amount']) ?></b></td><td><a class="btn btn-outline btn-sm" target="_blank" href="../customer/invoice.php?code=<?= urlencode($o['order_code']) ?>">🧾 Bill</a></td></tr>
<?php endforeach; if (!$paid): ?><tr><td colspan="7" class="muted center">No payments yet.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_footer(); ?>
