<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";
$customerId = (int) $_SESSION['customer_id'];
$me = $pdo->prepare("SELECT name, mobile FROM customers WHERE id = ?"); $me->execute([$customerId]); $me = $me->fetch();
$open = setting($pdo, 'open_time', '10:00'); $close = setting($pdo, 'close_time', '23:00'); $maxParty = max(1, (int) setting($pdo, 'reservation_max_party', 12));
// 30-minute time slots inside opening hours
$slots = []; $t = strtotime($open); $end = strtotime($close); if ($end < $t) $end += 86400;
for (; $t <= $end; $t += 1800) $slots[] = date('H:i', $t);
$mine = $pdo->prepare("SELECT * FROM reservations WHERE customer_id = ? ORDER BY res_date DESC, res_time DESC LIMIT 20"); $mine->execute([$customerId]); $mine = $mine->fetchAll();
$badge = ['pending' => ['⏳ Waiting for confirmation', '#f59e0b'], 'confirmed' => ['✅ Confirmed', '#22c55e'], 'declined' => ['❌ Declined', '#ef4444'], 'seated' => ['🪑 Seated', '#06b6d4'], 'cancelled' => ['Cancelled', '#9ca3af'], 'no_show' => ['No-show', '#9ca3af']];
$pageTitle = "Book a table"; $basePath = ".."; $activePage = "reserve";
include "../includes/header.php"; include "../includes/navbar.php";
?>
<div class="container page-body" style="max-width:900px;">
    <div class="section-title" style="margin-top:0;">📅 Book a table <span class="tag">Open <?= e(date('g:i A', strtotime($open))) ?> – <?= e(date('g:i A', strtotime($close))) ?></span></div>
    <div class="card glass-strong">
        <div id="res-alert"></div>
        <div class="res-grid">
            <div class="field"><label>Your name</label><input id="r-name" maxlength="60" value="<?= e($me['name']) ?>"></div>
            <div class="field"><label>Mobile number</label><input id="r-mobile" inputmode="numeric" maxlength="14" value="<?= e(strpos($me['mobile'], 'deleted-') === 0 ? '' : $me['mobile']) ?>"></div>
            <div class="field"><label>Guests</label><select id="r-party"><?php for ($i = 1; $i <= $maxParty; $i++): ?><option value="<?= $i ?>" <?= $i === 2 ? 'selected' : '' ?>><?= $i ?> <?= $i === 1 ? 'guest' : 'guests' ?></option><?php endfor; ?></select></div>
            <div class="field"><label>Date</label><input type="date" id="r-date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+30 days')) ?>" value="<?= date('Y-m-d') ?>"></div>
            <div class="field"><label>Time</label><select id="r-time"><?php foreach ($slots as $sl): ?><option value="<?= $sl ?>"><?= e(date('g:i A', strtotime($sl))) ?></option><?php endforeach; ?></select></div>
            <div class="field" style="grid-column:1/-1"><label>Note (birthday, high chair, window seat…)</label><input id="r-note" maxlength="200"></div>
        </div>
        <button class="btn btn-primary" id="r-send">Request this table</button>
        <p class="muted" style="margin-top:8px;">Please book at least 30 minutes ahead. The restaurant confirms your request — you will see the status below.</p>
    </div>

    <div class="section-title">My bookings</div>
    <?php if (!$mine): ?><div class="empty-state glass"><p>No bookings yet.</p></div><?php endif; ?>
    <?php foreach ($mine as $r): [$lbl, $col] = $badge[$r['status']] ?? [$r['status'], '#999']; ?>
    <div class="card glass res-row">
        <div><b><?= e(date('D, d M Y', strtotime($r['res_date']))) ?> · <?= e(date('g:i A', strtotime($r['res_time']))) ?></b>
            <div class="muted"><?= (int) $r['party_size'] ?> guest<?= $r['party_size'] > 1 ? 's' : '' ?><?= $r['table_no'] ? ' · Table ' . (int) $r['table_no'] : '' ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></div></div>
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><span class="tag-pill" style="border-color:<?= $col ?>;color:<?= $col ?>"><?= e($lbl) ?></span>
            <?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?><button class="btn btn-outline btn-sm danger" data-cancel-res="<?= (int) $r['id'] ?>">Cancel</button><?php endif; ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php include "../includes/footer.php"; ?>
<script>
document.getElementById('r-send').addEventListener('click', async e => {
    const btn = e.target; btn.disabled = true;
    const d = await fetch('../api/reservation_api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({
        action: 'create', name: r_name.value, mobile: r_mobile.value, party_size: +r_party.value, date: r_date.value, time: r_time.value, note: r_note.value }) }).then(r => r.json());
    btn.disabled = false;
    document.getElementById('res-alert').innerHTML = `<div class="alert ${d.success ? 'alert-success' : 'alert-error'}">${d.message}</div>`;
    if (d.success) setTimeout(() => location.reload(), 1500);
});
document.addEventListener('click', async e => {
    const b = e.target.closest('[data-cancel-res]'); if (!b || !confirm('Cancel this booking?')) return;
    const d = await fetch('../api/reservation_api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'cancel', id: +b.dataset.cancelRes }) }).then(r => r.json());
    SMToast(d.message, d.success ? '✅' : '⚠️'); if (d.success) setTimeout(() => location.reload(), 800);
});
</script>
