<?php
/** Shared by add-item.php and edit-item.php. Expects $pdo, and optionally $id (edit mode). */
require_once __DIR__ . '/_init.php'; admin_require();
$id = $id ?? 0;
$cats = $pdo->query("SELECT id, name FROM categories WHERE status='active' ORDER BY sort_order, name")->fetchAll();
$subs = $pdo->query("SELECT DISTINCT subcategory FROM menu_items WHERE subcategory IS NOT NULL AND subcategory <> '' ORDER BY subcategory")->fetchAll(PDO::FETCH_COLUMN);
$item = ['category_id' => $cats[0]['id'] ?? 0, 'name' => '', 'english_name' => '', 'native_name' => '', 'subcategory' => '', 'description' => '', 'price' => '', 'food_type' => 'veg', 'spice_level' => 'mild',
         'prep_time' => 15, 'stock_qty' => 50, 'low_stock_alert' => 10, 'origin_region' => '', 'is_special' => 0, 'is_chef_recommend' => 0, 'stock_status' => 'in_stock'];
if ($id) {
    $s = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?"); $s->execute([$id]); $row = $s->fetch();
    if (!$row) { flash('err', 'Dish not found.'); header('Location: menu.php'); exit; }
    $item = $row;
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = [
        'category_id' => (int) ($_POST['category_id'] ?? 0), 'name' => trim($_POST['name'] ?? ''), 'english_name' => trim($_POST['english_name'] ?? ''),
        'native_name' => trim($_POST['native_name'] ?? ''), 'subcategory' => trim($_POST['subcategory'] ?? ''), 'description' => trim($_POST['description'] ?? ''),
        'price' => $_POST['price'] ?? '', 'food_type' => $_POST['food_type'] ?? 'veg', 'spice_level' => $_POST['spice_level'] ?? 'none',
        'prep_time' => (int) ($_POST['prep_time'] ?? 15), 'stock_qty' => (int) ($_POST['stock_qty'] ?? 0), 'low_stock_alert' => (int) ($_POST['low_stock_alert'] ?? 10),
        'origin_region' => trim($_POST['origin_region'] ?? ''), 'is_special' => isset($_POST['is_special']) ? 1 : 0, 'is_chef_recommend' => isset($_POST['is_chef_recommend']) ? 1 : 0,
    ];
    if ($d['name'] === '' || mb_strlen($d['name']) > 150) $errors[] = 'Dish name is required (max 150 characters).';
    if (!is_numeric($d['price']) || $d['price'] < 0 || $d['price'] > 100000) $errors[] = 'Enter a valid price.';
    if (!in_array($d['food_type'], ['veg', 'jain', 'vegan', 'nonveg'], true)) $errors[] = 'Invalid food type.';
    if (!in_array($d['spice_level'], ['none', 'mild', 'medium', 'hot'], true)) $errors[] = 'Invalid spice level.';
    if ($d['prep_time'] < 1 || $d['prep_time'] > 180) $errors[] = 'Preparation time must be 1–180 minutes.';
    $chk = $pdo->prepare("SELECT id FROM categories WHERE id = ?"); $chk->execute([$d['category_id']]); if (!$chk->fetchColumn()) $errors[] = 'Choose a cuisine / category.';
    $dup = $pdo->prepare("SELECT id FROM menu_items WHERE category_id = ? AND LOWER(name) = LOWER(?) AND id <> ?"); $dup->execute([$d['category_id'], $d['name'], $id]);
    if ($dup->fetchColumn()) $errors[] = 'A dish named “' . $d['name'] . '” already exists in this cuisine — duplicates are not allowed.';
    $d['stock_status'] = (isset($_POST['available']) && $d['stock_qty'] > 0) ? 'in_stock' : 'out_of_stock';
    $d['price'] = round((float) $d['price'], 2);
    $item = array_merge($item, $d);

    $uploads = [];
    if (!$errors && !empty($_FILES['photos']['name'][0])) {
        foreach ($_FILES['photos']['name'] as $i => $nm) {
            if ($_FILES['photos']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            try { $uploads[] = save_dish_upload(['name' => $nm, 'tmp_name' => $_FILES['photos']['tmp_name'][$i], 'size' => $_FILES['photos']['size'][$i], 'error' => $_FILES['photos']['error'][$i]], $d['name']); }
            catch (RuntimeException $ex) { $errors[] = $nm . ': ' . $ex->getMessage(); }
        }
    }
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $cols = ['category_id', 'name', 'english_name', 'native_name', 'subcategory', 'description', 'price', 'food_type', 'spice_level', 'prep_time', 'stock_qty', 'low_stock_alert', 'origin_region', 'is_special', 'is_chef_recommend', 'stock_status'];
            $vals = array_map(fn($c) => $d[$c] === '' && in_array($c, ['english_name', 'native_name', 'subcategory', 'origin_region'], true) ? null : $d[$c], $cols);
            if ($id) { $pdo->prepare("UPDATE menu_items SET " . implode(',', array_map(fn($c) => "$c = ?", $cols)) . " WHERE id = ?")->execute([...$vals, $id]); }
            else { $pdo->prepare("INSERT INTO menu_items (" . implode(',', $cols) . ") VALUES (" . rtrim(str_repeat('?,', count($cols)), ',') . ")")->execute($vals); $id = (int) $pdo->lastInsertId(); }
            // remove photos
            foreach ((array) ($_POST['rm'] ?? []) as $mid) {
                $g = $pdo->prepare("SELECT image_path FROM menu_item_media WHERE id = ? AND menu_item_id = ?"); $g->execute([(int) $mid, $id]); $path = $g->fetchColumn();
                if ($path) {
                    $pdo->prepare("DELETE FROM menu_item_media WHERE id = ?")->execute([(int) $mid]);
                    $still = $pdo->prepare("SELECT COUNT(*) FROM menu_item_media WHERE image_path = ?"); $still->execute([$path]);
                    if (!$still->fetchColumn() && strpos($path, 'assets/uploads/menu/') === 0 && is_file(dirname(__DIR__) . '/' . $path)) @unlink(dirname(__DIR__) . '/' . $path);
                }
            }
            $next = (int) $pdo->query("SELECT COALESCE(MAX(sort_order),-1)+1 FROM menu_item_media WHERE menu_item_id = $id")->fetchColumn();
            foreach ($uploads as $path) $pdo->prepare("INSERT INTO menu_item_media (menu_item_id, image_path, sort_order) VALUES (?,?,?)")->execute([$id, $path, $next++]);
            if (!empty($_POST['primary'])) {   // chosen cover photo goes first
                $pdo->prepare("UPDATE menu_item_media SET sort_order = sort_order + 1 WHERE menu_item_id = ?")->execute([$id]);
                $pdo->prepare("UPDATE menu_item_media SET sort_order = 0 WHERE id = ? AND menu_item_id = ?")->execute([(int) $_POST['primary'], $id]);
            }
            $pdo->commit();
            admin_log($pdo, $_POST['mode'] === 'edit' ? 'item_edit' : 'item_add', $d['name']);
            flash('ok', '“' . $d['name'] . '” saved.');
            header('Location: ' . (isset($_POST['again']) ? 'add-item.php' : 'menu.php')); exit;
        } catch (PDOException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'That dish already exists in this cuisine.' : 'Database error: ' . $ex->getMessage(); }
    }
}
$media = [];
if ($id) { $m = $pdo->prepare("SELECT * FROM menu_item_media WHERE menu_item_id = ? ORDER BY sort_order, id"); $m->execute([$id]); $media = $m->fetchAll(); }

admin_header($pdo, $id ? 'Edit dish' : 'Add new dish', $id ? 'menu' : 'add-item', $id ? $item['name'] : 'Fill in the details — photos can be added now or later.', '<a class="btn btn-outline btn-sm" href="menu.php">← Back to menu</a>');
foreach ($errors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="card glass panel" novalidate>
    <?= csrf_field() ?><input type="hidden" name="mode" value="<?= $id ? 'edit' : 'add' ?>">
    <div class="fgrid">
        <div class="fld"><label>Dish name *</label><input class="glass-input" name="name" required maxlength="150" value="<?= e($item['name']) ?>"></div>
        <div class="fld"><label>English title <small>(if the name is in another language)</small></label><input class="glass-input" name="english_name" maxlength="180" value="<?= e($item['english_name']) ?>"></div>
        <div class="fld"><label>Native script name</label><input class="glass-input" name="native_name" maxlength="150" value="<?= e($item['native_name']) ?>"></div>
        <div class="fld"><label>Origin / region</label><input class="glass-input" name="origin_region" maxlength="120" value="<?= e($item['origin_region']) ?>"></div>
        <div class="fld"><label>Cuisine / category *</label><select class="glass-input" name="category_id"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $item['category_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Section <small>(Starters, Soups, Main Course…)</small></label><input class="glass-input" name="subcategory" list="subs" maxlength="60" value="<?= e($item['subcategory']) ?>"><datalist id="subs"><?php foreach ($subs as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></div>
        <div class="fld full"><label>Description</label><textarea class="glass-input" name="description" rows="3"><?= e($item['description']) ?></textarea></div>
    </div>
    <div class="fgrid c3" style="margin-top:16px;">
        <div class="fld"><label>Price (₹) *</label><input class="glass-input" type="number" step="0.01" min="0" name="price" required value="<?= e($item['price']) ?>"></div>
        <div class="fld"><label>Food type</label><select class="glass-input" name="food_type"><?php foreach (['veg' => '🟢 Veg', 'jain' => '🟡 Jain', 'vegan' => '🌱 Vegan', 'nonveg' => '🔴 Non-veg'] as $k => $l): ?><option value="<?= $k ?>" <?= $item['food_type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Spice level</label><select class="glass-input" name="spice_level"><?php foreach (['none' => 'None', 'mild' => 'Mild', 'medium' => 'Medium', 'hot' => 'Hot'] as $k => $l): ?><option value="<?= $k ?>" <?= $item['spice_level'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Prep time (min)</label><input class="glass-input" type="number" min="1" max="180" name="prep_time" value="<?= (int) $item['prep_time'] ?>"></div>
        <div class="fld"><label>Stock quantity</label><input class="glass-input" type="number" min="0" name="stock_qty" value="<?= (int) $item['stock_qty'] ?>"></div>
        <div class="fld"><label>Low-stock alert at</label><input class="glass-input" type="number" min="0" name="low_stock_alert" value="<?= (int) $item['low_stock_alert'] ?>"></div>
    </div>
    <div style="display:flex;gap:28px;flex-wrap:wrap;margin:18px 0;">
        <label class="switch"><input type="checkbox" name="available" <?= $item['stock_status'] === 'in_stock' ? 'checked' : '' ?>> Available to order</label>
        <label class="switch"><input type="checkbox" name="is_special" <?= $item['is_special'] ? 'checked' : '' ?>> Popular / special (home page)</label>
        <label class="switch"><input type="checkbox" name="is_chef_recommend" <?= $item['is_chef_recommend'] ? 'checked' : '' ?>> Chef's pick</label>
    </div>
    <div class="fld"><label>Photos <small>— JPG / PNG / WEBP, up to 5 MB each. One photo = 3D tilt, two or more = 360° spin.</small></label>
        <?php if ($media): ?><div class="img-grid" style="margin-bottom:12px;">
            <?php foreach ($media as $i => $m): ?><div class="im"><img src="../<?= e($m['image_path']) ?>" alt=""><label><input type="checkbox" name="rm[]" value="<?= $m['id'] ?>"> remove</label>
                <div style="text-align:center;font-size:.72rem;margin-top:4px;"><label style="cursor:pointer"><input type="radio" name="primary" value="<?= $m['id'] ?>"> cover</label></div></div><?php endforeach; ?></div><?php endif; ?>
        <input class="glass-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
    </div>
    <div style="display:flex;gap:10px;margin-top:22px;flex-wrap:wrap;">
        <button class="btn btn-primary"><?= $id ? '💾 Save changes' : '➕ Add dish' ?></button>
        <?php if (!$id): ?><button class="btn btn-outline" name="again" value="1">Save &amp; add another</button><?php endif; ?>
        <a class="btn btn-outline" href="menu.php">Cancel</a>
    </div>
</form>
<?php admin_footer(); ?>
