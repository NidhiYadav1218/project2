<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
$code = trim($_GET['code'] ?? '');
if ($code === '' && !empty($_SESSION['customer_id'])) {
    $l = $pdo->prepare("SELECT order_code FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 1"); $l->execute([$_SESSION['customer_id']]);
    if ($c = $l->fetchColumn()) { header('Location: track.php?code=' . urlencode($c)); exit; }
}
$st = $pdo->prepare("SELECT * FROM orders WHERE order_code = ?"); $st->execute([$code]);
$o = $st->fetch();
$pageTitle = "Track order"; $basePath = ".."; $activePage = "orders";
include "../includes/header.php"; include "../includes/navbar.php";
if (!$o) { echo '<div class="container page-body"><div class="empty-state glass"><div class="emoji">🔍</div><p>We could not find that order.</p>
    <form method="get" class="coupon-row" style="max-width:360px;margin:12px auto"><input name="code" placeholder="Order code e.g. SM2611…"><button class="btn btn-primary">Track</button></form></div></div>'; include "../includes/footer.php"; exit; }

$items = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?"); $items->execute([$o['id']]); $items = $items->fetchAll();
$log = $pdo->prepare("SELECT * FROM order_status_log WHERE order_id = ? ORDER BY id"); $log->execute([$o['id']]); $log = $log->fetchAll();
$fb = $pdo->prepare("SELECT id FROM feedback WHERE order_id = ?"); $fb->execute([$o['id']]); $hasFb = (bool) $fb->fetchColumn();
$meta = order_status_meta();
$cancelled = $o['status'] === 'cancelled';
$idx = array_search($o['status'], ORDER_FLOW, true); if ($idx === false) $idx = -1;
$trackUrl = site_url($pdo, 'customer/track.php?code=' . urlencode($code));
?>
<?php
$__win = max(0, (int) setting($pdo, 'cancel_window_min', 2)) * 60;
$__age = (int) $pdo->query("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM orders WHERE id = " . (int) $o['id'])->fetchColumn();
$__mine = !empty($_SESSION['customer_id']) && (int) $_SESSION['customer_id'] === (int) $o['customer_id'];
$__canCancel = $__mine && $o['status'] === 'placed' && $o['payment_status'] === 'unpaid' && $__age <= $__win;
$__pay = payment_row($pdo, (int) $o['id']); [$__pIc, $__pTitle, $__pText, $__pCol] = pay_human($o, $__pay);
?>
<div class="container page-body" style="max-width:1000px;" data-track-code="<?= e($code) ?>" data-track-status="<?= e($o['status']) ?>">
    <?php if (!empty($_GET['new'])): ?><div class="glass table-banner" style="border-color:var(--success)">🎉 <b>Order placed!</b> The kitchen has been notified. Keep this page open to follow your food.</div><?php endif; ?>
    <div class="section-title" style="margin-top:0;">Order <?= e($code) ?> <span class="tag"><?= $o['order_type'] === 'dine_in' ? '🪑 Table ' . (int) $o['table_no'] : '🛍️ Takeaway' ?></span></div>

    <div class="card glass-strong track-hero">
        <div class="track-top">
            <div><div class="muted">Status</div><div id="st-now" style="font-size:1.5rem;font-weight:800;"><?= status_badge($o['status']) ?></div></div>
            <div class="eta-box" id="eta-box" <?= in_array($o['status'], ['served','completed','cancelled'], true) ? 'hidden' : '' ?>><small>Estimated time</small><strong id="eta-min">–</strong><small>minutes</small></div>
            <div><div class="muted">Payment</div><div id="pay-now" style="font-size:1.1rem;"><?= pay_badge($o['payment_status']) ?> <span class="tag-pill"><?= strtoupper(e($o['payment_method'])) ?></span></div></div>
        </div>

        <?php if ($cancelled): ?>
            <div class="alert alert-error" style="margin-top:18px;">This order was cancelled.<?= ($o['payment_status'] ?? '') === 'refunded' ? ' Your payment is marked for refund — please ask the staff if you have not received it.' : '' ?><?= !empty($o['cancel_reason']) ? ' Reason: ' . e($o['cancel_reason']) : '' ?></div>
        <?php else: ?>
        <div class="stepper">
            <?php foreach (ORDER_FLOW as $i => $s): $cls = $i < $idx ? 'done' : ($i === $idx ? 'now' : ''); ?>
            <div class="step <?= $cls ?>"><div class="dot"><?= $i < $idx ? '✓' : $meta[$s][1] ?></div><span><?= e($meta[$s][0]) ?></span></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$cancelled || $o['payment_status'] === 'refunded'): ?>
    <div class="card glass" style="margin-top:18px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;border-left:4px solid <?= $__pCol ?>">
        <span style="font-size:1.8rem"><?= $__pIc ?></span>
        <div style="flex:1;min-width:200px"><b><?= e($__pTitle) ?></b><div class="muted" style="font-size:.88rem"><?= e($__pText) ?><?= !empty($__pay['card_last4']) && $o['payment_status'] === 'paid' ? ' · ' . e($__pay['card_brand'] ?? 'Card') . ' ••••' . e($__pay['card_last4']) : '' ?><?= !empty($__pay['txn_ref']) && $o['payment_status'] === 'paid' ? ' · Ref ' . e($__pay['txn_ref']) : '' ?></div></div>
        <?php if (pay_needed($o['payment_status'])): ?><a class="btn btn-primary btn-sm" href="pay.php?code=<?= urlencode($code) ?>">Pay <?= money2($o['total_amount']) ?></a><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="grid grid-2" style="margin-top:18px;align-items:start;">
        <div class="card glass">
            <h4 style="margin-bottom:10px;">Your items</h4>
            <?php foreach ($items as $it): ?>
            <div class="sum-line"><span><?= (int) $it['quantity'] ?> × <?= e($it['item_name']) ?></span><span><?= money($it['price'] * $it['quantity']) ?></span></div>
            <?php endforeach; ?>
            <hr class="hr">
            <div class="sum-line"><span>Subtotal</span><span><?= money2($o['subtotal'] ?: $o['total_amount']) ?></span></div>
            <?php if ($o['discount_amount'] > 0): ?><div class="sum-line"><span>Discount <?= $o['coupon_code'] ? '(' . e($o['coupon_code']) . ')' : '' ?></span><span>− <?= money2($o['discount_amount']) ?></span></div><?php endif; ?>
            <?php if (($o['points_discount'] ?? 0) > 0): ?><div class="sum-line"><span>Loyalty points (<?= (int) $o['points_used'] ?>)</span><span>− <?= money2($o['points_discount']) ?></span></div><?php endif; ?>
            <?php if ($o['tax_amount'] > 0): ?><div class="sum-line"><span>GST</span><span><?= money2($o['tax_amount']) ?></span></div><?php endif; ?>
            <?php if ($o['service_charge'] > 0): ?><div class="sum-line"><span>Service charge</span><span><?= money2($o['service_charge']) ?></span></div><?php endif; ?>
            <?php if (($o['tip_amount'] ?? 0) > 0): ?><div class="sum-line"><span>Tip</span><span><?= money2($o['tip_amount']) ?></span></div><?php endif; ?>
            <div class="sum-line total"><span>Total</span><span><?= money2($o['total_amount']) ?></span></div>
            <?php if ($o['customer_note']): ?><p class="muted" style="margin-top:10px;">📝 <?= e($o['customer_note']) ?></p><?php endif; ?>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                <?php if (pay_needed($o['payment_status']) && !$cancelled): ?><a class="btn btn-primary" href="pay.php?code=<?= urlencode($code) ?>">💳 <?= $o['payment_status'] === 'failed' ? 'Try payment again' : 'Pay now' ?></a><?php elseif ($o['payment_status'] === 'verifying' && !$cancelled): ?><a class="btn btn-outline" href="pay.php?code=<?= urlencode($code) ?>">⏳ Payment status</a><?php endif; ?>
                <a class="btn btn-outline" href="invoice.php?code=<?= urlencode($code) ?>" target="_blank">🧾 Invoice</a>
                <a class="btn btn-outline" href="menu.php">Order more</a>
                <?php if (!in_array($o['status'], ['completed', 'cancelled'], true)): ?><button type="button" class="btn btn-outline" id="notify-btn">🔔 Alert me</button><?php endif; ?>
                <button type="button" class="btn btn-outline" data-share data-wa="1" data-title="Follow my order <?= e($code) ?>" data-url="<?= e($trackUrl) ?>">💬 Share tracking</button>
                <?php if ($__canCancel): ?><button type="button" class="btn btn-outline danger" data-cancel-order="<?= e($code) ?>">✖ Cancel order</button><?php endif; ?>
                <?php if ($o['status'] === 'completed' && !$hasFb && !empty($_SESSION['customer_id'])): ?><a class="btn btn-primary" href="feedback.php?code=<?= urlencode($code) ?>">⭐ Rate this meal</a><?php endif; ?>
            </div>
        </div>

        <div>
            <div class="card glass">
                <h4 style="margin-bottom:12px;">Timeline</h4>
                <div class="tl">
                <?php foreach (array_reverse($log) as $l): $m = $meta[$l['status']] ?? [ucfirst($l['status']), '•']; ?>
                    <div class="tl-row"><span class="tl-dot"></span><div><b><?= e($m[0]) ?></b><?php if ($l['note']): ?> <span class="muted">· <?= e($l['note']) ?></span><?php endif; ?><div class="muted" style="font-size:.78rem;"><?= date('d M, h:i A', strtotime($l['created_at'])) ?></div></div></div>
                <?php endforeach; ?>
                </div>
            </div>
            <div class="card glass" style="margin-top:14px;text-align:center;">
                <h4>📲 Track on your phone</h4>
                <p class="muted" style="margin:6px 0 12px;">Scan to follow this order on another device.</p>
                <div id="qr-track" class="qr-slot sm"></div>
            </div>
        </div>
    </div>
</div>
<?php include "../includes/footer.php"; ?>
<script src="../assets/vendor/qrcode.js"></script>
<script src="../assets/js/qr.js"></script>
<script>
const CODE = <?= json_encode($code) ?>, START = <?= json_encode([$o['status'], $o['payment_status']]) ?>;
SMQR.render(document.getElementById('qr-track'), <?= json_encode($trackUrl) ?>, 150);
async function poll() {
    try {
        const d = await (await fetch('../api/order_status.php?code=' + encodeURIComponent(CODE), { cache: 'no-store' })).json();
        if (!d.success) return;
        if (d.status !== START[0] || d.payment_status !== START[1]) {
            if (d.status !== START[0] && window.SMNotifyStatus) SMNotifyStatus(d.status);   // sound + vibration + notification, then refresh
            setTimeout(() => { location.href = 'track.php?code=' + encodeURIComponent(CODE); }, d.status !== START[0] ? 2200 : 0); clearInterval(window.__pollT); return;
        }
        document.getElementById('eta-min').textContent = d.remaining > 0 ? d.remaining : 'Any moment';
    } catch (e) {}
}
poll(); window.__pollT = setInterval(poll, 5000);
</script>
