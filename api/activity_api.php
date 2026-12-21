<?php
/**
 * api/activity_api.php — the browser reports things that never reach the server by themselves
 * (add/remove from cart, menu filters, checkout click ...). Only whitelisted action codes are accepted.
 * Guests are logged too (shown as "Guest" in Admin -> Customer activity).
 */
require_once "../config/database.php";
header('Content-Type: application/json'); header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { echo json_encode(['success' => false]); exit; }
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($b['action'] ?? '');
if (!in_array($action, activity_client_actions(), true)) { echo json_encode(['success' => false, 'message' => 'Unknown action']); exit; }
if (!rate_allow($pdo, 'activity_api', 120, 300)) { echo json_encode(['success' => false, 'message' => 'Slow down']); exit; }
$detail = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($b['detail'] ?? '')))), 0, 200);
$ref = isset($b['ref']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $b['ref']) : null;
log_activity($pdo, $action, $detail, $ref ?: null);
echo json_encode(['success' => true]);
