<?php
require_once "../config/database.php";
header('Content-Type: application/json');

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: $_POST;

$identifier = trim($body['identifier'] ?? '');
$password = trim($body['password'] ?? '');

if ($identifier === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Email/mobile and password are required']);
    exit;
}

if ($lock = login_locked($pdo, $identifier)) { echo json_encode(['success' => false, 'message' => $lock]); exit; }
$identifier = norm_mobile($identifier) !== $identifier && valid_mobile(norm_mobile($identifier)) ? norm_mobile($identifier) : $identifier;
$stmt = $pdo->prepare("SELECT id, name, password FROM customers WHERE email = ? OR mobile = ? LIMIT 1");
$stmt->execute([$identifier, $identifier]);
$customer = $stmt->fetch();

if (!$customer || !password_verify($password, $customer['password'])) {
    login_failed($pdo, $identifier);
    echo json_encode(['success' => false, 'message' => 'Invalid email/mobile or password']);
    exit;
}

login_succeeded($pdo, $identifier, $customer);

echo json_encode(['success' => true, 'redirect' => '../customer/dashboard.php']);
