<?php
require_once "../config/database.php";
header('Content-Type: application/json');

$offers = $pdo->query("
    SELECT id, title, description, discount_percent, offer_type, coupon_code, valid_from, valid_to
    FROM offers
    WHERE status = 1
    ORDER BY offer_type
")->fetchAll();

$combos = $pdo->query("
    SELECT id, name, description, price
    FROM combos c
    WHERE c.status = 1 AND c.id = (SELECT MIN(x.id) FROM combos x WHERE x.name = c.name)
")->fetchAll();

echo json_encode(['success' => true, 'offers' => $offers, 'combos' => $combos]);
