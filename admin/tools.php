<?php
require_once __DIR__ . '/_init.php'; admin_require();
$tab = in_array($_GET['tab'] ?? '', ['bulk', 'csv', 'allergens', 'purchase', 'similar', 'backup'], true) ? $_GET['tab'] : 'bulk';
$cats = $pdo->query("SELECT id, name FROM categories ORDER BY sort_order, name")->fetchAll(PDO::FETCH_KEY_PAIR);
$CSV_COLS = ['id', 'category', 'name', 'english_name', 'subcategory', 'price', 'food_type', 'spice_level', 'stock_qty', 'prep_time', 'allergens', 'description'];

/* ---------- downloads (before any HTML) ---------- */
if ($tab === 'csv' && ($_GET['export'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="menu-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $CSV_COLS);
    foreach ($pdo->query("SELECT m.id, c.name category, m.name, m.english_name, m.subcategory, m.price, m.food_type, m.spice_level, m.stock_qty, m.prep_time, m.allergens, m.description FROM menu_items m JOIN categories c ON c.id = m.category_id ORDER BY c.sort_order, m.id")->fetchAll(PDO::FETCH_NUM) as $r) fputcsv($o, $r);
    admin_log($pdo, 'menu_export', 'csv'); exit;
}
if ($tab === 'backup' && ($_GET['download'] ?? '') === '1') {
    if (!admin_can('settings')) { http_response_code(403); die('Only the owner can download a backup.'); }
    if (!csrf_ok_get($_GET['t'] ?? '')) { http_response_code(419); die('Session expired — go back and try again.'); }
    header('Content-Type: application/sql; charset=utf-8'); header('Content-Disposition: attachment; filename="smartmenu-backup-' . date('Ymd-His') . '.sql"');
    echo "-- Smart Menu backup " . date('c') . "\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n";
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
        if ($t === 'rate_limits') continue;
        echo "DROP TABLE IF EXISTS `$t`;\n" . $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1] . ";\n";
        $st = $pdo->query("SELECT * FROM `$t`"); $batch = [];
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            if (count($batch) >= 200) { echo "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n"; $batch = []; }
        }
        if ($batch) echo "INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n";
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n"; admin_log($pdo, 'backup_download', 'sql'); exit;
}

/* ---------- actions ---------- */
$report = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_ok()) throw new RuntimeException('Session expired — please try again.');
        $act = $_POST['act'] ?? '';
        if ($act === 'price') {
            $pct = (float) ($_POST['percent'] ?? 0); $cid = (int) ($_POST['category'] ?? 0);
            if ($pct < -50 || $pct > 100 || $pct == 0) throw new RuntimeException('Enter a percentage between -50 and +100 (not 0).');
            $u = $pdo->prepare("UPDATE menu_items SET price = GREATEST(1, ROUND(price * (1 + ? / 100))) " . ($cid ? "WHERE category_id = ?" : "WHERE ? = 0")); $u->execute([$pct, $cid]);
            admin_log($pdo, 'bulk_price', ($pct > 0 ? '+' : '') . $pct . '% on ' . ($cid ? ($cats[$cid] ?? "cat $cid") : 'all dishes') . ' (' . $u->rowCount() . ' dishes)'); flash('ok', $u->rowCount() . ' dish prices changed by ' . $pct . '%.');
        } elseif ($act === 'stock') {
            $cid = (int) ($_POST['category'] ?? 0); $mode = $_POST['mode'] ?? ''; $qty = max(1, min(500, (int) ($_POST['qty'] ?? 50)));
            if (!$cid || !isset($cats[$cid])) throw new RuntimeException('Choose a cuisine.');
            if ($mode === 'out') $u = $pdo->prepare("UPDATE menu_items SET stock_status = 'out_of_stock' WHERE category_id = ?");
            else { $u = $pdo->prepare("UPDATE menu_items SET stock_status = 'in_stock', stock_qty = GREATEST(stock_qty, ?) WHERE category_id = ?"); }
            $mode === 'out' ? $u->execute([$cid]) : $u->execute([$qty, $cid]);
            admin_log($pdo, 'bulk_stock', ($mode === 'out' ? 'sold out: ' : 'back in stock: ') . $cats[$cid] . ' (' . $u->rowCount() . ')'); flash('ok', $u->rowCount() . ' dishes updated.');
        } elseif ($act === 'prep') {
            $cid = (int) ($_POST['category'] ?? 0); $min = max(1, min(180, (int) ($_POST['minutes'] ?? 15)));
            $u = $pdo->prepare("UPDATE menu_items SET prep_time = ? " . ($cid ? "WHERE category_id = ?" : "WHERE ? = 0")); $u->execute([$min, $cid]);
            admin_log($pdo, 'bulk_prep', "$min min on " . ($cid ? $cats[$cid] : 'all') . ' (' . $u->rowCount() . ')'); flash('ok', $u->rowCount() . ' dishes now take ' . $min . ' min.');
        } elseif ($act === 'autotag') {
            $rows = $pdo->query("SELECT id, name, english_name, description, subcategory FROM menu_items WHERE allergens IS NULL OR allergens = ''")->fetchAll();
            $up = $pdo->prepare("UPDATE menu_items SET allergens = ? WHERE id = ?");
            foreach ($rows as $r) $up->execute([suggest_allergens($r['name'] . ' ' . $r['english_name'] . ' ' . $r['description'] . ' ' . $r['subcategory']), $r['id']]);
            admin_log($pdo, 'allergen_autotag', count($rows) . ' dishes'); flash('ok', count($rows) . ' dishes got a SUGGESTED allergen list. Please review them below — a computer guess is not a safety check.'); 
        } elseif ($act === 'import') {
            if (empty($_FILES['csv']['tmp_name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Please choose a CSV file.');
            if ($_FILES['csv']['size'] > 2 * 1024 * 1024) throw new RuntimeException('File is too big (max 2 MB).');
            $fh = fopen($_FILES['csv']['tmp_name'], 'r'); $head = fgetcsv($fh); if ($head) $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
            $head = array_map(fn($h) => strtolower(trim((string) $h)), $head ?: []);
            foreach (['category', 'name', 'price'] as $req) if (!in_array($req, $head, true)) throw new RuntimeException("The CSV needs a '$req' column. Download the export to see the right layout.");
            $catByName = array_change_key_case(array_flip($cats), CASE_LOWER);
            $find = $pdo->prepare("SELECT id FROM menu_items WHERE category_id = ? AND LOWER(name) = LOWER(?) LIMIT 1");
            $ins = $pdo->prepare("INSERT INTO menu_items (category_id, name, english_name, subcategory, description, price, food_type, spice_level, stock_qty, stock_status, prep_time, allergens) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $upd = $pdo->prepare("UPDATE menu_items SET price = ?, stock_qty = ?, stock_status = IF(? > 0, 'in_stock', 'out_of_stock'), prep_time = ?, allergens = COALESCE(?, allergens), description = COALESCE(?, description) WHERE id = ?");
            $created = $updated = 0; $skipped = []; $line = 1;
            $pdo->beginTransaction();
            while (($r = fgetcsv($fh)) !== false) {
                $line++; if (count(array_filter($r, fn($x) => trim((string) $x) !== '')) === 0) continue;
                $d = []; foreach ($head as $i => $h) $d[$h] = trim((string) ($r[$i] ?? ''));
                $price = (float) ($d['price'] ?? 0); $name = $d['name'] ?? ''; $cid = $catByName[strtolower($d['category'] ?? '')] ?? 0;
                if ($name === '' || mb_strlen($name) > 120) { $skipped[] = "Line $line: name missing or too long"; continue; }
                if (!$cid) { $skipped[] = "Line $line ($name): cuisine '" . ($d['category'] ?? '') . "' does not exist"; continue; }
                if ($price <= 0 || $price > 100000) { $skipped[] = "Line $line ($name): price must be 1–100000"; continue; }
                $ft = in_array($d['food_type'] ?? '', ['veg', 'vegan', 'jain', 'nonveg'], true) ? $d['food_type'] : 'veg';
                $sp = in_array($d['spice_level'] ?? '', ['none', 'mild', 'medium', 'hot'], true) ? $d['spice_level'] : 'none';
                $stock = isset($d['stock_qty']) && $d['stock_qty'] !== '' ? max(0, (int) $d['stock_qty']) : 50; $prep = max(1, min(180, (int) ($d['prep_time'] ?? 15) ?: 15));
                $al = ($d['allergens'] ?? '') !== '' ? implode(',', array_values(array_intersect(explode(',', strtolower(str_replace(' ', '', $d['allergens']))), array_merge(array_keys(allergen_names()), ['none'])))) : null;
                $id = (int) ($d['id'] ?? 0);
                if ($id) { $ex = $pdo->prepare("SELECT id FROM menu_items WHERE id = ?"); $ex->execute([$id]); if (!$ex->fetchColumn()) { $skipped[] = "Line $line ($name): id $id not found"; continue; } }
                else { $find->execute([$cid, $name]); $id = (int) $find->fetchColumn(); }
                if ($id) { $upd->execute([$price, $stock, $stock, $prep, $al ?: null, ($d['description'] ?? '') !== '' ? $d['description'] : null, $id]); $updated++; }
                else { $ins->execute([$cid, $name, $d['english_name'] ?? null ?: null, $d['subcategory'] ?? '' ?: null, $d['description'] ?? '', $price, $ft, $sp, $stock, $stock > 0 ? 'in_stock' : 'out_of_stock', $prep, $al ?: null]); $created++; }
            }
            $pdo->commit(); fclose($fh);
            admin_log($pdo, 'menu_import', "created $created, updated $updated, skipped " . count($skipped));
            $report = ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('err', $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong — nothing was changed. Check the file and try again.'); error_log('tools: ' . $e->getMessage()); }
}

/* ---------- data for the tabs ---------- */
$low = $pdo->query("SELECT m.id, m.name, c.name cat, m.stock_qty, m.low_stock_alert, GREATEST(m.low_stock_alert * 3 - m.stock_qty, 10) AS reorder FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE m.stock_qty <= m.low_stock_alert ORDER BY m.stock_qty, c.name, m.name")->fetchAll();
$dishes = $tab === 'allergens' ? $pdo->query("SELECT m.id, m.name, m.allergens, c.name cat FROM menu_items m JOIN categories c ON c.id = m.category_id ORDER BY (m.allergens IS NULL) DESC, c.name, m.name")->fetchAll() : [];
$pairs = [];
if ($tab === 'similar') {
    $all = $pdo->query("SELECT m.id, m.name, m.category_id, c.name cat, m.price FROM menu_items m JOIN categories c ON c.id = m.category_id ORDER BY m.category_id, m.id")->fetchAll();
    $norm = fn($s) => trim(preg_replace('/\s+/', ' ', preg_replace('/\(.*?\)|[^a-z0-9 ]/u', ' ', mb_strtolower($s))));
    $n = count($all);
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
        if ($all[$i]['category_id'] !== $all[$j]['category_id']) continue;
        $a = $norm($all[$i]['name']); $b = $norm($all[$j]['name']); if ($a === '' || $b === '') continue;
        similar_text($a, $b, $pct); if ($pct >= 82) $pairs[] = [$all[$i], $all[$j], round($pct)];
    }
}
$tok = csrf_token();
admin_header($pdo, 'Menu tools', 'tools', 'Bulk edits, CSV import/export, allergen labels, shopping list, look-alike finder and backups.');
?>
<div class="toolbar"><?php foreach (['bulk' => '⚡ Bulk edit', 'csv' => '📄 CSV import/export', 'allergens' => '⚠️ Allergens', 'purchase' => '🛒 Purchase list', 'similar' => '👯 Look-alike dishes', 'backup' => '💾 Backup'] as $k => $lb): ?>
<a class="btn <?= $tab === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?tab=<?= $k ?>"><?= $lb ?></a><?php endforeach; ?></div>

<?php if ($tab === 'bulk'): ?>
<div class="panel-grid pg-3">
<form method="post" class="card glass panel" data-confirm="Change prices for all selected dishes?"><?= csrf_field() ?><input type="hidden" name="act" value="price"><h3>💰 Change prices by %</h3>
<div class="fld"><label>Cuisine</label><select class="glass-input" name="category"><option value="0">All dishes</option><?php foreach ($cats as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></div>
<div class="fld" style="margin:10px 0"><label>Percent (e.g. 10 = +10%, -5 = −5%)</label><input class="glass-input" type="number" name="percent" step="0.5" min="-50" max="100" required></div><button class="btn btn-primary">Apply</button></form>
<form method="post" class="card glass panel" data-confirm="Update availability for this whole cuisine?"><?= csrf_field() ?><input type="hidden" name="act" value="stock"><h3>📦 Sold out / back in stock</h3>
<div class="fld"><label>Cuisine</label><select class="glass-input" name="category"><?php foreach ($cats as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></div>
<div class="fld" style="margin:10px 0"><label>Action</label><select class="glass-input" name="mode"><option value="out">Mark everything sold out</option><option value="in">Back in stock (min. quantity below)</option></select></div>
<div class="fld" style="margin-bottom:10px"><label>Quantity when back in stock</label><input class="glass-input" type="number" name="qty" value="50" min="1" max="500"></div><button class="btn btn-primary">Apply</button></form>
<form method="post" class="card glass panel"><?= csrf_field() ?><input type="hidden" name="act" value="prep"><h3>⏱ Preparation time</h3>
<div class="fld"><label>Cuisine</label><select class="glass-input" name="category"><option value="0">All dishes</option><?php foreach ($cats as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></div>
<div class="fld" style="margin:10px 0"><label>Minutes</label><input class="glass-input" type="number" name="minutes" value="15" min="1" max="180"></div><button class="btn btn-primary">Apply</button></form>
</div>

<?php elseif ($tab === 'csv'): ?>
<div class="panel-grid pg-eq">
<div class="card glass panel"><h3>⬇ Export the whole menu</h3><p class="muted">Opens in Excel. Edit prices, stock, prep time or descriptions, then import it back.</p><a class="btn btn-primary" href="?tab=csv&export=1">Download menu.csv</a>
<p class="muted" style="margin-top:12px">Columns: <code><?= e(implode(', ', $CSV_COLS)) ?></code></p></div>
<form method="post" enctype="multipart/form-data" class="card glass panel"><?= csrf_field() ?><input type="hidden" name="act" value="import"><h3>⬆ Import</h3>
<p class="muted">Rows with an <b>id</b> update that dish. Rows without an id create a new dish — unless a dish with the same name already exists in that cuisine (then it is updated, never duplicated). The cuisine must already exist. Everything is saved in one go.</p>
<input type="file" name="csv" accept=".csv,text/csv" class="glass-input" required style="margin:10px 0"><br><button class="btn btn-primary">Import CSV</button></form>
</div>
<?php if ($report): ?><div class="card glass panel" style="margin-top:14px"><h3>Import result</h3><p>✅ Created <b><?= $report['created'] ?></b> · ✏️ Updated <b><?= $report['updated'] ?></b> · ⏭ Skipped <b><?= count($report['skipped']) ?></b></p>
<?php foreach (array_slice($report['skipped'], 0, 30) as $s): ?><div class="sub">• <?= e($s) ?></div><?php endforeach; ?></div><?php endif; ?>

<?php elseif ($tab === 'allergens'): $unt = count(array_filter($dishes, fn($d) => $d['allergens'] === null || $d['allergens'] === '')); ?>
<div class="alert alert-error" style="margin-bottom:14px">⚠️ <b>Please verify these.</b> The “suggest” button only guesses from dish names and descriptions. Customers rely on this for allergies, so check each dish against your real recipe. Dishes with no allergen info are never shown as “free from” anything.</div>
<form method="post" class="toolbar"><?= csrf_field() ?><input type="hidden" name="act" value="autotag"><button class="btn btn-primary btn-sm" <?= $unt ? '' : 'disabled' ?>>✨ Suggest labels for <?= $unt ?> untagged dishes</button><span class="muted"><?= count($dishes) - $unt ?> of <?= count($dishes) ?> dishes have labels.</span></form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dish</th><?php foreach (allergen_names() as $n): ?><th><?= e($n) ?></th><?php endforeach; ?><th>None</th></tr></thead><tbody>
<?php foreach ($dishes as $d): $has = array_filter(explode(',', (string) $d['allergens'])); ?>
<tr data-id="<?= $d['id'] ?>"><td><b><?= e($d['name']) ?></b><div class="sub"><?= e($d['cat']) ?><?= $d['allergens'] === null ? ' · <span style="color:#f59e0b">not set</span>' : '' ?></div></td>
<?php foreach (allergen_names() as $code => $n): ?><td><input type="checkbox" class="al" value="<?= $code ?>" <?= in_array($code, $has, true) ? 'checked' : '' ?>></td><?php endforeach; ?>
<td><input type="checkbox" class="al-none" <?= $d['allergens'] === 'none' ? 'checked' : '' ?>></td></tr><?php endforeach; ?></tbody></table></div></div>

<?php elseif ($tab === 'purchase'): ?>
<div class="toolbar no-print"><button class="btn btn-primary btn-sm" onclick="window.print()">🖨 Print list</button><span class="muted">Dishes at or below their low-stock alert. “Order” is a suggestion: 3× the alert level minus what is left (min 10).</span></div>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dish</th><th>Cuisine</th><th>Left</th><th>Alert at</th><th>Suggested order</th><th class="no-print"></th></tr></thead><tbody>
<?php foreach ($low as $r): ?><tr><td><b><?= e($r['name']) ?></b></td><td><?= e($r['cat']) ?></td><td><span class="st-badge" style="--c:<?= $r['stock_qty'] <= 0 ? '#ef4444' : '#f59e0b' ?>"><?= (int) $r['stock_qty'] ?></span></td><td><?= (int) $r['low_stock_alert'] ?></td><td><b><?= (int) $r['reorder'] ?></b></td><td class="no-print"><a class="btn btn-outline btn-sm" href="inventory.php">Restock</a></td></tr>
<?php endforeach; if (!$low): ?><tr><td colspan="6" class="muted center" style="padding:26px">Everything is above its alert level ✅</td></tr><?php endif; ?></tbody></table></div></div>

<?php elseif ($tab === 'similar'): ?>
<p class="muted" style="margin-bottom:12px">Dishes in the same cuisine whose names are almost the same (≥82% alike, ignoring brackets). Real duplicates can be removed in Settings → Data health; this list also catches spelling variants.</p>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dish A</th><th>Dish B</th><th>Cuisine</th><th>Alike</th></tr></thead><tbody>
<?php foreach ($pairs as [$a, $b, $pct]): ?><tr><td><a href="edit-item.php?id=<?= $a['id'] ?>"><b><?= e($a['name']) ?></b></a><div class="sub">₹<?= (int) $a['price'] ?></div></td><td><a href="edit-item.php?id=<?= $b['id'] ?>"><b><?= e($b['name']) ?></b></a><div class="sub">₹<?= (int) $b['price'] ?></div></td><td><?= e($a['cat']) ?></td><td><span class="st-badge" style="--c:#f59e0b"><?= $pct ?>%</span></td></tr>
<?php endforeach; if (!$pairs): ?><tr><td colspan="4" class="muted center" style="padding:26px">No look-alike dishes found ✅</td></tr><?php endif; ?></tbody></table></div></div>

<?php else: ?>
<div class="card glass panel" style="max-width:640px"><h3>💾 Database backup</h3>
<?php if (admin_can('settings')): ?><p class="muted">Downloads every table (menu, orders, customers, settings, staff accounts) as one .sql file you can restore in phpMyAdmin → Import. Keep it private — it contains customer data and password hashes.</p>
<a class="btn btn-primary" href="?tab=backup&download=1&t=<?= e($tok) ?>">Download backup (.sql)</a>
<?php else: ?><p class="muted">Only the owner can download backups.</p><?php endif; ?></div>
<?php endif; ?>
<?php admin_footer($tab === 'allergens' ? '<script>
document.querySelectorAll("tr[data-id]").forEach(tr => {
  tr.addEventListener("change", async e => {
    const none = tr.querySelector(".al-none");
    if (e.target === none && none.checked) tr.querySelectorAll(".al").forEach(c => c.checked = false);
    if (e.target.classList.contains("al") && e.target.checked) none.checked = false;
    const list = [...tr.querySelectorAll(".al:checked")].map(c => c.value);
    const d = await adminPost("api.php?a=set_allergens", {id: +tr.dataset.id, allergens: list, none: none.checked});
    tr.style.outline = d.ok ? "2px solid #22c55e" : "2px solid #ef4444"; setTimeout(() => tr.style.outline = "", 700);
  });
});
</script>' : ''); ?>
