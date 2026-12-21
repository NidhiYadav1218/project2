<?php
/**
 * includes/_food_card.php
 * Expects $item (array with menu_items row, including category_name) and
 * optionally $favIds (array of favorited ids) in scope.
 */
require_once __DIR__ . '/_food_icons.php';
require_once __DIR__ . '/_dish_name.php';

$isFav = isset($favIds) && in_array($item['id'], $favIds);

$foodTypeBadges = [
    'veg'    => ['🟢', 'badge-veg'],
    'jain'   => ['🌿', 'badge-veg'],
    'vegan'  => ['🥦', 'badge-veg'],
    'nonveg' => ['🔴', 'badge-nonveg'],
];
[$foodIcon, $foodBadgeClass] = $foodTypeBadges[$item['food_type']] ?? ['🟢', 'badge-veg'];
$iconKey = food_icon_key_for_item($item['category_name'] ?? '', $item['subcategory'] ?? null);
$dn = split_dish_name($item['name'], $item['english_name'] ?? null, $item['native_name'] ?? null);
?>
<a href="item-details.php?id=<?= $item['id'] ?>" class="card food-card">
    <button class="fav-toggle <?= $isFav ? 'active' : '' ?>" data-id="<?= $item['id'] ?>">
        <?= $isFav ? '❤️' : '🤍' ?>
    </button>
    <div class="viewer-stage" data-item-id="<?= $item['id'] ?>" data-icon-key="<?= $iconKey ?>"></div>
    <div class="tags" style="position:absolute;top:14px;left:14px;">
    </div>
    <h3><?= htmlspecialchars($dn['english']) ?></h3>
    <p class="desc"><?= htmlspecialchars(mb_strimwidth($item['description'] ?? '', 0, 55, '...')) ?></p>
    <div class="tags">
        <span class="tag-pill"><?= ucfirst($item['food_type']) ?></span>
        <?php if (!empty($item['origin_region'])): ?><span class="tag-pill">📍 <?= htmlspecialchars($item['origin_region']) ?></span><?php endif; ?>
        <?php if (!empty($item['is_chef_recommend'])): ?><span class="tag-pill">👨‍🍳 Chef's Pick</span><?php endif; ?>
        <?php if (!empty($item['spice_level']) && $item['spice_level'] !== 'none'): ?><span class="tag-pill">🌶️ <?= ucfirst($item['spice_level']) ?></span><?php endif; ?>
    </div>
    <div class="food-meta">
        <span class="price">₹<?= number_format($item['price'], 0) ?></span>
        <span class="rating">🔥 <?= (int) $item['popularity'] ?></span>
    </div>
</a>
