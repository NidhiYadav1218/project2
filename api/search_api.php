<?php
require_once "../config/database.php";
header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');

if ($q === '') {
    echo json_encode(['success' => true, 'count' => 0, 'items' => []]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT m.id, m.name, m.english_name, m.native_name, m.origin_region, m.subcategory,
           m.description, m.price, m.image, m.food_type, m.spice_level,
           m.is_special, m.is_chef_recommend, m.popularity, c.name AS category_name
    FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE m.stock_status = 'in_stock' AND c.status = 'active'
      AND m.id = (SELECT MIN(d.id) FROM menu_items d WHERE d.category_id = m.category_id AND d.name = m.name)
      AND (m.name LIKE :q OR m.native_name LIKE :q OR m.description LIKE :q OR c.name LIKE :q OR m.origin_region LIKE :q)
    ORDER BY m.is_special DESC, m.popularity DESC
    LIMIT 40
");
$stmt->execute(['q' => "%$q%"]);
$items = $stmt->fetchAll();

echo json_encode(['success' => true, 'count' => count($items), 'items' => $items]);
