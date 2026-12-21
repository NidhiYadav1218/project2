<?php
/** api/register_api.php — create a customer account (validated on the server; same rules as auth/register.php). */
require_once "../config/database.php";
header('Content-Type: application/json');
$body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
[$ok, $msg] = register_customer($pdo, is_array($body) ? $body : []);
echo json_encode(['success' => $ok, 'message' => $ok ? 'Account created successfully' : $msg]);
