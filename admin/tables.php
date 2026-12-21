<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = $_POST['act'] ?? ''; $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($act === 'add' || $act === 'save') {
            $no = (int) ($_POST['table_no'] ?? 0); $seats = max(1, min(30, (int) ($_POST['seats'] ?? 4))); $label = trim($_POST['label'] ?? '') ?: "Table $no";
            if ($no < 1 || $no > 999) throw new RuntimeException('Table number must be 1–999.');
            $d = $pdo->prepare("SELECT id FROM restaurant_tables WHERE table_no = ? AND id <> ?"); $d->execute([$no, $id]); if ($d->fetchColumn()) throw new RuntimeException("Table $no already exists.");
            if ($act === 'add') $pdo->prepare("INSERT INTO restaurant_tables (table_no, label, seats, qr_token) VALUES (?,?,?,?)")->execute([$no, $label, $seats, 'tbl-' . bin2hex(random_bytes(4))]);
            else $pdo->prepare("UPDATE restaurant_tables SET table_no=?, label=?, seats=? WHERE id=?")->execute([$no, $label, $seats, $id]);
            flash('ok', 'Table saved.');
        } elseif ($act === 'delete') { $pdo->prepare("DELETE FROM restaurant_tables WHERE id = ?")->execute([$id]); flash('ok', 'Table removed.'); }
    } catch (RuntimeException $e) { flash('err', $e->getMessage()); }
    header('Location: tables.php'); exit;
}
$tables = $pdo->query("SELECT t.*, (SELECT COUNT(*) FROM orders o WHERE o.table_no = t.table_no AND o.status IN ('placed','confirmed','preparing','ready','served')) busy,
                        (SELECT order_code FROM orders o WHERE o.table_no = t.table_no AND o.status IN ('placed','confirmed','preparing','ready','served') ORDER BY id DESC LIMIT 1) code FROM restaurant_tables t ORDER BY table_no")->fetchAll();
$base = site_url($pdo, '');
admin_header($pdo, 'Tables & QR codes', 'tables', 'Print a QR for every table. Guests scan it and their orders go straight to that table.', '<button class="btn btn-primary btn-sm" onclick="window.print()">🖨 Print QR sheet</button>');
?>
<div class="alert alert-success no-print">QR codes open: <b><?= e($base) ?>?table=N</b>. If you test on a phone, set <a href="settings.php" style="text-decoration:underline">Public site URL</a> to your computer's address (e.g. http://192.168.1.5/person1) — <code>localhost</code> only works on this computer.</div>
<div class="panel-grid pg-2 no-print">
<div class="card glass panel"><h3>Tables <span class="muted"><?= count($tables) ?></span></h3>
<?php foreach ($tables as $t): ?>
<form method="post" class="toolbar" style="margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
    <input class="glass-input" type="number" name="table_no" value="<?= (int) $t['table_no'] ?>" style="width:80px;min-width:0"><input class="glass-input grow" name="label" value="<?= e($t['label']) ?>"><input class="glass-input" type="number" name="seats" value="<?= (int) $t['seats'] ?>" style="width:80px;min-width:0" title="Seats">
    <?= $t['busy'] ? '<a class="st-badge" style="--c:#f59e0b" href="orders.php?q=' . e($t['code']) . '">Occupied</a>' : '<span class="st-badge" style="--c:#22c55e">Free</span>' ?>
    <button class="btn btn-primary btn-sm" name="act" value="save">Save</button><button class="btn btn-danger btn-sm" name="act" value="delete" onclick="return confirm('Remove this table?')">🗑</button></form>
<?php endforeach; ?></div>
<div class="card glass panel"><h3>➕ Add table</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="add">
    <div class="fgrid"><div class="fld"><label>Table no.</label><input class="glass-input" type="number" name="table_no" value="<?= (int) (($tables ? max(array_column($tables, 'table_no')) : 0) + 1) ?>"></div><div class="fld"><label>Seats</label><input class="glass-input" type="number" name="seats" value="4"></div>
    <div class="fld full"><label>Label (optional)</label><input class="glass-input" name="label" placeholder="e.g. Garden 1"></div></div><button class="btn btn-primary" style="width:100%;margin-top:14px">Add table</button></form></div>
</div>
<div class="card glass panel"><h3>QR codes</h3><div class="grid grid-4">
<?php foreach ($tables as $t): ?><div class="card glass qr-card"><div class="qr-box" data-url="<?= e(site_url($pdo, '?table=' . $t['table_no'])) ?>"></div><h4><?= e($t['label']) ?></h4><span class="tag-pill"><?= (int) $t['seats'] ?> seats</span><div class="muted" style="margin-top:6px;font-size:.75rem">Scan to order</div></div><?php endforeach; ?></div></div>
<?php admin_footer('<script src="../assets/vendor/qrcode.js"></script><script src="../assets/js/qr.js"></script><script>document.querySelectorAll(".qr-box").forEach(function(el){SMQR.render(el,el.dataset.url,150);});</script>'); ?>
