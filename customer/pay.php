<?php
/**
 * customer/pay.php — STEP 3 of checkout: pay for the order.
 * Cart -> Order placed -> PAYMENT (this page) -> Done (track page).
 * The page always shows the true payment state from the database: paid / waiting / failed / pay-at-counter.
 */
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
$code = trim($_GET['code'] ?? '');
$st = $pdo->prepare("SELECT * FROM orders WHERE order_code = ?"); $st->execute([$code]);
$o = $st->fetch();
$pageTitle = 'Payment'; $basePath = '..'; $activePage = 'orders';
if (!$o) { http_response_code(404); include "../includes/header.php"; include "../includes/navbar.php";
    echo '<div class="container page-body"><div class="empty-state glass"><div class="emoji">🔍</div><p>Order not found.</p><a class="btn btn-primary" href="dashboard.php">Home</a></div></div>'; include "../includes/footer.php"; exit; }

$p = payment_row($pdo, (int) $o['id']);
$items = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?"); $items->execute([$o['id']]); $items = $items->fetchAll();
$ps = $o['payment_status']; $cancelled = $o['status'] === 'cancelled';
$mine = order_is_mine($o);
if (empty($_SESSION['__pay_seen'][$code]) && !$cancelled && $ps !== 'paid') { $_SESSION['__pay_seen'][$code] = 1; log_activity($pdo, 'payment_started', 'Opened the payment page for ₹' . number_format((float) $o['total_amount'], 2), $code, (int) $o['customer_id'] ?: null); }

$upiId   = setting($pdo, 'upi_id', '');
$upiName = setting($pdo, 'upi_name', setting($pdo, 'restaurant_name', 'Smart Menu'));
$amount  = number_format((float) $o['total_amount'], 2, '.', '');
$upiUri  = 'upi://pay?pa=' . rawurlencode($upiId) . '&pn=' . rawurlencode($upiName) . '&am=' . $amount . '&cu=INR&tn=' . rawurlencode('Order ' . $code) . '&tr=' . rawurlencode($code);
$payUrl  = site_url($pdo, 'customer/pay.php?code=' . urlencode($code));
$demo    = setting($pdo, 'demo_mode', '0') === '1';
$cardOn  = $demo;                    // card form runs on the built-in TEST gateway
$upiOn   = $upiId !== '';
$tab = $o['payment_method']; if (!in_array($tab, ['upi','card','cash'], true) || ($tab === 'upi' && !$upiOn) || ($tab === 'card' && !$cardOn)) $tab = $upiOn ? 'upi' : ($cardOn ? 'card' : 'cash');
[$hIc, $hTitle, $hText, $hCol] = pay_human($o, $p);
$stepNow = $ps === 'paid' ? 4 : 3;

include "../includes/header.php"; include "../includes/navbar.php";
?>
<link rel="stylesheet" href="../assets/css/pay.css">
<div class="container page-body" style="max-width:1000px;">
    <div class="section-title" style="margin-top:0;">Payment <span class="tag"><?= e($code) ?></span></div>

    <div class="pz-steps" aria-label="Checkout steps">
        <?php foreach (['🛒 Cart', '🧾 Order placed', '💳 Payment', '🎉 Done'] as $i => $lab): $n = $i + 1; $cls = $n < $stepNow || ($n === 4 && $ps === 'paid') ? 'done' : ($n === $stepNow ? 'now' : ''); ?>
            <div class="pz-step <?= $cls ?>"><i><?= $cls === 'done' ? '✓' : $n ?></i><?= e($lab) ?></div><?php if ($n < 4): ?><div class="pz-line <?= $n < $stepNow ? 'done' : '' ?>"></div><?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?php if ($cancelled): ?>
        <div class="card glass-strong" style="text-align:center"><div style="font-size:3rem">✖️</div><h3>This order was cancelled</h3><p class="muted">No payment is needed.</p><a class="btn btn-primary" href="menu.php" style="margin-top:12px">Back to menu</a></div>
    <?php else: ?>
    <div class="pz-grid">
        <div class="card glass">
            <h4 style="margin-bottom:10px">🧾 Your order <span class="muted">· <?= $o['order_type'] === 'dine_in' ? '🪑 Table ' . (int) $o['table_no'] : '🛍️ Takeaway' ?></span></h4>
            <?php foreach ($items as $it): ?><div class="sum-line"><span><?= (int) $it['quantity'] ?> × <?= e($it['item_name']) ?></span><span><?= money($it['price'] * $it['quantity']) ?></span></div><?php endforeach; ?>
            <hr class="hr">
            <div class="sum-line"><span>Subtotal</span><span><?= money2($o['subtotal'] ?: $o['total_amount']) ?></span></div>
            <?php if ($o['discount_amount'] > 0): ?><div class="sum-line"><span>Discount</span><span>− <?= money2($o['discount_amount']) ?></span></div><?php endif; ?>
            <?php if (($o['points_discount'] ?? 0) > 0): ?><div class="sum-line"><span>Loyalty points</span><span>− <?= money2($o['points_discount']) ?></span></div><?php endif; ?>
            <?php if ($o['tax_amount'] > 0): ?><div class="sum-line"><span>GST</span><span><?= money2($o['tax_amount']) ?></span></div><?php endif; ?>
            <?php if ($o['service_charge'] > 0): ?><div class="sum-line"><span>Service charge</span><span><?= money2($o['service_charge']) ?></span></div><?php endif; ?>
            <?php if (($o['tip_amount'] ?? 0) > 0): ?><div class="sum-line"><span>Tip</span><span><?= money2($o['tip_amount']) ?></span></div><?php endif; ?>
            <div class="sum-line total"><span>Total</span><span><?= money2($o['total_amount']) ?></span></div>
            <p style="margin-top:12px">Payment status: <span class="pay-chip" style="--c:<?= $hCol ?>"><?= $hIc ?> <?= e($hTitle) ?></span></p>
        </div>

        <div class="card glass-strong">
        <?php if ($ps === 'paid'): ?>
            <div class="pz-done">
                <div class="big">✅</div><h2>Payment successful</h2>
                <p class="muted">Thank you! Your order is confirmed and the kitchen has it.</p>
                <div class="pz-kv">
                    <div><span>Amount paid</span><b><?= money2($o['total_amount']) ?></b></div>
                    <div><span>Method</span><b><?= e(method_label($o['payment_method'])) ?><?= !empty($p['card_last4']) ? ' · ' . e($p['card_brand'] ?? '') . ' ••••' . e($p['card_last4']) : '' ?></b></div>
                    <?php if (!empty($p['txn_ref'])): ?><div><span>Reference</span><b><?= e($p['txn_ref']) ?></b></div><?php endif; ?>
                    <?php if (!empty($p['paid_at'])): ?><div><span>Paid on</span><b><?= date('d M Y, h:i A', strtotime($p['paid_at'])) ?></b></div><?php endif; ?>
                </div>
                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap"><a class="btn btn-primary" href="track.php?code=<?= urlencode($code) ?>">📍 Track my order</a><a class="btn btn-outline" href="invoice.php?code=<?= urlencode($code) ?>">🧾 Receipt</a></div>
            </div>
        <?php else: ?>
            <div class="pz-amount"><small>Amount to pay</small><strong><?= money2($o['total_amount']) ?></strong></div>

            <?php if ($ps === 'verifying'): ?>
                <div class="pz-banner" style="--c:#3b82f6"><span class="ic">⏳</span><div><b>Waiting for the restaurant to verify your UPI payment</b><p>Reference: <code><?= e($p['txn_ref'] ?? '') ?></code>. This page updates by itself — usually within a few minutes.</p></div></div>
                <p class="pz-note">Sent the wrong reference or the payment did not go through? <a href="#" id="again" style="text-decoration:underline">Pay again</a>.</p>
            <?php endif; ?>
            <?php if ($ps === 'failed'): ?>
                <div class="pz-banner" style="--c:#ef4444"><span class="ic">❌</span><div><b>Payment not completed</b><p><?= e($hText) ?> Choose a method below and try again — your order is still saved.</p></div></div>
            <?php elseif ($ps === 'unpaid' && $o['payment_method'] === 'cash' && !empty($p) && $p['status'] === 'pending' && ($_GET['new'] ?? '') === ''): ?>
                <div class="pz-banner" style="--c:#f59e0b"><span class="ic">💵</span><div><b>You chose to pay at the counter</b><p>Show code <b><?= e($code) ?></b> at the cashier. Changed your mind? Pick another method below.</p></div></div>
            <?php endif; ?>

            <div id="pay-area" <?= $ps === 'verifying' ? 'hidden' : '' ?>>
            <div class="pz-tabs" role="tablist">
                <button class="pz-tab <?= $tab === 'upi' ? 'on' : '' ?>" data-tab="upi" <?= $upiOn ? '' : 'disabled title="UPI is not set up yet"' ?>><span>📱</span>UPI</button>
                <button class="pz-tab <?= $tab === 'card' ? 'on' : '' ?>" data-tab="card" <?= $cardOn ? '' : 'disabled title="Card payment is off — pay at the counter"' ?>><span>💳</span>Card</button>
                <button class="pz-tab <?= $tab === 'cash' ? 'on' : '' ?>" data-tab="cash"><span>💵</span>At counter</button>
            </div>

            <div class="pz-pane <?= $tab === 'upi' ? 'on' : '' ?>" id="pane-upi">
            <?php if ($upiOn): ?>
                <div id="qr-pay" class="qr-slot"></div>
                <p class="muted center" style="margin-top:6px">Scan with <b>Google Pay · PhonePe · Paytm · any UPI app</b></p>
                <a class="btn btn-primary pay-open" href="<?= e($upiUri) ?>" style="width:100%;margin-top:10px">📱 Open my UPI app</a>
                <p class="muted center" style="margin-top:6px">UPI ID: <b><?= e($upiId) ?></b></p>
                <hr class="hr">
                <div class="pz-field"><label for="utr">Paid already? Enter the UPI transaction ID (UTR)</label>
                    <div class="coupon-row"><input id="utr" class="glass-input" maxlength="30" placeholder="e.g. 412345678901"><button class="btn btn-primary" id="utr-btn">I have paid</button></div></div>
                <?php if ($demo): ?><button class="btn btn-outline" id="demo-pay" style="width:100%">🧪 Demo: simulate successful UPI payment</button><?php endif; ?>
            <?php else: ?><div class="alert alert-error">UPI is not set up yet. Please choose another method.</div><?php endif; ?>
            </div>

            <div class="pz-pane <?= $tab === 'card' ? 'on' : '' ?>" id="pane-card">
            <?php if ($cardOn): ?>
                <div class="pz-field"><label for="c-num">Card number</label><input id="c-num" class="glass-input" inputmode="numeric" autocomplete="cc-number" maxlength="23" placeholder="1234 5678 9012 3456"></div>
                <div class="pz-field"><label for="c-name">Name on card</label><input id="c-name" class="glass-input" autocomplete="cc-name" maxlength="60" placeholder="As printed on the card"></div>
                <div class="pz-row2"><div class="pz-field"><label for="c-exp">Expiry (MM/YY)</label><input id="c-exp" class="glass-input" inputmode="numeric" autocomplete="cc-exp" maxlength="5" placeholder="08/29"></div>
                <div class="pz-field"><label for="c-cvv">CVV</label><input id="c-cvv" class="glass-input" inputmode="numeric" autocomplete="cc-csc" maxlength="4" type="password" placeholder="•••"></div></div>
                <button class="btn btn-primary" id="card-btn" style="width:100%">Pay <?= money2($o['total_amount']) ?></button>
                <p class="pz-note">🔒 Test gateway: no real money moves. Card number and CVV are never saved — only the last 4 digits.</p>
                <p class="pz-testcards">Try: <code>4111 1111 1111 1111</code> success · <code>4000 0000 0000 0002</code> declined · <code>4000 0000 0000 9995</code> no balance. Any future expiry, any CVV.</p>
            <?php else: ?><div class="alert alert-error">Online card payment is not switched on. Please pay by UPI or at the counter.</div><?php endif; ?>
            </div>

            <div class="pz-pane <?= $tab === 'cash' ? 'on' : '' ?>" id="pane-cash">
                <p class="muted">Pay by <b>cash or card machine</b> at the cashier. Tell them your order code:</p>
                <div class="pz-code"><?= e($code) ?></div>
                <button class="btn btn-primary" id="cash-btn" style="width:100%">Confirm: I will pay at the counter</button>
                <p class="pz-note">Your order is already with the kitchen. Staff will mark it paid when they take the money.</p>
            </div>

            <p class="pz-msg" id="pz-msg" role="status"></p>
            </div>

            <hr class="hr">
            <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center">
                <a class="btn btn-outline btn-sm" href="track.php?code=<?= urlencode($code) ?>" id="later">Pay later · track order</a>
                <span class="muted" style="font-size:.8rem">📲 Pay on phone: <a href="#" id="show-qr" style="text-decoration:underline">show QR</a></span>
            </div>
            <div id="qr-phone-wrap" hidden style="margin-top:12px;text-align:center"><div id="qr-phone" class="qr-slot sm"></div></div>
        <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php include "../includes/footer.php"; ?>
<script src="../assets/vendor/qrcode.js"></script>
<script src="../assets/js/qr.js"></script>
<script>
const CODE = <?= json_encode($code) ?>, STATE = <?= json_encode($ps) ?>;
const $ = id => document.getElementById(id), msg = (t, ok) => { const m = $('pz-msg'); if (m) { m.className = 'pz-msg ' + (ok ? 'ok' : 'err'); m.textContent = t; } };
async function pay(payload) { const r = await fetch('../api/payment_api.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(Object.assign({ code: CODE }, payload)) }); return r.json(); }
const q1 = $('qr-pay'); if (q1) SMQR.render(q1, <?= json_encode($upiUri) ?>, 230);
const sq = $('show-qr'); if (sq) sq.onclick = e => { e.preventDefault(); const w = $('qr-phone-wrap'); if (w.hidden) { w.hidden = false; SMQR.render($('qr-phone'), <?= json_encode($payUrl) ?>, 150); } else w.hidden = true; };
document.querySelectorAll('.pz-tab').forEach(t => t.onclick = () => {
    if (t.disabled) return;
    document.querySelectorAll('.pz-tab').forEach(x => x.classList.toggle('on', x === t));
    document.querySelectorAll('.pz-pane').forEach(x => x.classList.toggle('on', x.id === 'pane-' + t.dataset.tab));
    msg('', true); pay({ action: 'set_method', method: t.dataset.tab });
});
const ag = $('again'); if (ag) ag.onclick = e => { e.preventDefault(); $('pay-area').hidden = false; };
const ub = $('utr-btn'); if (ub) ub.onclick = async () => { const d = await pay({ action:'submit_ref', txn_ref: $('utr').value }); msg(d.message, d.success); if (d.success) setTimeout(() => location.reload(), 900); };
const dp = $('demo-pay'); if (dp) dp.onclick = async () => { dp.disabled = true; const d = await pay({ action:'demo_pay' }); msg(d.message, d.success); if (d.success) setTimeout(() => location.reload(), 700); else dp.disabled = false; };
const cb = $('cash-btn'); if (cb) cb.onclick = async () => { cb.disabled = true; const d = await pay({ action:'pay_cash' }); msg(d.message, d.success); if (d.success) setTimeout(() => location.href = 'track.php?code=' + encodeURIComponent(CODE), 900); else cb.disabled = false; };
const cn = $('c-num'); if (cn) {
    cn.oninput = () => { cn.value = cn.value.replace(/\D/g, '').slice(0, 19).replace(/(.{4})/g, '$1 ').trim(); };
    $('c-exp').oninput = e => { let v = e.target.value.replace(/\D/g, '').slice(0, 4); if (v.length > 2) v = v.slice(0, 2) + '/' + v.slice(2); e.target.value = v; };
    $('card-btn').onclick = async () => {
        const b = $('card-btn'); b.disabled = true; b.textContent = 'Processing…'; msg('', true);
        const d = await pay({ action:'pay_card', number: cn.value, name: $('c-name').value, expiry: $('c-exp').value, cvv: $('c-cvv').value });
        $('c-cvv').value = '';
        msg(d.message, d.success);
        if (d.success) setTimeout(() => location.reload(), 800); else { b.disabled = false; b.textContent = 'Try again'; if (d.payment_status === 'failed') setTimeout(() => location.reload(), 2500); }
    };
}
// restaurant confirmed (or rejected) the payment -> refresh automatically
setInterval(async () => { try { const d = await (await fetch('../api/order_status.php?code=' + encodeURIComponent(CODE), { cache:'no-store' })).json(); if (d.payment_status && d.payment_status !== STATE) location.reload(); } catch (e) {} }, 4000);
</script>
