<?php
require_once __DIR__ . '/_init.php'; admin_require();
$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = $_POST['act'] ?? ''; $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($act === 'save') {
            $name = trim($_POST['name'] ?? ''); $price = (float) ($_POST['price'] ?? 0); $desc = trim($_POST['description'] ?? '');
            $qty = array_filter(array_map('intval', (array) ($_POST['qty'] ?? [])), fn($q) => $q > 0);
            if ($name === '') throw new RuntimeException('Combo name is required.');
            if ($price <= 0) throw new RuntimeException('Enter the combo price.');
            if (!$qty) throw new RuntimeException('Pick at least one dish (quantity 1 or more).');
            $d = $pdo->prepare("SELECT id FROM combos WHERE LOWER(name) = LOWER(?) AND id <> ?"); $d->execute([$name, $id]); if ($d->fetchColumn()) throw new RuntimeException('A combo with that name already exists.');
            $pdo->beginTransaction();
            if ($id) { $pdo->prepare("UPDATE combos SET name=?, description=?, price=?, status=? WHERE id=?")->execute([$name, $desc, $price, isset($_POST['status']) ? 1 : 0, $id]); $pdo->prepare("DELETE FROM combo_items WHERE combo_id=?")->execute([$id]); }
            else { $pdo->prepare("INSERT INTO combos (name, description, price, status) VALUES (?,?,?,?)")->execute([$name, $desc, $price, isset($_POST['status']) ? 1 : 0]); $id = (int) $pdo->lastInsertId(); }
            $ins = $pdo->prepare("INSERT INTO combo_items (combo_id, menu_item_id, quantity) VALUES (?,?,?)");
            foreach ($qty as $mid => $q) $ins->execute([$id, (int) $mid, $q]);
            $pdo->commit(); admin_log($pdo, 'combo_save', $name); flash('ok', 'Combo saved.');
        } elseif ($act === 'delete') { $pdo->prepare("DELETE FROM combos WHERE id = ?")->execute([$id]); flash('ok', 'Combo deleted.'); }
        elseif ($act === 'toggle') { $pdo->prepare("UPDATE combos SET status = 1 - status WHERE id = ?")->execute([$id]); }
    } catch (RuntimeException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('err', $e->getMessage()); header('Location: combos.php' . ($id ? '?edit=' . $id : '')); exit; }
    header('Location: combos.php'); exit;
}
$ci = [];
if (!empty($_GET['edit'])) { $s = $pdo->prepare("SELECT * FROM combos WHERE id = ?"); $s->execute([(int) $_GET['edit']]); $edit = $s->fetch() ?: null;
    if ($edit) { $r = $pdo->prepare("SELECT menu_item_id, quantity FROM combo_items WHERE combo_id = ?"); $r->execute([$edit['id']]); $ci = $r->fetchAll(PDO::FETCH_KEY_PAIR); } }
$combos = $pdo->query("SELECT c.*, GROUP_CONCAT(CONCAT(ci.quantity,'× ',m.name) SEPARATOR ', ') items FROM combos c LEFT JOIN combo_items ci ON ci.combo_id = c.id LEFT JOIN menu_items m ON m.id = ci.menu_item_id GROUP BY c.id ORDER BY c.id DESC")->fetchAll();
$dishes = $pdo->query("SELECT m.id, m.name, cat.name cat FROM menu_items m JOIN categories cat ON cat.id = m.category_id WHERE cat.status='active' ORDER BY cat.sort_order, m.name")->fetchAll();
$e0 = $edit ?: ['id' => 0, 'name' => '', 'description' => '', 'price' => '', 'status' => 1];
admin_header($pdo, 'Combos', 'combos', 'Bundle dishes at a special price. Stock of every dish inside is reduced when a combo is ordered.');
?>
<div class="panel-grid pg-2">
<div class="card glass panel"><h3>All combos</h3>
<?php foreach ($combos as $c): ?><div style="padding:12px 0;border-bottom:1px solid var(--glass-edge);display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
  <div style="flex:1;min-width:200px"><b><?= e($c['name']) ?></b> <?= $c['status'] ? '' : '<span class="st-badge" style="--c:#999">Off</span>' ?><div class="muted"><?= e($c['items'] ?: 'No dishes') ?></div></div>
  <b><?= money($c['price']) ?></b>
  <div class="actions"><a class="btn btn-outline btn-sm" href="?edit=<?= $c['id'] ?>">✏️</a>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-outline btn-sm" name="act" value="toggle"><?= $c['status'] ? 'Pause' : 'Enable' ?></button></form>
  <form method="post" data-confirm="Delete this combo?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-danger btn-sm" name="act" value="delete">🗑</button></form></div></div>
<?php endforeach; ?></div>
<div class="card glass panel"><h3><?= $edit ? '✏️ Edit combo' : '➕ New combo' ?><?php if ($edit): ?><a href="combos.php">cancel</a><?php endif; ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int) $e0['id'] ?>">
<div class="fld" style="margin-bottom:12px"><label>Name *</label><input class="glass-input" name="name" required value="<?= e($e0['name']) ?>"></div>
<div class="fld" style="margin-bottom:12px"><label>Description</label><textarea class="glass-input" name="description" rows="2"><?= e($e0['description']) ?></textarea></div>
<div class="fld" style="margin-bottom:12px"><label>Combo price (₹) *</label><input class="glass-input" type="number" step="1" min="1" name="price" value="<?= e($e0['price']) ?>"></div>
<div class="fld"><label>Dishes in the combo <small>— set quantity, leave 0 to skip</small></label>
<input class="glass-input" id="dish-filter" placeholder="Filter dishes…" style="margin-bottom:8px">
<div style="max-height:260px;overflow:auto;border:1px solid var(--glass-edge);border-radius:14px;padding:8px;" id="dish-list">
<?php foreach ($dishes as $d): ?><div class="dish-row" style="display:flex;gap:8px;align-items:center;padding:4px 2px;"><input class="glass-input" type="number" min="0" max="9" name="qty[<?= $d['id'] ?>]" value="<?= (int) ($ci[$d['id']] ?? 0) ?>" style="width:64px;padding:6px 8px"><span style="font-size:.85rem"><?= e($d['name']) ?> <span class="muted">· <?= e($d['cat']) ?></span></span></div><?php endforeach; ?></div></div>
<label class="switch" style="margin:14px 0"><input type="checkbox" name="status" <?= $e0['status'] ? 'checked' : '' ?>> Enabled</label>
<button class="btn btn-primary" style="width:100%"><?= $edit ? 'Save combo' : 'Create combo' ?></button></form></div>
</div>
<?php admin_footer('<script>document.getElementById("dish-filter").oninput=function(){var v=this.value.toLowerCase();document.querySelectorAll(".dish-row").forEach(function(r){r.style.display=r.textContent.toLowerCase().includes(v)?"":"none";});};</script>'); ?>
