<?php
/** api/order_status.php?code=SM... — live status for the tracking page (read-only, found by order code). */
require_once "../config/database.php";
header('Content-Type: application/json'); header('Cache-Control: no-store');
$st = $pdo->prepare("SELECT id, order_code, status, payment_status, payment_method, eta_minutes, total_amount, created_at, updated_at, table_no, order_type FROM orders WHERE order_code = ?");
$st->execute([trim($_GET['code'] ?? '')]);
$o = $st->fetch();
if (!$o) { http_response_code(404); echo json_encode(['success'=>false]); exit; }
$log = $pdo->prepare("SELECT status, note, created_at FROM order_status_log WHERE order_id = ? ORDER BY id");
$log->execute([$o['id']]);
$elapsed = max(0, (int) round((time() - strtotime($o['created_at'])) / 60));
echo json_encode([
    'success' => true,
    'status' => $o['status'], 'status_label' => status_label($o['status']),
    'payment_status' => $o['payment_status'], 'payment_method' => $o['payment_method'],
    'eta_minutes' => (int) $o['eta_minutes'], 'elapsed' => $elapsed,
    'remaining' => max(0, (int) $o['eta_minutes'] - $elapsed),
    'timeline' => $log->fetchAll(),
]);
