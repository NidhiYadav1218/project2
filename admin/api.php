<?php
/** admin/api.php — JSON endpoints used by the kitchen board, inventory page and live notifications. */
require_once __DIR__ . '/_init.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
if (empty($_SESSION['admin_id'])) { http_response_code(401); echo json_encode(['ok'=>false,'msg'=>'Not logged in']); exit; }
$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
function out(bool $ok, string $msg = '', array $x = []) { echo json_encode(['ok'=>$ok,'msg'=>$msg] + $x); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) { http_response_code(419); out(false, 'Session expired — refresh the page.'); }

/* ---- quick search (Ctrl+K): only searches what this role may open ---- */
if ($a === 'search') {
    $q = trim((string) ($_GET['q'] ?? '')); if (mb_strlen($q) < 2) out(true, '', ['orders'=>[], 'customers'=>[], 'dishes'=>[]]);
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; $res = ['orders'=>[], 'customers'=>[], 'dishes'=>[]];
    if (admin_can('orders_view')) { $st = $pdo->prepare("SELECT o.id, o.order_code, o.status, o.total_amount, c.name FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.order_code LIKE ? OR c.name LIKE ? OR c.mobile LIKE ? ORDER BY o.id DESC LIMIT 6"); $st->execute([$like, $like, $like]); $res['orders'] = $st->fetchAll(); }
    if (admin_can('customers')) { $st = $pdo->prepare("SELECT id, name, mobile FROM customers WHERE name LIKE ? OR mobile LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 5"); $st->execute([$like, $like, $like]); $res['customers'] = $st->fetchAll(); }
    if (admin_can('menu')) { $st = $pdo->prepare("SELECT id, name, price, stock_status FROM menu_items WHERE name LIKE ? OR english_name LIKE ? ORDER BY popularity DESC LIMIT 6"); $st->execute([$like, $like]); $res['dishes'] = $st->fetchAll(); }
    out(true, '', $res);
}

/* ---- allergen labels (one dish at a time, from Menu tools) ---- */
if ($a === 'set_allergens') {
    if (!admin_can('tools')) out(false, 'Not allowed');
    $id = (int) ($in['id'] ?? 0); $list = array_values(array_intersect((array) ($in['allergens'] ?? []), array_keys(allergen_names())));
    $val = !empty($in['none']) || !$list ? (!empty($in['none']) ? 'none' : null) : implode(',', $list);
    $u = $pdo->prepare("UPDATE menu_items SET allergens = ? WHERE id = ?"); $u->execute([$val, $id]);
    admin_log($pdo, 'allergens', "dish #$id = " . ($val ?? 'cleared')); out(true, 'Saved');
}

/* ---- service requests (call waiter / bill / water / cleaning) ---- */
if ($a === 'requests') {
    if (!admin_can('requests')) out(false, 'Not allowed');
    $open = $pdo->query("SELECT id, table_no, type, note, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS age, created_at FROM service_requests WHERE status = 'open' ORDER BY created_at ASC")->fetchAll();
    out(true, '', ['open' => $open]);
}
if ($a === 'request_done') {
    if (!admin_can('requests')) out(false, 'Not allowed');
    $u = $pdo->prepare("UPDATE service_requests SET status = 'done', done_at = NOW(), done_by = ? WHERE id = ? AND status = 'open'");
    $u->execute([$_SESSION['admin_name'] ?? 'admin', (int) ($in['id'] ?? 0)]);
    out($u->rowCount() === 1, $u->rowCount() === 1 ? 'Done' : 'Already handled');
}

/* ---- reservations ---- */
if ($a === 'reservation_set') {
    if (!admin_can('reservations')) out(false, 'Not allowed');
    $id = (int) ($in['id'] ?? 0); $to = (string) ($in['status'] ?? ''); $table = (int) ($in['table_no'] ?? 0) ?: null;
    if (!in_array($to, ['confirmed', 'declined', 'seated', 'no_show', 'cancelled'], true)) out(false, 'Bad status');
    $r = $pdo->prepare("SELECT status FROM reservations WHERE id = ?"); $r->execute([$id]); $cur = $r->fetchColumn();
    if (!$cur) out(false, 'Reservation not found');
    $ok = ['pending' => ['confirmed', 'declined', 'cancelled'], 'confirmed' => ['seated', 'no_show', 'cancelled'], 'seated' => [], 'declined' => [], 'cancelled' => [], 'no_show' => []];
    if (!in_array($to, $ok[$cur] ?? [], true)) out(false, "A $cur booking cannot become $to.");
    if ($table) { $t = $pdo->prepare("SELECT 1 FROM restaurant_tables WHERE table_no = ?"); $t->execute([$table]); if (!$t->fetchColumn()) out(false, 'That table does not exist.'); }
    $pdo->prepare("UPDATE reservations SET status = ?, table_no = COALESCE(?, table_no) WHERE id = ?")->execute([$to, $table, $id]);
    admin_log($pdo, 'reservation', "#$id $cur -> $to"); out(true, 'Updated');
}

/* ---- live table map ---- */
if ($a === 'tablemap') {
    if (!admin_can('tables')) out(false, 'Not allowed');
    $tables = $pdo->query("SELECT table_no, label, seats FROM restaurant_tables ORDER BY table_no")->fetchAll();
    $ord = $pdo->query("SELECT table_no, COUNT(*) n, SUM(total_amount) amt, MIN(TIMESTAMPDIFF(MINUTE, created_at, NOW())) mins, GROUP_CONCAT(DISTINCT status) sts, SUM(payment_status <> 'paid') unpaid FROM orders WHERE table_no IS NOT NULL AND status IN ('placed','confirmed','preparing','ready','served') GROUP BY table_no")->fetchAll(PDO::FETCH_UNIQUE);
    $req = $pdo->query("SELECT table_no, GROUP_CONCAT(type) types FROM service_requests WHERE status = 'open' GROUP BY table_no")->fetchAll(PDO::FETCH_KEY_PAIR);
    $res = $pdo->query("SELECT table_no, MIN(res_time) t, MIN(name) nm FROM reservations WHERE table_no IS NOT NULL AND res_date = CURDATE() AND status IN ('confirmed') AND res_time BETWEEN (CURTIME() - INTERVAL 30 MINUTE) AND (CURTIME() + INTERVAL 90 MINUTE) GROUP BY table_no")->fetchAll(PDO::FETCH_UNIQUE);
    $out = [];
    foreach ($tables as $t) { $n = (int) $t['table_no'];
        $state = isset($ord[$n]) ? 'occupied' : (isset($res[$n]) ? 'reserved' : 'free');
        $out[] = ['table_no' => $n, 'label' => $t['label'], 'seats' => (int) $t['seats'], 'state' => $state, 'orders' => (int) ($ord[$n]['n'] ?? 0), 'amount' => (float) ($ord[$n]['amt'] ?? 0), 'mins' => $ord[$n]['mins'] ?? null, 'statuses' => $ord[$n]['sts'] ?? '', 'unpaid' => (int) ($ord[$n]['unpaid'] ?? 0), 'requests' => $req[$n] ?? '', 'reserved_for' => $res[$n]['nm'] ?? '', 'reserved_at' => $res[$n]['t'] ?? ''];
    }
    out(true, '', ['tables' => $out]);
}

if ($a === 'pulse') {
    $latest = (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM orders")->fetchColumn();
    out(true, '', ['latest' => $latest, 'counts' => admin_counts($pdo)]);
}

if ($a === 'kitchen') {
    $rows = $pdo->query("SELECT id, order_code, status, table_no, order_type, customer_note, eta_minutes, payment_status, created_at,
                                TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS age
                         FROM orders WHERE status IN ('placed','confirmed','preparing','ready') ORDER BY created_at ASC")->fetchAll();
    $itemsSt = $pdo->prepare("SELECT item_name, quantity FROM order_items WHERE order_id = ?");
    foreach ($rows as &$r) { $itemsSt->execute([$r['id']]); $r['items'] = $itemsSt->fetchAll(); }
    out(true, '', ['orders' => $rows, 'latest' => (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM orders")->fetchColumn()]);
}

if ($a === 'status') {
    $id = (int) ($in['id'] ?? 0); $to = (string) ($in['status'] ?? '');
    $o = $pdo->prepare("SELECT status, payment_status FROM orders WHERE id = ?"); $o->execute([$id]); $o = $o->fetch();
    if (!$o) out(false, 'Order not found');
    if ($o['status'] === 'completed' || $o['status'] === 'cancelled') out(false, 'This order is already closed.');
    if ($to === 'completed' && $o['payment_status'] !== 'paid') out(false, 'Collect the payment first (Billing & payments), then complete the order.');
    if (!admin_can('orders') && !admin_can('kitchen')) out(false, 'Your role cannot change order status.');
    if (!admin_can('orders') && !in_array($to, ['preparing', 'ready'], true)) out(false, 'Kitchen accounts can only move orders to Preparing or Ready.');
    if (!order_transition_ok($o['status'], $to)) out(false, 'Not allowed: ' . status_label($o['status']) . ' cannot go to ' . status_label($to) . '. Orders only move forward (or can be cancelled before they are served).');
    $ok = order_set_status($pdo, $id, $to, 'admin:' . ($_SESSION['admin_name'] ?? ''));
    if ($ok) admin_log($pdo, 'order_status', "#$id → $to");
    out($ok, $ok ? 'Updated' : 'Nothing changed');
}

if (in_array($a, ['stock', 'availability'], true) && !admin_can('inventory')) out(false, 'Your role cannot change stock.');
if ($a === 'stock') {
    $id = (int) ($in['id'] ?? 0); $qty = max(0, min(99999, (int) ($in['qty'] ?? 0))); $alert = max(0, min(9999, (int) ($in['alert'] ?? 10)));
    $pdo->prepare("UPDATE menu_items SET stock_qty = ?, low_stock_alert = ?, stock_status = IF(? > 0, 'in_stock', 'out_of_stock') WHERE id = ?")->execute([$qty, $alert, $qty, $id]);
    admin_log($pdo, 'stock', "item #$id = $qty");
    out(true, 'Saved', ['qty' => $qty]);
}

if ($a === 'availability') {
    $id = (int) ($in['id'] ?? 0); $on = !empty($in['on']);
    $pdo->prepare("UPDATE menu_items SET stock_status = ?, stock_qty = IF(? AND stock_qty = 0, 10, stock_qty) WHERE id = ?")->execute([$on ? 'in_stock' : 'out_of_stock', $on ? 1 : 0, $id]);
    out(true, $on ? 'Available' : 'Marked sold out');
}
out(false, 'Unknown action');
