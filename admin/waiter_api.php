<?php
/**
 * admin/waiter_api.php — everything a waiter does, in one small JSON API.
 *  GET  ?a=state                 live data for the waiter desk
 *  POST ?a=confirm|serve|complete   order id
 *  POST ?a=collect               order id + method (cash|upi|card)  — takes the money at the table / counter
 *  POST ?a=request_done          service request id
 *  POST ?a=table_free|table_clean|table_open|table_seat   table_no   — floor control
 *  POST ?a=seat_reservation      reservation id — guests arrived for a booking
 * Every action is written to the Activity log with the waiter's name.
 */
require_once __DIR__ . '/_init.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
if (empty($_SESSION['admin_id'])) { http_response_code(401); echo json_encode(['ok' => false, 'msg' => 'Not logged in']); exit; }
function out(bool $ok, string $msg = '', array $x = []) { echo json_encode(['ok' => $ok, 'msg' => $msg] + $x); exit; }
if (!admin_can('waiter')) { http_response_code(403); out(false, 'Your role cannot use the waiter desk.'); }
$a = $_GET['a'] ?? ''; $in = json_decode(file_get_contents('php://input'), true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) { http_response_code(419); out(false, 'Session expired — refresh the page.'); }
$who = $_SESSION['admin_name'] ?? 'waiter'; $by = 'waiter:' . $who;
$order = function (int $id) use ($pdo) { $s = $pdo->prepare("SELECT * FROM orders WHERE id = ?"); $s->execute([$id]); return $s->fetch(); };

if ($a === 'state') {
    tbl_cleanup($pdo);
    $items = function (array $ids) use ($pdo) {
        if (!$ids) return []; $in = implode(',', array_map('intval', $ids)); $r = [];
        foreach ($pdo->query("SELECT order_id, quantity, item_name FROM order_items WHERE order_id IN ($in)")->fetchAll() as $x) $r[$x['order_id']][] = (int) $x['quantity'] . '× ' . preg_replace('/^.*\(([^()]+)\)\s*$/u', '$1', $x['item_name']);
        return $r;
    };
    $rows = $pdo->query("SELECT id, order_code, status, table_no, order_type, payment_status, payment_method, total_amount, customer_note, TIMESTAMPDIFF(MINUTE, updated_at, NOW()) AS waiting, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS age
                         FROM orders WHERE status IN ('placed','confirmed','preparing','ready','served') AND created_at > (NOW() - INTERVAL 1 DAY) ORDER BY created_at")->fetchAll();
    $it = $items(array_column($rows, 'id'));
    foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['items'] = implode(', ', $it[$r['id']] ?? []); $r['total_amount'] = (float) $r['total_amount']; } unset($r);
    $req = $pdo->query("SELECT id, table_no, type, note, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS mins FROM service_requests WHERE status = 'open' ORDER BY created_at")->fetchAll();
    $board = table_board($pdo); $tables = [];
    $sess = []; foreach ($pdo->query("SELECT table_no, pin, owner_name, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS mins FROM table_sessions WHERE status = 'active'")->fetchAll() as $s) $sess[(int) $s['table_no']] = $s;
    $statusRows = $pdo->query("SELECT table_no, status FROM restaurant_tables")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($board as $n => $t) {
        $mine = array_values(array_filter($rows, fn($o) => (int) $o['table_no'] === $n && $o['order_type'] === 'dine_in'));
        $tables[] = ['table_no' => $n, 'label' => $t['label'], 'seats' => $t['seats'], 'state' => $t['state'], 'db_status' => $statusRows[$n] ?? 'free',
                     'pin' => $sess[$n]['pin'] ?? null, 'owner' => $sess[$n]['owner_name'] ?? null, 'mins' => $sess[$n]['mins'] ?? null,
                     'orders' => count($mine), 'amount' => array_sum(array_column($mine, 'total_amount')),
                     'unpaid' => count(array_filter($mine, fn($o) => in_array($o['payment_status'], ['unpaid', 'failed', 'verifying'], true))),
                     'ready' => count(array_filter($mine, fn($o) => $o['status'] === 'ready'))];
    }
    $resv = $pdo->query("SELECT id, name, party_size, table_no, status, TIME_FORMAT(res_time,'%h:%i %p') AS at FROM reservations WHERE res_date = CURDATE() AND status IN ('pending','confirmed') AND res_time >= (CURTIME() - INTERVAL 45 MINUTE) ORDER BY res_time LIMIT 12")->fetchAll();
    out(true, '', ['orders' => $rows, 'requests' => $req, 'tables' => $tables, 'reservations' => $resv, 'me' => $who, 'at' => date('h:i:s A')]);
}

$id = (int) ($in['id'] ?? 0); $tn = (int) ($in['table_no'] ?? 0);
if (in_array($a, ['confirm', 'serve', 'complete', 'collect'], true)) {
    $o = $order($id); if (!$o) out(false, 'Order not found');
    if (in_array($o['status'], ['completed', 'cancelled'], true)) out(false, 'This order is already closed.');
    if ($a === 'confirm') { $ok = $o['status'] === 'placed' && order_set_status($pdo, $id, 'confirmed', $by, 'Confirmed by waiter'); admin_log($pdo, 'waiter_confirm', $o['order_code']); out($ok, $ok ? 'Order confirmed — sent to the kitchen' : 'Only new orders can be confirmed'); }
    if ($a === 'serve') { if ($o['status'] !== 'ready') out(false, 'The kitchen has not marked this order Ready yet.'); $ok = order_set_status($pdo, $id, 'served', $by, 'Served by ' . $who); admin_log($pdo, 'waiter_serve', $o['order_code'] . ' table ' . $o['table_no']); out($ok, $ok ? 'Marked as served ✔' : 'Could not update'); }
    if ($a === 'collect') {
        $m = in_array($in['method'] ?? '', ['cash', 'upi', 'card'], true) ? $in['method'] : 'cash';
        if ($o['payment_status'] === 'paid') out(false, 'Already paid.');
        $ok = payment_mark_paid($pdo, $o, $m, null, $by, 'collected by ' . $who); admin_log($pdo, 'waiter_collect', $o['order_code'] . ' ' . $m . ' ₹' . $o['total_amount']);
        $o = $order($id); $closed = false;
        if ($ok && $o['status'] === 'served') { $closed = order_set_status($pdo, $id, 'completed', $by, 'Paid and served'); }
        out($ok, $ok ? 'Payment received ✔' . ($closed ? ' — order completed' : '') : 'Could not record the payment', ['completed' => $closed]);
    }
    if ($a === 'complete') {
        if ($o['status'] !== 'served') out(false, 'Serve the order first.'); if ($o['payment_status'] !== 'paid') out(false, 'Collect the payment first.');
        $ok = order_set_status($pdo, $id, 'completed', $by, 'Completed by waiter'); admin_log($pdo, 'waiter_complete', $o['order_code']); out($ok, $ok ? 'Order completed ✔' : 'Could not update');
    }
}
if ($a === 'request_done') {
    $u = $pdo->prepare("UPDATE service_requests SET status = 'done', done_at = NOW(), done_by = ? WHERE id = ? AND status = 'open'"); $u->execute([$who, $id]);
    admin_log($pdo, 'waiter_request', '#' . $id); out($u->rowCount() === 1, $u->rowCount() === 1 ? 'Done ✔' : 'Already handled by someone else');
}
if (in_array($a, ['table_free', 'table_clean', 'table_open', 'table_seat'], true)) {
    $ex = $pdo->prepare("SELECT 1 FROM restaurant_tables WHERE table_no = ?"); $ex->execute([$tn]); if (!$ex->fetchColumn()) out(false, 'Unknown table');
    if ($a === 'table_free' || $a === 'table_clean') {
        $open = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE table_no = ? AND order_type = 'dine_in' AND status NOT IN ('completed','cancelled')"); $open->execute([$tn]);
        if ((int) $open->fetchColumn() > 0 && empty($in['force'])) out(false, 'This table still has open orders. Finish or cancel them first.', ['needs_force' => true]);
        table_release($pdo, $tn, 'waiter ' . $who, $a === 'table_clean'); admin_log($pdo, 'waiter_' . $a, "table $tn"); out(true, $a === 'table_clean' ? 'Table marked for cleaning 🧽' : 'Table is free now');
    }
    if ($a === 'table_open') { $pdo->prepare("UPDATE restaurant_tables SET status = 'free' WHERE table_no = ?")->execute([$tn]); admin_log($pdo, 'waiter_table_open', "table $tn"); out(true, 'Table is ready for guests ✔'); }
    if ($a === 'table_seat') { [$ok, $m, $pin] = table_seat_by_staff($pdo, $tn, $who); admin_log($pdo, 'waiter_seat', "table $tn"); out($ok, $ok ? 'Seated. Table PIN ' . $pin : $m, ['pin' => $pin]); }
}
if ($a === 'seat_reservation') {
    $r = $pdo->prepare("SELECT * FROM reservations WHERE id = ? AND status IN ('pending','confirmed')"); $r->execute([$id]); $r = $r->fetch(); if (!$r) out(false, 'Booking not found');
    if (!$r['table_no']) out(false, 'No table is assigned to this booking yet.');
    tbl_cleanup($pdo); if (tbl_session($pdo, (int) $r['table_no'])) out(false, 'Table ' . $r['table_no'] . ' is still occupied.');
    [$ok, $m, $pin] = table_seat_by_staff($pdo, (int) $r['table_no'], $who);
    $pdo->prepare("UPDATE reservations SET status = 'seated' WHERE id = ?")->execute([$id]); admin_log($pdo, 'waiter_seat_booking', $r['name'] . ' table ' . $r['table_no']);
    out(true, 'Seated at Table ' . $r['table_no'] . '. PIN ' . $pin, ['pin' => $pin]);
}
out(false, 'Unknown action');
