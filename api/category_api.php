<?php
require_once "../config/database.php";
header('Content-Type: application/json');

$stmt = $pdo->query("
    SELECT c.id, c.name, c.icon,
           (SELECT COUNT(DISTINCT m.name) FROM menu_items m WHERE m.category_id = c.id AND m.stock_status = 'in_stock') AS item_count
    FROM categories c
    WHERE c.status = 'active'
    ORDER BY c.sort_order, c.name
");
$categories = $stmt->fetchAll();

echo json_encode(['success' => true, 'categories' => $categories]);
