<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['act'] ?? '') === 'delete') {
        $id = (int) $_POST['id'];
        $nm = $pdo->prepare("SELECT name FROM menu_items WHERE id = ?"); $nm->execute([$id]); $name = $nm->fetchColumn();
        $paths = $pdo->prepare("SELECT image_path FROM menu_item_media WHERE menu_item_id = ?"); $paths->execute([$id]); $paths = $paths->fetchAll(PDO::FETCH_COLUMN);
        try {
            $pdo->prepare("DELETE FROM menu_items WHERE id = ?")->execute([$id]); admin_log($pdo, 'item_delete', (string) $name); flash('ok', 'Deleted “' . $name . '”.');
            foreach ($paths as $pa) {   // remove photos uploaded by admins that nothing else uses (the bundled cuisine photos are never deleted)
                $used = $pdo->prepare("SELECT COUNT(*) FROM menu_item_media WHERE image_path = ?"); $used->execute([$pa]);
                if (!$used->fetchColumn() && preg_match('#^assets/uploads/menu/(?!(indian|italian|japanese|korean|mexican)-\d+-)[a-z0-9\-]+\.(jpg|png|webp)$#', $pa) && is_file(dirname(__DIR__) . '/' . $pa)) @unlink(dirname(__DIR__) . '/' . $pa);
            }
        }
        catch (PDOException $e) { flash('err', 'Could not delete: ' . $e->getMessage()); }
    }
    header('Location: menu.php?' . http_build_query(array_diff_key($_GET, ['page' => 1]))); exit;
}
$cats = $pdo->query("SELECT id, name FROM categories WHERE status='active' ORDER BY sort_order, name")->fetchAll();
$f = ['q' => trim($_GET['q'] ?? ''), 'cat' => (int) ($_GET['cat'] ?? 0), 'st' => $_GET['st'] ?? '', 'type' => $_GET['type'] ?? ''];
$where = ["c.status = 'active'"]; $p = [];
if ($f['q'] !== '') { $where[] = "(m.name LIKE ? OR m.english_name LIKE ? OR m.native_name LIKE ?)"; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
if ($f['cat']) { $where[] = "m.category_id = ?"; $p[] = $f['cat']; }
if ($f['st'] === 'out') $where[] = "m.stock_status = 'out_of_stock'"; elseif ($f['st'] === 'low') $where[] = "m.stock_qty <= m.low_stock_alert"; elseif ($f['st'] === 'in') $where[] = "m.stock_status = 'in_stock'";
if (in_array($f['type'], ['veg', 'jain', 'vegan', 'nonveg'], true)) { $where[] = "m.food_type = ?"; $p[] = $f['type']; }
$W = implode(' AND ', $where);
$c = $pdo->prepare("SELECT COUNT(*) FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE $W"); $c->execute($p); $total = (int) $c->fetchColumn();
[$off, $per, $pager] = paginate($total, 20);
$st = $pdo->prepare("SELECT m.*, c.name cat, (SELECT image_path FROM menu_item_media x WHERE x.menu_item_id = m.id ORDER BY sort_order, id LIMIT 1) AS img
                     FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE $W ORDER BY c.sort_order, m.id LIMIT $per OFFSET $off"); $st->execute($p);
$rows = $st->fetchAll();
admin_header($pdo, 'Manage menu', 'menu', "$total dishes found", '<a class="btn btn-primary btn-sm" href="add-item.php">➕ Add new dish</a>');
?>
<form class="toolbar" method="get">
    <input class="glass-input grow" name="q" value="<?= e($f['q']) ?>" placeholder="Search dish name…">
    <select class="glass-input" name="cat"><option value="0">All cuisines</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $f['cat'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <select class="glass-input" name="type"><option value="">Any type</option><?php foreach (['veg' => '🟢 Veg', 'jain' => 'Jain', 'vegan' => 'Vegan', 'nonveg' => '🔴 Non-veg'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <select class="glass-input" name="st"><option value="">Any stock</option><option value="in" <?= $f['st'] === 'in' ? 'selected' : '' ?>>Available</option><option value="low" <?= $f['st'] === 'low' ? 'selected' : '' ?>>Low stock</option><option value="out" <?= $f['st'] === 'out' ? 'selected' : '' ?>>Sold out</option></select>
    <button class="btn btn-primary btn-sm">Filter</button><a class="btn btn-outline btn-sm" href="menu.php">Reset</a>
</form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th></th><th>Dish</th><th>Cuisine / section</th><th>Price</th><th>Type</th><th>Stock</th><th>Available</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $m): ?>
<tr>
    <td><?php if ($m['img']): ?><img class="thumb" loading="lazy" src="../<?= e($m['img']) ?>" alt=""><?php else: ?><div class="thumb" style="display:flex;align-items:center;justify-content:center">🍽️</div><?php endif; ?></td>
    <td><b><?= e($m['name']) ?></b><?= $m['is_special'] ? ' <span class="st-badge" style="--c:#f59e0b">⭐ Special</span>' : '' ?><div class="sub"><?= e($m['english_name'] ?: $m['native_name']) ?></div></td>
    <td><?= e($m['cat']) ?><div class="sub"><?= e($m['subcategory']) ?></div></td>
    <td><b><?= money($m['price']) ?></b></td>
    <td><?= ['veg' => '🟢 Veg', 'jain' => '🟡 Jain', 'vegan' => '🌱 Vegan', 'nonveg' => '🔴 Non-veg'][$m['food_type']] ?></td>
    <td><span class="st-badge" style="--c:<?= $m['stock_qty'] <= 0 ? '#ef4444' : ($m['stock_qty'] <= $m['low_stock_alert'] ? '#f59e0b' : '#22c55e') ?>"><?= (int) $m['stock_qty'] ?></span></td>
    <td><label class="switch"><input type="checkbox" <?= $m['stock_status'] === 'in_stock' ? 'checked' : '' ?> onchange="toggleAvail(<?= $m['id'] ?>,this)"></label></td>
    <td><div class="actions"><a class="btn btn-outline btn-sm" href="edit-item.php?id=<?= $m['id'] ?>">✏️ Edit</a>
        <form method="post" data-confirm="Delete “<?= e($m['name']) ?>” permanently?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn btn-danger btn-sm">🗑</button></form></div></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted center" style="padding:30px;">No dishes match.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?= $pager ?>
<?php admin_footer('<script>async function toggleAvail(id,el){const d=await adminPost("api.php?a=availability",{id:id,on:el.checked});if(!d.ok){alert(d.msg);el.checked=!el.checked;}}</script>'); ?>
