<?php
/**
 * includes/functions.php — shared helpers (security, settings, order workflow).
 * Loaded once from config/database.php, so every page and API has them.
 */

function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function money($n): string { return '₹' . number_format((float) $n, 0); }
function money2($n): string { return '₹' . number_format((float) $n, 2); }

/* ---------- CSRF (every POST form in the admin panel uses this) ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_ok(): bool {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}
function csrf_check(): void {
    if (!csrf_ok()) { http_response_code(419); die('Session expired or invalid request. Go back, refresh the page and try again.'); }
}

/* ---------- one-time flash messages ---------- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) $out .= '<div class="alert alert-' . ($t === 'ok' ? 'success' : 'error') . '">' . e($m) . '</div>';
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- settings (key/value table) ---------- */
function settings_all(PDO $pdo): array {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach ($pdo->query("SELECT k, v FROM settings") as $r) $cache[$r['k']] = $r['v']; } catch (PDOException $e) { }
    }
    return $cache;
}
function setting(PDO $pdo, string $key, $default = '') { $a = settings_all($pdo); return $a[$key] ?? $default; }
function setting_save(PDO $pdo, string $key, string $val): void {
    $pdo->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$key, $val]);
}

/* ---------- site URL (used inside QR codes, so phones can open them) ---------- */
function site_base_path(): string {
    $root = str_replace('\\', '/', dirname(__DIR__));
    $doc  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($doc !== '' && strpos($root, $doc) === 0) return rtrim(substr($root, strlen($doc)), '/');
    $s = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return rtrim(preg_replace('#/(customer|auth|admin|api)/[^/]*$|/[^/]*$#', '', $s), '/');
}
function site_url(PDO $pdo, string $path = ''): string {
    $custom = trim((string) setting($pdo, 'public_base_url', ''));
    if ($custom !== '') $base = rtrim($custom, '/');
    else {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $https . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . site_base_path();
    }
    return $base . '/' . ltrim($path, '/');
}

/* ---------- order workflow ---------- */
const ORDER_FLOW = ['placed', 'confirmed', 'preparing', 'ready', 'served', 'completed'];
function order_status_meta(): array {
    return [
        'placed'    => ['Order placed',   '🧾', '#a855f7'],
        'confirmed' => ['Confirmed',      '✅', '#3b82f6'],
        'preparing' => ['Preparing',      '👨‍🍳', '#f59e0b'],
        'ready'     => ['Ready',          '🔔', '#10b981'],
        'served'    => ['Served',         '🍽️', '#06b6d4'],
        'completed' => ['Completed',      '🎉', '#22c55e'],
        'cancelled' => ['Cancelled',      '✖️', '#ef4444'],
    ];
}
function status_label(string $s): string { return order_status_meta()[$s][0] ?? ucfirst($s); }
function status_badge(string $s): string {
    $m = order_status_meta()[$s] ?? [ucfirst($s), '•', '#999'];
    return '<span class="st-badge" style="--c:' . $m[2] . '">' . $m[1] . ' ' . e($m[0]) . '</span>';
}
function pay_badge(string $s): string {
    $map = ['unpaid' => ['Unpaid', '#f59e0b'], 'verifying' => ['Verifying', '#3b82f6'], 'paid' => ['Paid', '#22c55e'], 'failed' => ['Payment failed', '#ef4444'], 'refunded' => ['Refunded', '#a855f7']];
    $m = $map[$s] ?? [ucfirst($s), '#999'];
    return '<span class="st-badge" style="--c:' . $m[1] . '">' . e($m[0]) . '</span>';
}

/**
 * Change an order's status and write the timeline entry.
 *  - only forward moves are allowed (placed > confirmed > preparing > ready > served > completed); cancel is allowed until served
 *  - cancelling puts stock back (single dishes AND the dishes inside combos) and gives back used loyalty points
 *  - cancelling an order that was already paid/verifying marks it "refunded" so the cashier knows money is owed back
 *  - loyalty points are earned when the order is COMPLETED (so cancelled orders cannot farm points)
 * Returns false (and changes nothing) when the move is not allowed.
 */
function order_set_status(PDO $pdo, int $orderId, string $status, string $by = 'system', ?string $note = null): bool {
    if (!isset(order_status_meta()[$status])) return false;
    $cur = $pdo->prepare("SELECT status, payment_status, customer_id, total_amount, points_used FROM orders WHERE id = ?"); $cur->execute([$orderId]);
    $o = $cur->fetch();
    if (!$o || $o['status'] === $status || !order_transition_ok($o['status'], $status)) return false;
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?")->execute([$status, $orderId]);
        $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?,?,?,?)")->execute([$orderId, $status, $note, $by]);
        if ($status === 'cancelled') {
            $back = [];
            $q = $pdo->prepare("SELECT menu_item_id AS id, SUM(quantity) AS q FROM order_items WHERE order_id = ? AND menu_item_id IS NOT NULL GROUP BY menu_item_id"); $q->execute([$orderId]);
            foreach ($q->fetchAll() as $r) $back[(int) $r['id']] = ($back[(int) $r['id']] ?? 0) + (int) $r['q'];
            $q = $pdo->prepare("SELECT ci.menu_item_id AS id, SUM(ci.quantity * oi.quantity) AS q FROM order_items oi JOIN combo_items ci ON ci.combo_id = oi.combo_id WHERE oi.order_id = ? AND oi.combo_id IS NOT NULL GROUP BY ci.menu_item_id"); $q->execute([$orderId]);
            foreach ($q->fetchAll() as $r) $back[(int) $r['id']] = ($back[(int) $r['id']] ?? 0) + (int) $r['q'];
            $up = $pdo->prepare("UPDATE menu_items SET stock_qty = stock_qty + ?, stock_status = 'in_stock' WHERE id = ?");
            foreach ($back as $mid => $qty) $up->execute([$qty, $mid]);
            if ((int) $o['points_used'] > 0) $pdo->prepare("UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id = ?")->execute([(int) $o['points_used'], $o['customer_id']]);
            if (in_array($o['payment_status'], ['paid', 'verifying'], true)) {
                $pdo->prepare("UPDATE orders SET payment_status = 'refunded' WHERE id = ?")->execute([$orderId]);
                $pdo->prepare("UPDATE payments SET status = 'refunded' WHERE order_id = ?")->execute([$orderId]);
                $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?,?,?,?)")->execute([$orderId, 'cancelled', 'Payment marked REFUNDED - return the money to the customer', $by]);
            }
        }
        if ($status === 'completed') {
            $pdo->prepare("UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id = ?")->execute([(int) floor(((float) $o['total_amount']) / 10), $o['customer_id']]);
        }
        if ($own) $pdo->commit();
    } catch (PDOException $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        error_log('order_set_status: ' . $e->getMessage());
        return false;
    }
    return true;
}
function order_eta(PDO $pdo, array $menuItemIds, int $totalQty): int {
    if (!$menuItemIds) return 20;
    $in = implode(',', array_map('intval', $menuItemIds));
    $max = (int) $pdo->query("SELECT COALESCE(MAX(prep_time),15) FROM menu_items WHERE id IN ($in)")->fetchColumn();
    return max(10, $max + 2 * max(0, $totalQty - 1));
}

function admin_log(PDO $pdo, string $action, string $detail = ''): void {
    try { $pdo->prepare("INSERT INTO admin_log (admin_id, action, detail) VALUES (?,?,?)")->execute([$_SESSION['admin_id'] ?? null, $action, mb_substr($detail, 0, 250)]); } catch (PDOException $e) { }
}

/** Validates + stores an uploaded dish photo. Returns relative path or throws. */
function save_dish_upload(array $f, string $slug): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (code ' . ($f['error'] ?? '?') . ').');
    if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('Image is larger than 5 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) throw new RuntimeException('Only JPG, PNG or WEBP images are allowed.');
    $dir = dirname(__DIR__) . '/assets/uploads/menu';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = preg_replace('/[^a-z0-9]+/', '-', strtolower($slug)) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the image.');
    return 'assets/uploads/menu/' . $name;
}

require_once __DIR__ . '/v3.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/tables.php';
