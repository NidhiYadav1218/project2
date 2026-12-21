<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $id = (int) ($_POST['id'] ?? 0); $act = $_POST['act'] ?? '';
    if ($act === 'approve' || $act === 'hide') $pdo->prepare("UPDATE feedback SET status = ? WHERE id = ?")->execute([$act === 'approve' ? 'approved' : 'hidden', $id]);
    elseif ($act === 'reply') { $pdo->prepare("UPDATE feedback SET admin_reply = ?, status = IF(status='new','approved',status) WHERE id = ?")->execute([mb_substr(trim($_POST['reply'] ?? ''), 0, 500) ?: null, $id]); flash('ok', 'Reply saved.'); }
    elseif ($act === 'delete') $pdo->prepare("DELETE FROM feedback WHERE id = ?")->execute([$id]);
    admin_log($pdo, 'feedback_' . $act, "#$id"); header('Location: feedback.php?' . http_build_query(['s' => $_GET['s'] ?? ''])); exit;
}
$s = $_GET['s'] ?? ''; $where = in_array($s, ['new', 'approved', 'hidden'], true) ? "WHERE f.status = " . $pdo->quote($s) : '';
$rows = $pdo->query("SELECT f.*, c.name cname, o.order_code FROM feedback f LEFT JOIN customers c ON c.id = f.customer_id LEFT JOIN orders o ON o.id = f.order_id $where ORDER BY f.id DESC LIMIT 100")->fetchAll();
$avg = $pdo->query("SELECT COALESCE(AVG(rating),0) a, COUNT(*) n FROM feedback WHERE status <> 'hidden'")->fetch();
admin_header($pdo, 'Feedback', 'feedback', 'Approved reviews appear on the customer home page. Hidden ones never show.');
?>
<div class="kpi-grid"><div class="card glass kpi"><div class="ic">⭐</div><div><small>Average rating</small><strong><?= $avg['n'] ? number_format($avg['a'], 2) : '—' ?></strong><em><?= (int) $avg['n'] ?> reviews</em></div></div></div>
<div class="toolbar"><?php foreach (['' => 'All', 'new' => '🆕 New', 'approved' => '✅ Approved', 'hidden' => '🙈 Hidden'] as $k => $l): ?><a class="btn <?= $s === (string) $k ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?s=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $f): ?>
<div class="card glass panel" style="margin-bottom:14px;">
    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;"><div><span style="color:#fbbf24;font-size:1.15rem"><?= str_repeat('★', (int) $f['rating']) . str_repeat('☆', 5 - (int) $f['rating']) ?></span> <b><?= e($f['cname'] ?: 'Guest') ?></b> <span class="muted">· <?= e($f['order_code']) ?> · <?= date('d M Y', strtotime($f['created_at'])) ?></span></div>
    <span class="st-badge" style="--c:<?= ['new' => '#a855f7', 'approved' => '#22c55e', 'hidden' => '#999'][$f['status']] ?>"><?= ucfirst($f['status']) ?></span></div>
    <p style="margin:10px 0;"><?= $f['comment'] ? e($f['comment']) : '<span class="muted">(no comment)</span>' ?></p>
    <form method="post" class="toolbar" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $f['id'] ?>">
        <input class="glass-input grow" name="reply" value="<?= e($f['admin_reply']) ?>" placeholder="Public reply from the restaurant…" maxlength="500">
        <button class="btn btn-outline btn-sm" name="act" value="reply">Reply</button>
        <?php if ($f['status'] !== 'approved'): ?><button class="btn btn-ok btn-sm" name="act" value="approve">Approve</button><?php endif; ?>
        <?php if ($f['status'] !== 'hidden'): ?><button class="btn btn-outline btn-sm" name="act" value="hide">Hide</button><?php endif; ?>
        <button class="btn btn-danger btn-sm" name="act" value="delete" onclick="return confirm('Delete this review?')">🗑</button></form>
</div>
<?php endforeach; if (!$rows): ?><div class="empty-state glass"><div class="emoji">⭐</div><p>No feedback yet. Guests can rate an order once it is completed.</p></div><?php endif; ?>
<?php admin_footer(); ?>
