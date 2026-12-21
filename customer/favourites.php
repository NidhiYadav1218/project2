<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";
$customerId = (int) $_SESSION['customer_id'];
$st = $pdo->prepare("SELECT m.*, c.name AS category_name FROM favorites f JOIN menu_items m ON m.id = f.menu_item_id JOIN categories c ON c.id = m.category_id WHERE f.customer_id = ? ORDER BY f.created_at DESC");
$st->execute([$customerId]); $favorites = $st->fetchAll(); $favIds = array_column($favorites, 'id');
$pageTitle = "My Favourites"; $basePath = ".."; $activePage = "profile";
include "../includes/header.php"; include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">❤️ My Favourites <span class="tag"><?= count($favorites) ?> dish<?= count($favorites) === 1 ? '' : 'es' ?></span></div>
    <?php if ($favorites): ?>
    <div class="grid grid-3">
        <?php foreach ($favorites as $item): include "../includes/_food_card.php"; endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state glass"><div class="emoji">🤍</div><p>You haven't saved any dishes yet. Tap the heart on a dish to keep it here.</p><a class="btn btn-primary" href="menu.php">Browse the menu</a></div>
    <?php endif; ?>
</div>
<?php include "../includes/footer.php"; ?>
<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
