<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
require_once "../includes/_food_icons.php";

$categories = $pdo->query("
    SELECT c.id, c.name, c.icon,
           (SELECT COUNT(DISTINCT m.name) FROM menu_items m WHERE m.category_id = c.id AND m.stock_status = 'in_stock') AS item_count
    FROM categories c
    WHERE c.status = 'active'
    ORDER BY c.sort_order, c.name
")->fetchAll();

// sub-menu: sections (Starters, Soups, Main Course...) per category, with dish counts
$subs = [];
try {
    $subStmt = $pdo->query("
        SELECT category_id, subcategory, COUNT(DISTINCT name) AS n FROM menu_items
        WHERE stock_status = 'in_stock' AND subcategory IS NOT NULL AND subcategory != ''
        GROUP BY category_id, subcategory ORDER BY subcategory
    ");
    foreach ($subStmt->fetchAll() as $r) { $subs[$r['category_id']][] = $r; }
} catch (PDOException $e) {
    // 'subcategory' column missing -> full_setup.sql not run yet; page still loads without sub-menus
}

try { $comboCount = (int) $pdo->query("SELECT COUNT(DISTINCT name) FROM combos WHERE status = 1")->fetchColumn(); }
catch (PDOException $e) { $comboCount = 0; }

$pageTitle = "Categories";
$basePath = "..";
$activePage = "categories";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">
    <div class="section-title" style="margin-top:0;">All Categories <span class="tag"><?= count($categories) ?> cuisines</span></div>
    <?php if (empty($subs)): ?>
    <div class="card" style="border-color:var(--error);margin-bottom:18px;">
        <strong>⚠️ Menu data not installed.</strong> Run the installer once:
        <a href="../install.php" style="color:var(--purple-3);text-decoration:underline;">open install.php</a>, click <em>Install now</em>, then reload this page.
    </div>
    <?php endif; ?>
    <p style="color:var(--text-dim);margin-bottom:18px;">Tap a category to see all its dishes, or jump straight to a section.</p>

    <div class="grid grid-3 cat-grid">
        <?php foreach ($categories as $cat): ?>
        <div class="card cat-block">
            <a href="menu.php?category_id=<?= $cat['id'] ?>" class="cat-main">
                <div class="icon"><?= food_icon(food_icon_key_for_category($cat['name']), 72) ?></div>
                <div>
                    <h3><?= htmlspecialchars($cat['name']) ?></h3>
                    <div class="count"><?= (int) $cat['item_count'] ?> dishes</div>
                </div>
            </a>
            <?php if (!empty($subs[$cat['id']])): ?>
            <div class="cat-subs">
                <?php foreach ($subs[$cat['id']] as $s): ?>
                <a class="sub-chip" href="menu.php?category_id=<?= $cat['id'] ?>&subcategory=<?= urlencode($s['subcategory']) ?>">
                    <?= htmlspecialchars($s['subcategory']) ?> <em><?= (int) $s['n'] ?></em>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

        <div class="card cat-block">
            <a href="offers.php#combos" class="cat-main">
                <div class="icon"><?= food_icon('combo', 72) ?></div>
                <div>
                    <h3>Combos</h3>
                    <div class="count"><?= $comboCount ?> combo deals</div>
                </div>
            </a>
            <div class="cat-subs"><a class="sub-chip" href="offers.php#combos">View all combos</a></div>
        </div>
    </div>
    <p style="margin-top:24px;"><a class="sub-chip" href="manage-images.php">📷 Upload dish / combo images</a></p>
</div>

<?php include "../includes/footer.php"; ?>
