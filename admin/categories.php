<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = $_POST['act'] ?? '';
    $name = trim($_POST['name'] ?? ''); $icon = trim($_POST['icon'] ?? ''); $sort = (int) ($_POST['sort_order'] ?? 0); $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    try {
        if ($act === 'add' || $act === 'save') {
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Category name is required.');
            $dup = $pdo->prepare("SELECT id FROM categories WHERE LOWER(name) = LOWER(?) AND id <> ?"); $dup->execute([$name, (int) ($_POST['id'] ?? 0)]);
            if ($dup->fetchColumn()) throw new RuntimeException('A category with that name already exists.');
            if ($act === 'add') { $pdo->prepare("INSERT INTO categories (name, icon, status, sort_order) VALUES (?,?,?,?)")->execute([$name, $icon, $status, $sort]); flash('ok', 'Category added.'); }
            else { $pdo->prepare("UPDATE categories SET name=?, icon=?, status=?, sort_order=? WHERE id=?")->execute([$name, $icon, $status, $sort, (int) $_POST['id']]); flash('ok', 'Category saved.'); }
            admin_log($pdo, 'category_' . $act, $name);
        } elseif ($act === 'delete') {
            $n = $pdo->prepare("SELECT COUNT(*) FROM menu_items WHERE category_id = ?"); $n->execute([(int) $_POST['id']]);
            if ($n->fetchColumn() > 0) throw new RuntimeException('This category still has dishes. Move or delete them first, or set it to Inactive instead.');
            $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([(int) $_POST['id']]); flash('ok', 'Category deleted.');
        }
    } catch (RuntimeException $e) { flash('err', $e->getMessage()); }
    header('Location: categories.php'); exit;
}
$cats = $pdo->query("SELECT c.*, COUNT(m.id) n FROM categories c LEFT JOIN menu_items m ON m.category_id = c.id GROUP BY c.id ORDER BY c.status, c.sort_order, c.name")->fetchAll();
admin_header($pdo, 'Categories', 'categories', 'Cuisines shown on the customer site. Inactive categories are hidden from customers.');
?>
<div class="card glass panel" style="margin-bottom:18px;"><h3>➕ Add category</h3>
<form method="post" class="toolbar" style="margin:0"><?= csrf_field() ?><input type="hidden" name="act" value="add">
    <input class="glass-input" name="icon" placeholder="Emoji 🍜" style="width:90px;min-width:0" maxlength="8"><input class="glass-input grow" name="name" placeholder="Category name" required maxlength="100">
    <input class="glass-input" type="number" name="sort_order" placeholder="Order" style="width:100px;min-width:0" value="0"><select class="glass-input" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select><button class="btn btn-primary btn-sm">Add</button></form></div>
<div class="card glass panel"><h3>All categories</h3>
<?php foreach ($cats as $c): ?>
<form method="post" class="toolbar" style="margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid var(--glass-edge)"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <input class="glass-input" name="icon" value="<?= e($c['icon']) ?>" style="width:80px;min-width:0" maxlength="8">
    <input class="glass-input grow" name="name" value="<?= e($c['name']) ?>" required>
    <input class="glass-input" type="number" name="sort_order" value="<?= (int) $c['sort_order'] ?>" style="width:90px;min-width:0" title="Sort order">
    <select class="glass-input" name="status"><option value="active" <?= $c['status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $c['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option></select>
    <a href="menu.php?cat=<?= $c['id'] ?>" class="st-badge" style="--c:#a855f7"><?= (int) $c['n'] ?> dishes</a>
    <button class="btn btn-primary btn-sm" name="act" value="save">Save</button><button class="btn btn-danger btn-sm" name="act" value="delete" onclick="return confirm('Delete this category?')">🗑</button>
</form>
<?php endforeach; ?></div>
<?php admin_footer(); ?>
