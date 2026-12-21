<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";

$st = $pdo->prepare("
    SELECT o.*, TIMESTAMPDIFF(SECOND, o.created_at, NOW()) AS age_sec,
           GROUP_CONCAT(CONCAT(oi.quantity, ' × ', oi.item_name) SEPARATOR '||') AS item_lines
    FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.customer_id = ? GROUP BY o.id ORDER BY o.created_at DESC
");
$st->execute([$_SESSION['customer_id']]);
$orders = $st->fetchAll();
$pts = $pdo->prepare("SELECT loyalty_points FROM customers WHERE id = ?");
$pts->execute([$_SESSION['customer_id']]);
$points = (int) $pts->fetchColumn();

$cancelWin = max(0, (int) setting($pdo, 'cancel_window_min', 2)) * 60;
$tier = loyalty_tier($points);
$pageTitle = "My Orders";
$basePath = "..";
$activePage = "orders";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">My Orders <span class="tag"><?= $tier[1] ?> <?= e($tier[0]) ?> · ⭐ <?= $points ?> points</span></div>
    <?php if (!$orders): ?>
        <div class="empty-state glass"><div class="emoji">🧾</div><p>No orders yet.</p><a class="btn btn-primary" href="categories.php">Order something tasty</a></div>
    <?php else: ?>
    <div class="orders-tools">
        <div class="quick-chips" id="order-filter" role="group" aria-label="Filter orders">
            <button type="button" class="qchip on" data-f="all">All (<?= count($orders) ?>)</button>
            <button type="button" class="qchip" data-f="active">In progress</button>
            <button type="button" class="qchip" data-f="completed">Completed</button>
            <button type="button" class="qchip" data-f="cancelled">Cancelled</button>
        </div>
        <input type="search" id="order-search" class="glass-input" placeholder="Search by dish or order code…" aria-label="Search orders">
    </div>
    <?php endif; ?>
    <?php foreach ($orders as $o):
        $group = in_array($o['status'], ['completed'], true) ? 'completed' : ($o['status'] === 'cancelled' ? 'cancelled' : 'active');
        $canCancel = $o['status'] === 'placed' && ($o['payment_status'] ?? '') === 'unpaid' && (int) $o['age_sec'] <= $cancelWin;
    ?>
    <div class="card glass order-card" data-group="<?= $group ?>" data-search="<?= e(mb_strtolower($o['order_code'] . ' ' . str_replace('||', ' ', (string) $o['item_lines']))) ?>" style="margin-bottom:14px;">
        <div class="food-meta" style="flex-wrap:wrap;gap:8px;">
            <span class="tag-pill"><?= e($o['order_code']) ?></span>
            <?= status_badge($o['status']) ?> <?= pay_badge($o['payment_status'] ?? 'unpaid') ?>
            <?php if (!empty($o['table_no'])): ?><span class="tag-pill">🪑 Table <?= (int) $o['table_no'] ?></span><?php endif; ?>
        </div>
        <ul style="margin:12px 0 12px 18px;color:var(--text-dim);line-height:1.7;">
            <?php foreach (explode('||', (string) $o['item_lines']) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?>
        </ul>
        <?php if (($o['payment_status'] ?? '') === 'refunded'): ?><p class="muted">↩️ Refund: the restaurant will return ₹<?= number_format($o['total_amount'], 0) ?> to you.</p><?php endif; ?>
        <div class="food-meta"><span style="color:var(--text-faint);font-size:.8rem;"><?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></span>
            <span class="price">₹<?= number_format($o['total_amount'], 0) ?></span></div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">
            <a class="btn btn-outline btn-sm" href="track.php?code=<?= urlencode($o['order_code']) ?>">📍 Track</a>
            <?php if (pay_needed($o['payment_status'] ?? 'unpaid') && $o['status'] !== 'cancelled'): ?><a class="btn btn-primary btn-sm" href="pay.php?code=<?= urlencode($o['order_code']) ?>"><?= ($o['payment_status'] ?? '') === 'failed' ? 'Try payment again' : 'Pay now' ?></a><?php endif; ?>
            <?php if ($o['status'] !== 'cancelled'): ?><a class="btn btn-outline btn-sm" href="invoice.php?code=<?= urlencode($o['order_code']) ?>" target="_blank">🧾 Invoice</a><?php endif; ?>
            <button type="button" class="btn btn-outline btn-sm" data-reorder="<?= e($o['order_code']) ?>">🔁 Order again</button>
            <?php if ($o['status'] === 'completed'): ?><a class="btn btn-outline btn-sm" href="feedback.php?code=<?= urlencode($o['order_code']) ?>">⭐ Rate</a><?php endif; ?>
            <?php if ($canCancel): ?><button type="button" class="btn btn-outline btn-sm danger" data-cancel-order="<?= e($o['order_code']) ?>">✖ Cancel order</button><?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <p class="muted" id="no-orders-match" hidden>No orders match.</p>
</div>
<script>
(function () {
    const cards = [...document.querySelectorAll('.order-card')]; let f = 'all', q = '';
    function apply() { let n = 0; cards.forEach(c => { const ok = (f === 'all' || c.dataset.group === f) && (!q || c.dataset.search.includes(q)); c.hidden = !ok; if (ok) n++; }); const m = document.getElementById('no-orders-match'); if (m) m.hidden = n > 0; }
    const bar = document.getElementById('order-filter'); if (!bar) return;
    bar.addEventListener('click', e => { const b = e.target.closest('[data-f]'); if (!b) return; bar.querySelectorAll('.qchip').forEach(x => x.classList.remove('on')); b.classList.add('on'); f = b.dataset.f; apply(); });
    document.getElementById('order-search').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); apply(); });
})();
</script>
<?php include "../includes/footer.php"; ?>
