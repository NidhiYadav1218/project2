<?php
/** api/account_api.php — my account tools (login required): export my data, change password, delete my account. */
require_once "../config/database.php";
if (empty($_SESSION['customer_id'])) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Please log in.', 'login' => true]); exit; }
$cid = (int) $_SESSION['customer_id'];
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $b['action'] ?? ($_GET['action'] ?? '');
function out(bool $ok, string $m, array $x = []) { header('Content-Type: application/json'); echo json_encode(['success' => $ok, 'message' => $m] + $x); exit; }

if ($action === 'export') {   // GET: downloads everything we hold about me as a JSON file
    $one = function (string $sql) use ($pdo, $cid) { $s = $pdo->prepare($sql); $s->execute([$cid]); return $s->fetchAll(); };
    $me = $one("SELECT id, name, email, mobile, username, loyalty_points, referral_code, created_at FROM customers WHERE id = ?");
    $data = ['exported_at' => date('c'), 'profile' => $me[0] ?? null,
        'orders' => $one("SELECT order_code, status, order_type, table_no, subtotal, discount_amount, tax_amount, tip_amount, total_amount, payment_method, payment_status, created_at FROM orders WHERE customer_id = ? ORDER BY id DESC"),
        'order_items' => $one("SELECT o.order_code, oi.item_name, oi.quantity, oi.price FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.customer_id = ?"),
        'reviews' => $one("SELECT menu_item_id, rating, comment, created_at FROM item_reviews WHERE customer_id = ?"),
        'favourites' => $one("SELECT menu_item_id FROM favorites WHERE customer_id = ?"),
        'reservations' => $one("SELECT res_date, res_time, party_size, status, note FROM reservations WHERE customer_id = ?")];
    log_activity($pdo, 'data_export', 'Downloaded own data');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="my-smartmenu-data-' . date('Ymd') . '.json"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); exit;
}
if ($action === 'change_password') {
    if (!rate_allow($pdo, 'chpw:' . $cid, 6, 900)) out(false, 'Too many tries. Please wait 15 minutes.');
    $cur = (string) ($b['current'] ?? ''); $new = (string) ($b['new'] ?? '');
    $h = $pdo->prepare("SELECT password FROM customers WHERE id = ?"); $h->execute([$cid]);
    if (!password_verify($cur, (string) $h->fetchColumn())) out(false, 'Your current password is not correct.');
    if ($m = password_problem($new)) out(false, $m);
    $pdo->prepare("UPDATE customers SET password = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $cid]);
    log_activity($pdo, 'password_change', 'Changed password');
    out(true, 'Password changed.');
}
if ($action === 'delete_account') {
    if (!rate_allow($pdo, 'delacct:' . $cid, 5, 900)) out(false, 'Too many tries. Please wait 15 minutes.');
    $h = $pdo->prepare("SELECT password FROM customers WHERE id = ?"); $h->execute([$cid]);
    if (!password_verify((string) ($b['password'] ?? ''), (string) $h->fetchColumn())) out(false, 'Password is not correct.');
    $open = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status NOT IN ('completed','cancelled')"); $open->execute([$cid]);
    if ($open->fetchColumn() > 0) out(false, 'You still have an active order. Please wait until it is completed.');
    log_activity($pdo, 'account_deleted', 'Deleted own account');
    delete_customer_account($pdo, $cid);
    session_destroy();
    out(true, 'Your account was deleted.');
}
out(false, 'Unknown action');
