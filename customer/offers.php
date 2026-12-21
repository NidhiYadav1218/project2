<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";

$offers = $pdo->query("SELECT * FROM offers WHERE status = 1 ORDER BY offer_type")->fetchAll();

// icon_key column and combo_items table are added by migration.sql —
// degrade gracefully if that hasn't been run yet.
try {
    $combos = $pdo->query("SELECT * FROM combos c WHERE c.status = 1 AND c.id = (SELECT MIN(x.id) FROM combos x WHERE x.name = c.name)")->fetchAll();
} catch (PDOException $e) {
    $combos = [];
}

$comboItemsByCombo = [];
if ($combos) {
    try {
        $stmt = $pdo->query("
            SELECT ci.combo_id, m.name, ci.quantity
            FROM combo_items ci
            JOIN menu_items m ON m.id = ci.menu_item_id
        ");
        foreach ($stmt->fetchAll() as $row) {
            $comboItemsByCombo[$row['combo_id']][] = $row['quantity'] > 1
                ? "{$row['quantity']}× {$row['name']}"
                : $row['name'];
        }
    } catch (PDOException $e) {
        // combo_items table not created yet — combos still display, just without composition
    }
}

$typeLabels = [
    'today' => "Today's Offer",
    'happy_hour' => 'Happy Hour',
    'weekend' => 'Weekend Offer',
    'festival' => 'Festival Offer',
];

$pageTitle = "Offers";
$basePath = "..";
$activePage = "offers";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Active Offers <span class="tag">Save More</span></div>

    <?php if ($offers): ?>
    <div class="grid grid-3">
        <?php foreach ($offers as $o): ?>
        <div class="offer-card">
            <div class="pct"><?= $o['discount_percent'] ?>% OFF</div>
            <h3><?= htmlspecialchars($typeLabels[$o['offer_type']] ?? $o['title']) ?></h3>
            <p><?= htmlspecialchars($o['description']) ?></p>
            <?php if ($o['coupon_code']): ?><span class="coupon-code"><?= htmlspecialchars($o['coupon_code']) ?></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="empty-state"><div class="emoji">🎁</div><p>No active offers right now. Check back soon!</p></div>
    <?php endif; ?>

    <div class="section-title" id="combos">Combo Deals <span class="tag">Best Value</span></div>
    <?php if ($combos): ?>
    <div class="grid grid-3">
        <?php foreach ($combos as $c): ?>
        <div class="card">
            <div class="viewer-stage viewer-sm combo-viewer" data-combo-id="<?= $c['id'] ?>" data-icon-key="<?= htmlspecialchars($c['icon_key'] ?? 'combo') ?>"></div>
            <h3 style="margin-top:12px;"><?= htmlspecialchars($c['name']) ?></h3>
            <p class="desc"><?= htmlspecialchars($c['description']) ?></p>
            <?php if (!empty($comboItemsByCombo[$c['id']])): ?>
            <p style="font-size:0.78rem;color:var(--text-dim);margin-bottom:8px;">
                <strong style="color:var(--text-main);">Includes:</strong> <?= htmlspecialchars(implode(', ', $comboItemsByCombo[$c['id']])) ?>
            </p>
            <?php endif; ?>
            <div class="food-meta">
                <span class="price">₹<?= number_format($c['price'], 0) ?></span>
                <button class="btn btn-primary btn-sm" onclick='Cart.add({type:"combo",id:<?= (int) $c["id"] ?>,name:<?= json_encode($c["name"], JSON_HEX_APOS) ?>,price:<?= (float) $c["price"] ?>,qty:1})'>Add to Cart</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="empty-state"><div class="emoji">🍱</div><p>No combo deals available right now.</p></div>
    <?php endif; ?>
</div>

<?php include "../includes/footer.php"; ?>

<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
<script>
document.querySelectorAll('.combo-viewer').forEach(async (stage) => {
    const comboId = stage.dataset.comboId;
    const iconKey = stage.dataset.iconKey;
    let images = [];
    try {
        const res = await fetch('../api/media_api.php?type=combo&id=' + comboId);
        const data = await res.json();
        images = data.images || [];
    } catch (e) { /* fall back silently */ }
    initProductViewer(stage, { images, iconKey, size: 120 });
});
</script>
