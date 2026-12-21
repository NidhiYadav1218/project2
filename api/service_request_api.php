<?php
/** api/service_request_api.php — diner at a table asks for the waiter / bill / water / cleaning. Table comes from the QR session. */
require_once "../config/database.php";
header('Content-Type: application/json');
function out(bool $ok, string $m, array $x = []) { echo json_encode(['success' => $ok, 'message' => $m] + $x); exit; }
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$table = (int) ($_SESSION['table_no'] ?? 0);
if (!$table) out(false, 'Scan the QR code on your table first so we know where to come.');
$type = in_array($b['type'] ?? '', ['waiter', 'bill', 'water', 'cleaning', 'other'], true) ? $b['type'] : 'waiter';
$note = mb_substr(trim(strip_tags((string) ($b['note'] ?? ''))), 0, 100);
if (!rate_allow($pdo, 'service_req', 40, 600)) out(false, 'Too many requests. Please wave to the staff.');
$ex = $pdo->prepare("SELECT id FROM service_requests WHERE table_no = ? AND type = ? AND status = 'open' LIMIT 1"); $ex->execute([$table, $type]);
if ($ex->fetchColumn()) out(true, 'Already on its way — the staff has your request.');
$pdo->prepare("INSERT INTO service_requests (table_no, customer_id, type, note) VALUES (?,?,?,?)")->execute([$table, $_SESSION['customer_id'] ?? null, $type, $note ?: null]);
$labels = ['waiter' => 'A waiter is coming to your table', 'bill' => 'We will bring your bill shortly', 'water' => 'Water is on its way', 'cleaning' => 'Someone will clean your table', 'other' => 'Request sent'];
log_activity($pdo, 'service_request', 'Table ' . $table . ' asked for: ' . $type);
out(true, $labels[$type]);
