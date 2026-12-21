<?php
require_once "../config/database.php";
header('Content-Type: application/json');

// Special mode: list distinct subcategories available for a category
// (used to build "Starters / Soups / Desserts..." filter chips dynamically)
if (!empty($_GET['list_subcategories']) && !empty($_GET['category_id'])) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT subcategory FROM menu_items
        WHERE category_id = ? AND subcategory IS NOT NULL AND subcategory != ''
        ORDER BY subcategory
    ");
    $stmt->execute([$_GET['category_id']]);
    echo json_encode(['success' => true, 'subcategories' => array_column($stmt->fetchAll(), 'subcategory')]);
    exit;
}

// show_soldout=1 lets the menu page list sold-out dishes (greyed, at the end) instead of silently hiding them
$where = [(($_GET['show_soldout'] ?? '') === '1' ? "1=1" : "m.stock_status = 'in_stock'"), "c.status = 'active'",
          // show every dish only once, even if the table holds extra copies
          "m.id = (SELECT MIN(d.id) FROM menu_items d WHERE d.category_id = m.category_id AND d.name = m.name)"];
$params = [];

if (!empty($_GET['category_id'])) {
    $where[] = "m.category_id = :category_id";
    $params['category_id'] = (int) $_GET['category_id'];
}
if (!empty($_GET['min_price'])) {
    $where[] = "m.price >= :min_price";
    $params['min_price'] = (float) $_GET['min_price'];
}
if (!empty($_GET['max_price'])) {
    $where[] = "m.price <= :max_price";
    $params['max_price'] = (float) $_GET['max_price'];
}
// food_type: veg | jain | vegan | nonveg
if (!empty($_GET['food_type'])) {
    $where[] = "m.food_type = :food_type";
    $params['food_type'] = $_GET['food_type'];
}
if (!empty($_GET['spicy']) && $_GET['spicy'] === '1') {
    $where[] = "m.spice_level != 'none'";
}
// spice: comma list of levels e.g. mild,medium
if (!empty($_GET['spice'])) {
    $lv = array_values(array_intersect(explode(',', (string) $_GET['spice']), ['none', 'mild', 'medium', 'hot']));
    if ($lv) { $where[] = "m.spice_level IN (" . implode(',', array_map(fn($x) => $pdo->quote($x), $lv)) . ")"; }
}
// no_allergen: comma list. Only dishes whose allergen info HAS been filled in and does not list the allergen are returned
// (untagged dishes are never claimed to be safe).
if (!empty($_GET['no_allergen'])) {
    $codes = array_values(array_intersect(explode(',', (string) $_GET['no_allergen']), ['dairy', 'gluten', 'nuts', 'egg', 'soy', 'seafood', 'sesame']));
    if ($codes) {
        $where[] = "m.allergens IS NOT NULL AND m.allergens <> ''";
        foreach ($codes as $cd) $where[] = "FIND_IN_SET(" . $pdo->quote($cd) . ", m.allergens) = 0";
    }
}
if (!empty($_GET['special']) && $_GET['special'] === '1') {
    $where[] = "m.is_special = 1";
}
if (!empty($_GET['chef_recommend']) && $_GET['chef_recommend'] === '1') {
    $where[] = "m.is_chef_recommend = 1";
}
// subcategory filter — e.g. "Starters", "Soups", "Desserts" within a cuisine
if (!empty($_GET['subcategory'])) {
    $where[] = "m.subcategory = :subcategory";
    $params['subcategory'] = $_GET['subcategory'];
}

$sql = "
    SELECT m.id, m.name, m.english_name, m.native_name, m.origin_region, m.subcategory,
           m.description, m.price, m.image, m.food_type, m.spice_level,
           m.is_special, m.is_chef_recommend, m.popularity, m.stock_status, m.prep_time, m.allergens,
           c.name AS category_name,
           (SELECT ROUND(AVG(r.rating), 1) FROM item_reviews r WHERE r.menu_item_id = m.id AND r.status = 'visible') AS rating_avg,
           (SELECT COUNT(*) FROM item_reviews r WHERE r.menu_item_id = m.id AND r.status = 'visible') AS rating_count,
           (SELECT x.image_path FROM menu_item_media x WHERE x.menu_item_id = m.id ORDER BY x.sort_order LIMIT 1) AS photo
    FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY (m.stock_status = 'in_stock') DESC, " . ([
        'price_asc'  => 'm.price ASC, m.popularity DESC',
        'price_desc' => 'm.price DESC, m.popularity DESC',
        'popular'    => 'm.popularity DESC',
        'rating'     => 'rating_avg IS NULL, rating_avg DESC, rating_count DESC, m.popularity DESC',
        'name'       => 'm.name ASC',
    ][$_GET['sort'] ?? ''] ?? 'm.is_special DESC, m.popularity DESC') . "
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
foreach ($items as &$__it) { $__it['rating_avg'] = $__it['rating_avg'] !== null ? (float) $__it['rating_avg'] : null; $__it['rating_count'] = (int) $__it['rating_count']; }
unset($__it);

echo json_encode(['success' => true, 'count' => count($items), 'items' => $items]);
