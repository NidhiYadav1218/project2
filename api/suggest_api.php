<?php
/** api/suggest_api.php?ids=1,2,3&last=2&limit=3 — dishes that go well with what is in the cart (any dish, no login needed) */
require_once "../config/database.php";
header('Content-Type: application/json'); header('Cache-Control: no-store');
require_once "../includes/suggest.php";
$ids = array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))));
$limit = max(1, min(6, (int) ($_GET['limit'] ?? 3)));
echo json_encode(['success' => true, 'items' => suggest_for($pdo, array_slice($ids, 0, 20), $limit, (int) ($_GET['last'] ?? 0))]);
