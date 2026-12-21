<?php
/**
 * api/order_api.php — checkout info, coupon check, place order, customer cancel, reorder (login required).
 * Prices, stock, tax, tip, points and totals are ALWAYS recalculated here from the database;
 * the browser only sends ids, quantities and the choices the customer made.
 */
require_once "../config/database.php";
header('Content-Type: application/json');

if (empty($_SESSION['customer_id'])) { echo json_encode(['success'=>false,'message'=>'Please log in first','login'=>true]); exit; }
$customerId = (int) $_SESSION['customer_id'];
$body = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $body['action'] ?? '';

function find_coupon(PDO $pdo, string $code) {
    $st = $pdo->prepare("SELECT * FROM offers WHERE status = 1 AND coupon_code = ?
                         AND (valid_from IS NULL OR valid_from <= CURDATE())
                         AND (valid_to IS NULL OR valid_to >= CURDATE()) LIMIT 1");
    $st->execute([strtoupper(trim($code))]);
    return $st->fetch();
}
function fail(string $m) { echo json_encode(['success'=>false,'message'=>$m]); exit; }
function tip_options(PDO $pdo): array {
    $o = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) setting($pdo, 'tip_options', '0,5,10'))), fn($v) => $v >= 0 && $v <= 30)));
    return $o ?: [0];
}
function my_points(PDO $pdo, int $cid): int { $s = $pdo->prepare("SELECT loyalty_points FROM customers WHERE id = ?"); $s->execute([$cid]); return (int) $s->fetchColumn(); }

if ($action === 'apply_coupon') {
    if (!rate_allow($pdo, 'coupon', 60, 600)) fail('Too many coupon tries. Please wait a few minutes.');
    $o = find_coupon($pdo, $body['code'] ?? '');
    if (!$o) fail('Invalid or expired coupon');
    log_activity($pdo, 'coupon_applied', 'Applied coupon ' . $o['coupon_code'] . ' (' . (float) $o['discount_percent'] . '% off)');
    echo json_encode(['success'=>true,'percent'=>(float)$o['discount_percent'],'title'=>$o['title']]); exit;
}

/* what the checkout screen needs: points balance, how much they are worth, tip choices */
if ($action === 'checkout_info') {
    $pts = my_points($pdo, $customerId);
    echo json_encode(['success'=>true,'points'=>$pts,'point_value'=>points_value($pdo),'max_percent'=>(int) setting($pdo,'max_redeem_percent',20),
                      'tip_options'=>tip_options($pdo),'tax_percent'=>(float) setting($pdo,'tax_percent',5),'service_percent'=>(float) setting($pdo,'service_charge_percent',0)]);
    exit;
}

/* estimated waiting time for what is in the cart */
if ($action === 'estimate') {
    $ids = []; $n = 0;
    foreach (array_slice((array) ($body['items'] ?? []), 0, 40) as $it) { $n += max(1, min(20, (int) ($it['qty'] ?? 1))); if (($it['type'] ?? '') !== 'combo') $ids[] = (int) ($it['id'] ?? 0); }
    echo json_encode(['success'=>true,'eta'=>order_eta($pdo, $ids, $n)]); exit;
}

/* customer cancels their OWN order: only while it is still 'placed', unpaid, and inside the cancel window */
if ($action === 'cancel_order') {
    $st = $pdo->prepare("SELECT id, status, payment_status, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM orders WHERE order_code = ? AND customer_id = ?");
    $st->execute([(string) ($body['code'] ?? ''), $customerId]); $o = $st->fetch();
    if (!$o) fail('Order not found');
    $win = max(0, (int) setting($pdo, 'cancel_window_min', 2)) * 60;
    if ($o['status'] !== 'placed') fail('The kitchen has already started this order, so it cannot be cancelled online. Please ask the staff.');
    if ($o['payment_status'] !== 'unpaid') fail('This order already has a payment. Please ask the staff for help.');
    if ((int) $o['age'] > $win) fail('The ' . ($win / 60) . '-minute cancel window is over. Please ask the staff.');
    $reason = mb_substr(trim(strip_tags((string) ($body['reason'] ?? 'Changed my mind'))), 0, 120);
    $pdo->prepare("UPDATE orders SET cancel_reason = ?, cancelled_by = 'customer' WHERE id = ?")->execute([$reason, $o['id']]);
    order_set_status($pdo, (int) $o['id'], 'cancelled', 'customer', $reason);
    log_activity($pdo, 'order_cancelled', 'Cancelled own order: ' . $reason, (string) ($body['code'] ?? ''));
    echo json_encode(['success'=>true,'message'=>'Your order was cancelled.']); exit;
}

/* "Order again": return the lines of one of MY past orders, with today's prices; unavailable dishes are listed separately */
if ($action === 'reorder') {
    $st = $pdo->prepare("SELECT id FROM orders WHERE order_code = ? AND customer_id = ?"); $st->execute([(string) ($body['code'] ?? ''), $customerId]);
    $oid = $st->fetchColumn(); if (!$oid) fail('Order not found');
    $rows = $pdo->prepare("SELECT oi.menu_item_id, oi.combo_id, oi.item_name, oi.quantity FROM order_items oi WHERE oi.order_id = ?"); $rows->execute([$oid]);
    $ok = []; $skipped = [];
    $gi = $pdo->prepare("SELECT id, name, price, stock_status FROM menu_items WHERE id = ?");
    $gc = $pdo->prepare("SELECT id, name, price FROM combos WHERE id = ? AND status = 1");
    foreach ($rows->fetchAll() as $r) {
        if ($r['menu_item_id']) { $gi->execute([$r['menu_item_id']]); $x = $gi->fetch(); if ($x && $x['stock_status'] === 'in_stock') $ok[] = ['type'=>'item','id'=>(int) $x['id'],'name'=>$x['name'],'price'=>(float) $x['price'],'qty'=>(int) $r['quantity']]; else $skipped[] = $r['item_name']; }
        elseif ($r['combo_id']) { $gc->execute([$r['combo_id']]); $x = $gc->fetch(); if ($x) $ok[] = ['type'=>'combo','id'=>(int) $x['id'],'name'=>$x['name'],'price'=>(float) $x['price'],'qty'=>(int) $r['quantity']]; else $skipped[] = $r['item_name']; }
        else $skipped[] = $r['item_name'];
    }
    log_activity($pdo, 'reorder', 'Ordered again from ' . (string) ($body['code'] ?? '') . ' (' . count($ok) . ' dish(es))', (string) ($body['code'] ?? ''));
    echo json_encode(['success'=>true,'items'=>$ok,'skipped'=>$skipped]); exit;
}

if ($action !== 'place_order') fail('Unknown action');

if (setting($pdo, 'maintenance_mode', '0') === '1') fail('We are updating the system. Please try again in a few minutes.');
if (setting($pdo, 'accepting_orders', '1') !== '1') fail('The restaurant is not accepting new orders right now. Please try again later.');
if (!rate_allow($pdo, 'place_order', 60, 600)) fail('Too many orders from this device in a short time. Please wait a few minutes.');

/* ---- 1. read cart lines from the database (never trust browser prices) ---- */
$lines = []; $subtotal = 0; $need = [];   // $need[menu_item_id] = total qty required (for stock)
$getItem  = $pdo->prepare("SELECT id, name, price, stock_qty, stock_status FROM menu_items WHERE id = ?");
$getCombo = $pdo->prepare("SELECT id, name, price FROM combos WHERE id = ? AND status = 1");
$getComboItems = $pdo->prepare("SELECT menu_item_id, quantity FROM combo_items WHERE combo_id = ?");
foreach (array_slice((array) ($body['items'] ?? []), 0, 40) as $it) {
    $qty = max(1, min(20, (int) ($it['qty'] ?? 1)));
    $isCombo = ($it['type'] ?? '') === 'combo';
    $stmt = $isCombo ? $getCombo : $getItem;
    $stmt->execute([(int) ($it['id'] ?? 0)]);
    $row = $stmt->fetch();
    if (!$row) continue;
    if (!$isCombo && $row['stock_status'] !== 'in_stock') fail($row['name'] . ' is sold out. Please remove it from your cart.');
    $extra = $isCombo ? 0 : addon_extra_from_note((string) ($it['note'] ?? ''));   // add-on prices come from the server catalog, never from the browser
    $price = (float) $row['price'] + $extra;
    $name  = $row['name'] . (!empty($it['note']) ? ' (' . mb_substr(strip_tags($it['note']), 0, 60) . ')' : '');
    $lines[] = ['menu_item_id'=>$isCombo ? null : (int) $row['id'], 'combo_id'=>$isCombo ? (int) $row['id'] : null, 'name'=>$name, 'qty'=>$qty, 'price'=>$price];
    $subtotal += $price * $qty;
    if ($isCombo) { $getComboItems->execute([$row['id']]); foreach ($getComboItems->fetchAll() as $ci) $need[(int) $ci['menu_item_id']] = ($need[(int) $ci['menu_item_id']] ?? 0) + $qty * (int) $ci['quantity']; }
    else $need[(int) $row['id']] = ($need[(int) $row['id']] ?? 0) + $qty;
}
if (!$lines) fail('Your cart is empty or items are unavailable');

/* ---- 2. order type, table, payment method ---- */
$orderType = ($body['order_type'] ?? 'dine_in') === 'takeaway' ? 'takeaway' : 'dine_in';
$tableNo = null;
if ($orderType === 'dine_in') {
    $want = (int) ($body['table_no'] ?? 0) ?: (int) ($_SESSION['table_no'] ?? 0);
    $chk = $pdo->prepare("SELECT table_no FROM restaurant_tables WHERE table_no = ?"); $chk->execute([$want]);
    $tableNo = $chk->fetchColumn() ?: null;
    if (!$tableNo) fail('Please choose your table number (or scan the QR on your table).');
    // one group per table: take / keep the table, or refuse if another guest already sits there
    $claim = table_claim($pdo, (int) $tableNo, preg_replace('/\D/', '', (string) ($body['table_pin'] ?? '')));
    if (!$claim['ok']) fail($claim['msg']);
    $_SESSION['table_no'] = (int) $tableNo;
}
$method = in_array($body['payment_method'] ?? '', ['upi','cash','card'], true) ? $body['payment_method'] : 'upi';
$note = mb_substr(trim(strip_tags((string) ($body['note'] ?? ''))), 0, 250);

/* ---- 3. totals: coupon -> loyalty points -> tax/service -> tip ---- */
$discount = 0; $couponCode = null;
if (!empty($body['coupon']) && ($o = find_coupon($pdo, $body['coupon']))) {
    $discount = round($subtotal * ((float) $o['discount_percent']) / 100, 2); $couponCode = $o['coupon_code'];
}
$pv = points_value($pdo); $pointsUsed = 0; $pointsDiscount = 0.0;
$wantPts = max(0, (int) ($body['use_points'] ?? 0));
if ($wantPts > 0 && $pv > 0) {
    $room = max(0, $subtotal - $discount) * ((int) setting($pdo, 'max_redeem_percent', 20)) / 100;   // never more than X% of the bill
    $pointsUsed = min($wantPts, my_points($pdo, $customerId), (int) floor($room / $pv));
    $pointsDiscount = round($pointsUsed * $pv, 2);
}
$taxable = max(0, $subtotal - $discount - $pointsDiscount);
$tax = round($taxable * (float) setting($pdo, 'tax_percent', 5) / 100, 2);
$service = round($taxable * (float) setting($pdo, 'service_charge_percent', 0) / 100, 2);
$tipPct = (int) ($body['tip_percent'] ?? 0); if (!in_array($tipPct, tip_options($pdo), true)) $tipPct = 0;
$tip = round($subtotal * $tipPct / 100, 2);
$total = round($taxable + $tax + $service + $tip, 2);
$code = 'SM' . date('ymd') . strtoupper(bin2hex(random_bytes(4)));
$eta = order_eta($pdo, array_keys($need), array_sum(array_column($lines, 'qty')));

/* ---- 4. save everything in ONE transaction (order, items, payment, stock, log) ---- */
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare("SELECT name, stock_qty FROM menu_items WHERE id = ? FOR UPDATE");
    foreach ($need as $mid => $q) {
        $lock->execute([$mid]); $r = $lock->fetch();
        if ($r && (int) $r['stock_qty'] < $q) { $pdo->rollBack(); fail('Only ' . max(0, (int) $r['stock_qty']) . ' left of ' . $r['name'] . '. Please reduce the quantity.'); }
    }
    if ($pointsUsed > 0) {   // take the points inside the same transaction; the WHERE stops a double-spend
        $sp = $pdo->prepare("UPDATE customers SET loyalty_points = loyalty_points - ? WHERE id = ? AND loyalty_points >= ?");
        $sp->execute([$pointsUsed, $customerId, $pointsUsed]);
        if ($sp->rowCount() !== 1) { $pdo->rollBack(); fail('Not enough loyalty points.'); }
    }
    $pdo->prepare("INSERT INTO orders (customer_id, order_code, total_amount, status, table_no, order_type, subtotal, discount_amount, tax_amount, service_charge, coupon_code, customer_note, payment_method, payment_status, eta_minutes, tip_amount, points_used, points_discount)
                   VALUES (?,?,?, 'placed', ?,?,?,?,?,?,?,?,?, 'unpaid', ?,?,?,?)")
        ->execute([$customerId, $code, $total, $tableNo, $orderType, $subtotal, $discount, $tax, $service, $couponCode, $note ?: null, $method, $eta, $tip, $pointsUsed, $pointsDiscount]);
    $orderId = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, combo_id, item_name, quantity, price) VALUES (?,?,?,?,?,?)");
    foreach ($lines as $l) $ins->execute([$orderId, $l['menu_item_id'], $l['combo_id'], $l['name'], $l['qty'], $l['price']]);
    // NOTE: MySQL/MariaDB evaluate SET assignments left to right, so the status test must come BEFORE stock_qty is reduced.
    $dec = $pdo->prepare("UPDATE menu_items SET stock_status = IF(stock_qty - ? <= 0, 'out_of_stock', stock_status), stock_qty = stock_qty - ?, popularity = popularity + ? WHERE id = ?");
    foreach ($need as $mid => $q) $dec->execute([$q, $q, $q, $mid]);
    $pdo->prepare("INSERT INTO payments (order_id, method, amount, status) VALUES (?,?,?, 'pending')")->execute([$orderId, $method, $total]);
    $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?, 'placed', ?, 'customer')")->execute([$orderId, $orderType === 'dine_in' ? "Table $tableNo" : 'Takeaway']);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('order_api: ' . $e->getMessage());
    fail('Sorry, we could not place your order. Please try again.');
}
$_SESSION['my_orders'][$code] = time();   // this browser owns the order (used by demo payment)
log_activity($pdo, 'order_placed', 'Placed order of ₹' . number_format($total, 2) . ' · ' . array_sum(array_column($lines, 'qty')) . ' item(s) · ' . ($orderType === 'dine_in' ? 'Table ' . $tableNo : 'Takeaway') . ($couponCode ? ' · coupon ' . $couponCode : ''), $code);
$points = (int) floor($total / 10);       // earned when the order is COMPLETED, so cancelled orders cannot farm points
echo json_encode(['success'=>true,'order_code'=>$code,'total'=>$total,'subtotal'=>$subtotal,'discount'=>$discount,'points_discount'=>$pointsDiscount,'points_used'=>$pointsUsed,'tip'=>$tip,'tax'=>$tax,'service'=>$service,'points'=>$points,'method'=>$method,'table_no'=>$tableNo]);
