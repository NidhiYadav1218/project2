<?php
require_once __DIR__ . '/_init.php'; admin_require();
$types = ['today' => "Today's special", 'weekend' => 'Weekend', 'festive' => 'Festive', 'general' => 'General'];
$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = $_POST['act'] ?? ''; $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($act === 'save') {
            $title = trim($_POST['title'] ?? ''); $pct = (float) ($_POST['discount_percent'] ?? 0); $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['coupon_code'] ?? ''));
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['valid_from'] ?? '') ? $_POST['valid_from'] : null; $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['valid_to'] ?? '') ? $_POST['valid_to'] : null;
            if ($title === '') throw new RuntimeException('Offer title is required.');
            if ($pct <= 0 || $pct > 90) throw new RuntimeException('Discount must be between 1% and 90%.');
            if ($from && $to && $to < $from) throw new RuntimeException('“Valid to” cannot be before “valid from”.');
            if ($code !== '') { $d = $pdo->prepare("SELECT id FROM offers WHERE coupon_code = ? AND id <> ?"); $d->execute([$code, $id]); if ($d->fetchColumn()) throw new RuntimeException('Coupon code ' . $code . ' is already used by another offer.'); }
            $type = isset($types[$_POST['offer_type'] ?? '']) ? $_POST['offer_type'] : 'general'; $status = isset($_POST['status']) ? 1 : 0; $desc = trim($_POST['description'] ?? '');
            if ($id) $pdo->prepare("UPDATE offers SET title=?, description=?, discount_percent=?, offer_type=?, coupon_code=?, valid_from=?, valid_to=?, status=? WHERE id=?")->execute([$title, $desc, $pct, $type, $code ?: null, $from, $to, $status, $id]);
            else $pdo->prepare("INSERT INTO offers (title, description, discount_percent, offer_type, coupon_code, valid_from, valid_to, status) VALUES (?,?,?,?,?,?,?,?)")->execute([$title, $desc, $pct, $type, $code ?: null, $from, $to, $status]);
            admin_log($pdo, 'offer_save', $title); flash('ok', 'Offer saved.');
        } elseif ($act === 'toggle') { $pdo->prepare("UPDATE offers SET status = 1 - status WHERE id = ?")->execute([$id]); }
        elseif ($act === 'delete') { $pdo->prepare("DELETE FROM offers WHERE id = ?")->execute([$id]); flash('ok', 'Offer deleted.'); }
    } catch (RuntimeException $e) { flash('err', $e->getMessage()); header('Location: offers.php' . ($id ? '?edit=' . $id : '')); exit; }
    header('Location: offers.php'); exit;
}
if (!empty($_GET['edit'])) { $s = $pdo->prepare("SELECT * FROM offers WHERE id = ?"); $s->execute([(int) $_GET['edit']]); $edit = $s->fetch() ?: null; }
$offers = $pdo->query("SELECT o.*, (o.status = 1 AND (valid_from IS NULL OR valid_from <= CURDATE()) AND (valid_to IS NULL OR valid_to >= CURDATE())) AS live, (SELECT COUNT(*) FROM orders x WHERE x.coupon_code = o.coupon_code AND o.coupon_code IS NOT NULL) AS used FROM offers o ORDER BY live DESC, id DESC")->fetchAll();
$e0 = $edit ?: ['id' => 0, 'title' => '', 'description' => '', 'discount_percent' => 10, 'offer_type' => 'general', 'coupon_code' => '', 'valid_from' => date('Y-m-d'), 'valid_to' => date('Y-m-d', strtotime('+7 day')), 'status' => 1];
admin_header($pdo, 'Offers & coupons', 'offers', 'Coupons apply automatically at checkout when a customer types the code.');
?>
<div class="panel-grid pg-2">
<div class="card glass panel"><h3>All offers</h3><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Offer</th><th>Code</th><th>Off</th><th>Valid</th><th>Used</th><th>Live</th><th></th></tr></thead><tbody>
<?php foreach ($offers as $o): ?><tr><td><b><?= e($o['title']) ?></b><div class="sub"><?= e($types[$o['offer_type']] ?? $o['offer_type']) ?></div></td><td><code><?= e($o['coupon_code'] ?: '—') ?></code></td><td><b><?= rtrim(rtrim($o['discount_percent'], '0'), '.') ?>%</b></td>
<td class="sub"><?= $o['valid_from'] ? date('d M', strtotime($o['valid_from'])) : '…' ?> → <?= $o['valid_to'] ? date('d M', strtotime($o['valid_to'])) : '…' ?></td><td><?= (int) $o['used'] ?></td>
<td><?= $o['live'] ? '<span class="st-badge" style="--c:#22c55e">Live</span>' : '<span class="st-badge" style="--c:#999">Off</span>' ?></td>
<td><div class="actions"><a class="btn btn-outline btn-sm" href="?edit=<?= $o['id'] ?>">✏️</a>
<form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn btn-outline btn-sm" name="act" value="toggle"><?= $o['status'] ? 'Pause' : 'Enable' ?></button></form>
<form method="post" data-confirm="Delete this offer?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn btn-danger btn-sm" name="act" value="delete">🗑</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>

<div class="card glass panel"><h3><?= $edit ? '✏️ Edit offer' : '➕ New offer' ?><?php if ($edit): ?><a href="offers.php">cancel</a><?php endif; ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int) $e0['id'] ?>">
<div class="fgrid">
<div class="fld full"><label>Title *</label><input class="glass-input" name="title" required value="<?= e($e0['title']) ?>"></div>
<div class="fld full"><label>Description</label><textarea class="glass-input" name="description" rows="2"><?= e($e0['description']) ?></textarea></div>
<div class="fld"><label>Discount % *</label><input class="glass-input" type="number" step="0.5" min="1" max="90" name="discount_percent" value="<?= e(rtrim(rtrim($e0['discount_percent'], '0'), '.')) ?>"></div>
<div class="fld"><label>Coupon code</label><input class="glass-input" name="coupon_code" maxlength="20" value="<?= e($e0['coupon_code']) ?>" placeholder="e.g. DIWALI25"></div>
<div class="fld"><label>Valid from</label><input class="glass-input" type="date" name="valid_from" value="<?= e($e0['valid_from']) ?>"></div>
<div class="fld"><label>Valid to</label><input class="glass-input" type="date" name="valid_to" value="<?= e($e0['valid_to']) ?>"></div>
<div class="fld"><label>Type</label><select class="glass-input" name="offer_type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>" <?= $e0['offer_type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="fld" style="align-self:end"><label class="switch"><input type="checkbox" name="status" <?= $e0['status'] ? 'checked' : '' ?>> Enabled</label></div>
</div><button class="btn btn-primary" style="margin-top:16px;width:100%"><?= $edit ? 'Save changes' : 'Create offer' ?></button></form></div>
</div>
<?php admin_footer(); ?>
