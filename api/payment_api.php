<?php
/**
 * api/payment_api.php — customer side of payments.
 *  set_method : remember which method the customer picked (upi | card | cash)
 *  submit_ref : paid by UPI, sends the UTR -> order becomes "verifying" until staff confirm it
 *  pay_card   : card form. Runs against the built-in TEST gateway (demo mode). The card number and CVV are never stored (only last 4 digits + brand).
 *  pay_cash   : "I will pay at the counter" (order stays unpaid until staff take the money)
 *  demo_pay   : demo mode only — pretends the UPI bank confirmed instantly
 * Every step is written to the order timeline and to the customer activity log.
 */
require_once "../config/database.php";
header('Content-Type: application/json'); header('Cache-Control: no-store');
$b = json_decode(file_get_contents('php://input'), true) ?: [];
function out(bool $ok, string $m, array $x = []) { echo json_encode(['success'=>$ok,'message'=>$m] + $x); exit; }

if (!rate_allow($pdo, 'payment_api', 80, 600)) out(false, 'Too many tries from this device. Please wait a few minutes.');
$st = $pdo->prepare("SELECT * FROM orders WHERE order_code = ?");
$st->execute([trim($b['code'] ?? '')]);
$o = $st->fetch();
if (!$o) out(false, 'Order not found');
if ($o['status'] === 'cancelled') out(false, 'This order was cancelled');
if ($o['payment_status'] === 'paid') out(true, 'Already paid', ['payment_status'=>'paid']);
if ($o['payment_status'] === 'refunded') out(false, 'This payment was refunded');
$hasPay = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ?"); $hasPay->execute([$o['id']]);
if (!$hasPay->fetchColumn()) $pdo->prepare("INSERT INTO payments (order_id, method, amount, status) VALUES (?,?,?, 'pending')")->execute([$o['id'], $o['payment_method'], $o['total_amount']]);

$action = $b['action'] ?? '';
$mine = order_is_mine($o);
$demo = setting($pdo, 'demo_mode', '0') === '1';
$code = $o['order_code'];

if ($action === 'set_method') {
    $m = in_array($b['method'] ?? '', ['upi','card','cash'], true) ? $b['method'] : 'upi';
    $pdo->prepare("UPDATE orders SET payment_method=? WHERE id=? AND payment_status IN ('unpaid','failed')")->execute([$m, $o['id']]);
    $pdo->prepare("UPDATE payments SET method=? WHERE order_id=? AND status IN ('pending','failed')")->execute([$m, $o['id']]);
    log_activity($pdo, 'payment_method', 'Chose ' . method_label($m) . ' to pay', $code, (int) $o['customer_id'] ?: null);
    out(true, 'Method saved');
}

if ($action === 'submit_ref') {
    $ref = strtoupper(trim((string) ($b['txn_ref'] ?? '')));
    if (!preg_match('/^[A-Z0-9]{10,30}$/', $ref)) out(false, 'Enter the 10–30 character UPI transaction ID (UTR) from your payment app.');
    $dup = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE txn_ref = ? AND order_id <> ?"); $dup->execute([$ref, $o['id']]);
    if ($dup->fetchColumn()) out(false, 'This transaction ID was already used for another order.');
    $pdo->prepare("UPDATE payments SET method='upi', status='verifying', txn_ref=?, failure_reason=NULL, updated_at=NOW() WHERE order_id=?")->execute([$ref, $o['id']]);
    $pdo->prepare("UPDATE orders SET payment_method='upi', payment_status='verifying', updated_at=NOW() WHERE id=?")->execute([$o['id']]);
    $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?, ?, 'UPI payment submitted for verification', 'customer')")->execute([$o['id'], $o['status']]);
    log_activity($pdo, 'payment_submitted', 'Sent UPI reference ' . substr($ref, 0, 4) . '…' . substr($ref, -3) . ' for ₹' . number_format((float) $o['total_amount'], 2), $code, (int) $o['customer_id'] ?: null);
    out(true, 'Thanks! We are verifying your payment.', ['payment_status'=>'verifying']);
}

if ($action === 'pay_cash') {
    $pdo->prepare("UPDATE orders SET payment_method='cash', payment_status='unpaid', updated_at=NOW() WHERE id=?")->execute([$o['id']]);
    $pdo->prepare("UPDATE payments SET method='cash', status='pending', failure_reason=NULL, updated_at=NOW() WHERE order_id=?")->execute([$o['id']]);
    $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?, ?, 'Customer will pay at the counter', 'customer')")->execute([$o['id'], $o['status']]);
    log_activity($pdo, 'payment_cash', 'Will pay ₹' . number_format((float) $o['total_amount'], 2) . ' at the counter', $code, (int) $o['customer_id'] ?: null);
    out(true, 'Okay! Please pay at the counter.', ['payment_status'=>'unpaid']);
}

if ($action === 'pay_card') {
    if (!$demo) out(false, 'Online card payment is not switched on. Please use UPI or pay at the counter.');
    if (!$mine) out(false, 'Please use the device you ordered from (or log in to the same account).');
    if (!rate_allow($pdo, 'card:' . $code, 8, 900)) out(false, 'Too many card attempts. Please wait 15 minutes or pay another way.');
    $num = preg_replace('/\D/', '', (string) ($b['number'] ?? ''));
    $name = trim((string) ($b['name'] ?? '')); $exp = trim((string) ($b['expiry'] ?? '')); $cvv = preg_replace('/\D/', '', (string) ($b['cvv'] ?? ''));
    if (!luhn_ok($num) || strlen($num) > 19) out(false, 'That card number is not valid. Please check it.');
    if (!valid_name($name)) out(false, 'Enter the name written on the card.');
    if (!preg_match('/^(0[1-9]|1[0-2])\s*\/\s*(\d{2})$/', $exp, $mm)) out(false, 'Enter the expiry as MM/YY.');
    $expTs = strtotime('last day of ' . (2000 + (int) $mm[2]) . '-' . $mm[1] . '-01 23:59:59');
    if ($expTs < time()) out(false, 'This card has expired.');
    if (!preg_match('/^\d{3,4}$/', $cvv)) out(false, 'Enter the 3 or 4 digit CVV.');
    $card = ['last4' => substr($num, -4), 'brand' => card_brand($num)];
    // TEST gateway: 4000 0000 0000 0002 = declined, ...9995 = no balance, ...0069 = expired, anything else valid = success
    $fail = ['4000000000000002' => 'Card declined by the bank', '4000000000009995' => 'Not enough balance on the card', '4000000000000069' => 'The bank says this card has expired'][$num] ?? null;
    if ($fail) { payment_mark_failed($pdo, $o, $fail, 'system', 'card', $card); out(false, $fail . '. You can try another card or another method.', ['payment_status'=>'failed']); }
    $ref = 'CARD' . strtoupper(bin2hex(random_bytes(5)));
    payment_mark_paid($pdo, $o, 'card', $ref, 'customer', $card['brand'] . ' ending ' . $card['last4'], $card);
    out(true, 'Payment successful', ['payment_status'=>'paid', 'ref'=>$ref]);
}

if ($action === 'demo_pay') {
    if (!$demo) out(false, 'Demo payments are switched off.');
    if (!$mine) out(false, 'Please use the device you ordered from, or ask the staff to take your payment.');
    payment_mark_paid($pdo, $o, 'upi', 'DEMO' . strtoupper(bin2hex(random_bytes(4))), 'system', 'demo');
    out(true, 'Payment successful', ['payment_status'=>'paid']);
}
out(false, 'Unknown action');
