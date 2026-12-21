<?php
/**
 * includes/v3.php — v3 helpers: rate limiting, validation, security headers,
 * loyalty tiers, role permissions, maintenance mode. Loaded from functions.php.
 */

/* ---------- client IP + DB-backed rate limiting (survives cookie clearing) ---------- */
function client_ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45); }
function rate_count(PDO $pdo, string $bucket, int $windowSec): int {
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip = ? AND created_at > (NOW() - INTERVAL ? SECOND)");
        $s->execute([$bucket, client_ip(), $windowSec]);
        return (int) $s->fetchColumn();
    } catch (PDOException $e) { return 0; }   // table missing (v3 not installed yet): never block
}
function rate_hit(PDO $pdo, string $bucket): void {
    try {
        $pdo->prepare("INSERT INTO rate_limits (bucket, ip) VALUES (?, ?)")->execute([$bucket, client_ip()]);
        if (random_int(1, 60) === 1) $pdo->exec("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    } catch (PDOException $e) { }
}
function rate_clear(PDO $pdo, string $bucket): void {
    try { $pdo->prepare("DELETE FROM rate_limits WHERE bucket = ? AND ip = ?")->execute([$bucket, client_ip()]); } catch (PDOException $e) { }
}
/** true = allowed (and the hit is counted); false = limit reached */
function rate_allow(PDO $pdo, string $bucket, int $max, int $windowSec): bool {
    if (rate_count($pdo, $bucket, $windowSec) >= $max) return false;
    rate_hit($pdo, $bucket); return true;
}

/* ---------- validation ---------- */
function norm_mobile(string $m): string { $m = preg_replace('/[\s\-]/', '', $m); return preg_replace('/^(\+91|91|0)(?=\d{10}$)/', '', $m); }
function valid_mobile(string $m): bool { return (bool) preg_match('/^[6-9]\d{9}$/', $m); }
function valid_email(string $e): bool { return $e === '' || (strlen($e) <= 100 && filter_var($e, FILTER_VALIDATE_EMAIL)); }
function valid_name(string $n): bool { $l = mb_strlen($n); return $l >= 2 && $l <= 60 && !preg_match('/[<>]/', $n); }
function password_problem(string $p): ?string {
    if (strlen($p) < 6) return 'Password must be at least 6 characters.';
    if (strlen($p) > 72) return 'Password is too long (max 72 characters).';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) return 'Use at least one letter and one number in your password.';
    return null;
}

/* ---------- loyalty ---------- */
function loyalty_tier(int $points): array {   // [name, emoji, min, next_min|null]
    $t = [['Bronze', '🥉', 0, 200], ['Silver', '🥈', 200, 600], ['Gold', '🥇', 600, 1500], ['Platinum', '💎', 1500, null]];
    $cur = $t[0]; foreach ($t as $x) if ($points >= $x[2]) $cur = $x; return $cur;
}
function points_value(PDO $pdo): float { return max(0, (float) setting($pdo, 'point_value', '0.25')); }

/* ---------- admin roles: owner > manager > staff > kitchen ---------- */
function admin_can(string $perm): bool {
    $role = $_SESSION['admin_role'] ?? '';
    $map = [
        'owner'   => ['*'],
        'manager' => ['dashboard', 'waiter', 'orders', 'kitchen', 'billing', 'tables', 'menu', 'inventory', 'offers', 'customers', 'feedback', 'reports', 'requests', 'reservations', 'tools', 'audit'],
        'staff'   => ['dashboard', 'orders', 'kitchen', 'billing', 'tables', 'inventory', 'requests', 'reservations', 'feedback', 'waiter'],
        'kitchen' => ['kitchen'],
        'waiter'  => ['waiter'],
    ];
    $p = $map[$role] ?? [];
    if ($perm === 'orders_view' && in_array('orders', $p, true)) return true;
    return in_array('*', $p, true) || in_array($perm, $p, true);
}
function admin_require_perm(string $perm): void {
    if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
    if (!admin_can($perm)) { http_response_code(403); die('<body style="font-family:Arial;background:#12091f;color:#eee;padding:40px"><h2>Not allowed</h2><p>Your role (' . e($_SESSION['admin_role'] ?? '?') . ') cannot open this page.</p><p><a style="color:#c084fc" href="dashboard.php">Back</a></p>'); }
}

/* ---------- order status transitions (forward only; cancel allowed until served) ---------- */
function order_transition_ok(string $from, string $to): bool {
    $next = ['placed' => ['confirmed', 'preparing', 'cancelled'], 'confirmed' => ['preparing', 'cancelled'], 'preparing' => ['ready', 'cancelled'],
             'ready' => ['served', 'cancelled'], 'served' => ['completed'], 'completed' => [], 'cancelled' => []];
    return in_array($to, $next[$from] ?? [], true);
}

/* ---------- boot: security headers, error logging, maintenance mode ---------- */
function v3_boot(PDO $pdo): void {
    if (PHP_SAPI === 'cli') return;
    ensure_v4_schema($pdo);
    ensure_v5_schema($pdo);
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(self), microphone=(self), geolocation=()');
    }
    $dir = dirname(__DIR__) . '/storage';
    if (is_dir($dir) || @mkdir($dir, 0755, true)) { ini_set('log_errors', '1'); ini_set('error_log', $dir . '/error.log'); }
    ini_set('display_errors', '0');
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (!preg_match('#/(admin|api)/|/install\.php$|/sw\.js$#', $script) && setting($pdo, 'maintenance_mode', '0') === '1') {
        http_response_code(503); header('Retry-After: 1800');
        die('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Back soon</title><body style="font-family:Poppins,Arial,sans-serif;background:#12091f;color:#fff;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center"><div><div style="font-size:4rem">🛠️</div><h1>We\'ll be right back</h1><p style="color:#c9b8e6">' . e(setting($pdo, 'restaurant_name', 'Smart Menu')) . ' is being updated. Please check again in a few minutes.</p></div>');
    }
}

/* ---------- customer login guard: 5 wrong tries per account / 40 per IP in 15 minutes ---------- */
function login_locked(PDO $pdo, string $ident): ?string {
    if (rate_count($pdo, 'login:' . md5(mb_strtolower($ident)), 900) >= 5 || rate_count($pdo, 'loginip', 900) >= 40)
        return 'Too many wrong attempts. Please wait 15 minutes, or use "Forgot password".';
    return null;
}
function login_failed(PDO $pdo, string $ident): void { rate_hit($pdo, 'login:' . md5(mb_strtolower($ident))); rate_hit($pdo, 'loginip'); log_activity($pdo, 'login_failed', 'Wrong password or unknown account for "' . mb_substr($ident, 0, 40) . '"', null, null, 'Guest'); }
function login_succeeded(PDO $pdo, string $ident, array $customer): void {
    session_regenerate_id(true);   // stops session-fixation
    $_SESSION['customer_id'] = (int) $customer['id'];
    $_SESSION['user_name']   = $customer['name'];
    rate_clear($pdo, 'login:' . md5(mb_strtolower($ident)));
    log_activity($pdo, 'login', 'Logged in on a ' . activity_device(), null, (int) $customer['id'], $customer['name']);
}

/* ---------- create a customer account (shared by the register page and the register API) ---------- */
function register_customer(PDO $pdo, array $in): array {   // [ok(bool), message]
    $name = trim((string) ($in['name'] ?? '')); $mobile = norm_mobile(trim((string) ($in['mobile'] ?? '')));
    $email = trim((string) ($in['email'] ?? '')); $username = trim((string) ($in['username'] ?? '')); $pw = (string) ($in['password'] ?? '');
    $ref = strtoupper(trim((string) ($in['referral'] ?? '')));
    if (!valid_name($name)) return [false, 'Please enter your name (2–60 letters, no < or > symbols).'];
    if (!valid_mobile($mobile)) return [false, 'Please enter a valid 10-digit Indian mobile number.'];
    if (!valid_email($email)) return [false, 'Please enter a valid email address (or leave it empty).'];
    if ($username !== '' && !preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) return [false, 'Username: 3–30 letters, numbers, dot or underscore.'];
    if ($m = password_problem($pw)) return [false, $m];
    if (!rate_allow($pdo, 'register', 30, 3600)) return [false, 'Too many sign-ups from this device. Please try again later.'];
    $c = $pdo->prepare("SELECT id FROM customers WHERE mobile = ? OR (email = ? AND email <> '') OR (username = ? AND username <> '') LIMIT 1");
    $c->execute([$mobile, $email, $username]);
    if ($c->fetch()) return [false, 'An account with this mobile, email or username already exists.'];
    $refBy = null;
    if ($ref !== '') { $r = $pdo->prepare("SELECT id FROM customers WHERE referral_code = ?"); $r->execute([$ref]); $refBy = $r->fetchColumn() ?: null; if (!$refBy) return [false, 'That referral code was not found.']; }
    try {
        $code = 'SM' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $pdo->prepare("INSERT INTO customers (name, email, mobile, username, password, loyalty_points, referral_code, referred_by) VALUES (?,?,?,?,?,0,?,?)")
            ->execute([$name, $email !== '' ? $email : null, $mobile, $username !== '' ? $username : null, password_hash($pw, PASSWORD_DEFAULT), $code, $refBy]);
        $newId = (int) $pdo->lastInsertId();
        if ($refBy) {   // both people get bonus points
            $bonus = max(0, (int) setting($pdo, 'referral_bonus', 50));
            $pdo->prepare("UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id IN (?, ?)")->execute([$bonus, $refBy, $newId]);
        }
    } catch (PDOException $e) { error_log('register: ' . $e->getMessage()); return [false, 'Could not create the account. Please try again.']; }
    log_activity($pdo, 'register', 'New account created' . ($refBy ? ' (used a referral code)' : ''), null, $newId, $name);
    return [true, 'Account created'];
}

/* ---------- add-ons: the SERVER knows each add-on's price (the browser only says which ones were ticked) ---------- */
function addon_catalog(): array {
    return ['Extra Cheese' => 30, 'Extra Sauce' => 20, 'Extra Topping' => 20, 'Extra Chutney' => 10, 'Extra Spicy' => 0, 'Less Spicy' => 0,
            'No Onion' => 0, 'No Garlic' => 0, 'Jain (no onion/garlic)' => 0, 'Less Oil' => 0, 'Less Sugar' => 0, 'Extra Ice' => 0, 'No Ice' => 0, 'Pack separately' => 0];
}
function addons_for(array $item): array {   // which add-ons make sense for THIS dish: [label => price]
    $cat = $item['category_name'] ?? ''; $sub = mb_strtolower((string) ($item['subcategory'] ?? '')); $all = addon_catalog();
    $pick = function (array $labels) use ($all) { $o = []; foreach ($labels as $l) $o[$l] = $all[$l]; return $o; };
    if (preg_match('/beverage|drink|juice|shake|lassi|tea|coffee/', $sub)) return $pick(['Less Sugar', 'Extra Ice', 'No Ice']);
    if (preg_match('/dessert|sweet|ice cream/', $sub)) return $pick(['Less Sugar', 'Extra Topping']);
    if (preg_match('/salad|soup|stew/', $sub)) return $pick(['Less Spicy', 'Extra Spicy', 'No Onion', 'No Garlic']);
    if (preg_match('/pizza|pasta|taco|tostada|sandwich|burger|wrap|quesadilla|nachos|burrito/', $sub)) return $pick(['Extra Cheese', 'Extra Sauce', 'Extra Spicy', 'Less Spicy', 'No Onion']);
    return $pick(['Extra Spicy', 'Less Spicy', 'No Onion', 'No Garlic', 'Jain (no onion/garlic)', 'Less Oil', 'Extra Chutney']);
}
function addon_extra_from_note(string $note): float {   // price of the ticked add-ons, from the catalog
    $cat = addon_catalog(); $sum = 0.0;
    foreach (array_unique(array_map('trim', explode(',', $note))) as $l) if (isset($cat[$l])) $sum += $cat[$l];
    return $sum;
}

/* ---------- allergens ---------- */
function allergen_names(): array { return ['dairy' => 'Dairy', 'gluten' => 'Gluten', 'nuts' => 'Nuts', 'egg' => 'Egg', 'soy' => 'Soy', 'sesame' => 'Sesame', 'seafood' => 'Seafood']; }
/** Keyword-based SUGGESTION from the dish text. Staff must still verify it (see Admin > Tools). Returns 'none' or 'dairy,gluten'. */
function suggest_allergens(string $text): string {
    $t = mb_strtolower($text);
    $rules = ['dairy' => 'paneer|cheese|butter|ghee|cream|milk|yogh?urt|curd|dahi|raita|lassi|mozzarella|parmesan|ricotta|mascarpone|burrata|khoya|mawa|malai|rabdi|rabri|kheer|kulfi|ice cream|shrikhand|basundi|makhani|tiramisu|panna cotta|gulab jamun|rasgulla|rasmalai|peda|barfi|burfi|halwa|custard|chaas|buttermilk|kadhi|feta|queso|crema',
              'gluten' => 'wheat|maida|naan|roti|chapati|paratha|bhatura|bhature|kulcha|pizza|pasta|noodle|ramen|udon|soba|bread|pav|bun|tempura|tortilla|taco|burrito|quesadilla|flour|spaghetti|lasagn|gnocchi|dumpling|mandu|gyoza|samosa|kachori|puri|poori|cake|biscuit|couscous|ravioli|focaccia|bruschetta|crepe|sandwich|burger|wrap|semolina|sooji|rava|upma|khakhra|thepla|bhakri|dalia|seviyan|vermicelli|soy sauce|panko|breaded|crouton|garlic bread|manchurian|hakka|chowmein|chow mein',
              'nuts' => 'almond|cashew|pistachio|walnut|peanut|kaju|badam|pista|hazelnut|pine nut|pesto|marzipan|chikki|nutella|praline|pecan|groundnut|dry fruit',
              'egg' => 'egg|mayo|mayonnaise|aioli|custard|tiramisu|carbonara|omelette|souffle|chawanmushi|tamago|cake|meringue|brownie|pancake|waffle|crepe|tempura',
              'soy' => 'soy|tofu|miso|edamame|tempeh|teriyaki|tamari|manchurian|hakka|schezwan|szechuan|gochujang|doenjang|ssamjang|kimchi|dashi',
              'sesame' => 'sesame|til |tahini|gomae|hummus|goma|gomashio|ssamjang|bao|bagel|chikki|gajak|rewri',
              'seafood' => 'fish|prawn|shrimp|crab|squid|anchovy|oyster|kimchi|dashi|katsuobushi|bonito|fish sauce|surimi|tuna|salmon'];
    $found = [];
    foreach ($rules as $code => $re) if (preg_match('/' . $re . '/u', $t)) $found[] = $code;
    return $found ? implode(',', $found) : 'none';
}

/* ---------- delete a customer's account: personal data is erased, past orders stay anonymous for the restaurant's accounts ---------- */
function delete_customer_account(PDO $pdo, int $cid): void {
    $pdo->beginTransaction();
    foreach (["DELETE FROM favorites WHERE customer_id = ?", "DELETE FROM item_reviews WHERE customer_id = ?", "DELETE FROM reservations WHERE customer_id = ?", "UPDATE service_requests SET customer_id = NULL WHERE customer_id = ?"] as $q) $pdo->prepare($q)->execute([$cid]);
    $pdo->prepare("UPDATE customers SET name = 'Deleted customer', email = NULL, mobile = CONCAT('deleted-', id), username = NULL, password = ?, loyalty_points = 0, referral_code = NULL, referred_by = NULL WHERE id = ?")
        ->execute([password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $cid]);
    $pdo->commit();
}

/** which permission each admin page needs (owner can open everything) */
function admin_page_perm(string $page): string {
    $m = ['dashboard' => 'dashboard', 'analytics' => 'reports', 'reports' => 'reports', 'closing' => 'reports', 'orders' => 'orders_view', 'order-view' => 'orders_view', 'kot' => 'kitchen',
          'kitchen' => 'kitchen', 'waiter' => 'waiter', 'waiter_api' => 'waiter', 'billing' => 'billing', 'tables' => 'tables', 'tablemap' => 'tables', 'requests' => 'requests', 'reservations' => 'reservations',
          'menu' => 'menu', 'add-item' => 'menu', 'edit-item' => 'menu', 'categories' => 'menu', 'inventory' => 'inventory', 'offers' => 'offers', 'combos' => 'offers',
          'customers' => 'customers', 'activity' => 'audit', 'feedback' => 'feedback', 'tools' => 'tools', 'audit' => 'audit', 'settings' => 'settings', 'selftest' => 'selftest'];
    return $m[$page] ?? 'settings';   // unknown pages are owner-only
}

function csrf_ok_get(string $t): bool { return $t !== '' && hash_equals(csrf_token(), $t); }

/** every customer must have a referral code: create one on demand if the account was made by an older version */
function ensure_referral_code(PDO $pdo, int $cid): string {
    $c = $pdo->prepare("SELECT referral_code FROM customers WHERE id = ?"); $c->execute([$cid]); $code = (string) $c->fetchColumn();
    if ($code !== '') return $code;
    for ($i = 0; $i < 5; $i++) {
        $code = 'SM' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        try { $pdo->prepare("UPDATE customers SET referral_code = ? WHERE id = ? AND referral_code IS NULL")->execute([$code, $cid]); return $code; } catch (PDOException $e) { }
    }
    return '';
}

/* =====================================================================
 * v4 — customer activity log + payment details
 *  - customer_activity : every important thing a customer (or guest) does, shown in Admin -> Customer activity
 *  - payments.*        : card last4 / brand, failure reason, number of attempts
 * Tables/columns are created automatically the first time any page loads (no re-install needed).
 * ===================================================================== */
function ensure_v4_schema(PDO $pdo): void {
    static $done = false; if ($done) return; $done = true;
    try {
        if (setting($pdo, 'schema_v4', '') === '1') return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_activity (
            id            BIGINT AUTO_INCREMENT PRIMARY KEY,
            customer_id   INT NULL,
            customer_name VARCHAR(100) NULL,
            session_key   VARCHAR(16) NULL,
            action        VARCHAR(40) NOT NULL,
            detail        VARCHAR(255) NULL,
            page          VARCHAR(160) NULL,
            ref_code      VARCHAR(40) NULL,
            ip            VARCHAR(45) NULL,
            device        VARCHAR(20) NULL,
            created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_act_time (created_at),
            INDEX idx_act_cust (customer_id, created_at),
            INDEX idx_act_action (action),
            INDEX idx_act_ref (ref_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach (["card_last4 VARCHAR(4) NULL", "card_brand VARCHAR(20) NULL", "failure_reason VARCHAR(120) NULL", "attempts INT NOT NULL DEFAULT 0", "updated_at DATETIME NULL"] as $col)
            $pdo->exec("ALTER TABLE payments ADD COLUMN IF NOT EXISTS $col");
        $pdo->exec("ALTER TABLE orders MODIFY payment_status ENUM('unpaid','verifying','paid','failed','refunded') NOT NULL DEFAULT 'unpaid'");
        setting_save($pdo, 'schema_v4', '1');
    } catch (Throwable $e) { error_log('ensure_v4_schema: ' . $e->getMessage()); }
}

/** v5 — table sessions (one group per table) + waiter role. Created automatically, like v4. */
function ensure_v5_schema(PDO $pdo): void {
    static $done = false; if ($done) return; $done = true;
    try {
        if (setting($pdo, 'schema_v5', '') === '1') return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS table_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY, table_no INT NOT NULL, owner_key VARCHAR(16) NOT NULL, owner_customer_id INT NULL, owner_name VARCHAR(80) NULL,
            pin CHAR(4) NOT NULL, status ENUM('active','closed') NOT NULL DEFAULT 'active', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL, closed_at DATETIME NULL, closed_by VARCHAR(60) NULL, INDEX idx_ts_table (table_no, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS table_members (
            session_id INT NOT NULL, member_key VARCHAR(16) NOT NULL, customer_id INT NULL, joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (session_id, member_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("ALTER TABLE admin MODIFY role ENUM('owner','manager','staff','kitchen','waiter') NOT NULL DEFAULT 'manager'");
        $has = $pdo->query("SELECT COUNT(*) FROM admin WHERE role = 'waiter'")->fetchColumn();
        if (!$has) $pdo->prepare("INSERT IGNORE INTO admin (name, username, password, role) VALUES ('Waiter 1', 'waiter1', ?, 'waiter')")->execute([password_hash('waiter123', PASSWORD_DEFAULT)]);
        setting_save($pdo, 'schema_v5', '1');
    } catch (Throwable $e) { error_log('ensure_v5_schema: ' . $e->getMessage()); }
}

function activity_device(): string {
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') return 'unknown';
    if (preg_match('/ipad|tablet/', $ua)) return 'tablet';
    if (preg_match('/mobile|android|iphone/', $ua)) return 'phone';
    return 'computer';
}

/** actions the browser may report by itself (everything else is logged by the server only) */
function activity_client_actions(): array {
    return ['add_to_cart', 'remove_from_cart', 'cart_cleared', 'filter_menu', 'search_voice', 'share', 'theme_change', 'language_change', 'table_scan', 'checkout_click'];
}

/**
 * Write one line to the customer activity log. Never throws and never blocks the page.
 * $action: short code (login, add_to_cart, order_placed, payment_success ...); $detail: human sentence; $ref: order code etc.
 */
function log_activity(PDO $pdo, string $action, string $detail = '', ?string $ref = null, ?int $customerId = null, ?string $name = null): void {
    if (PHP_SAPI === 'cli' && empty($GLOBALS['__log_in_cli'])) return;
    try {
        ensure_v4_schema($pdo);
        $cid = $customerId ?? (isset($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : null);
        $nm  = $name;
        if ($nm === null && $cid) {
            if ($customerId === null || (int) ($_SESSION['customer_id'] ?? 0) === $cid) $nm = $_SESSION['user_name'] ?? null;
            if ($nm === null) { $q = $pdo->prepare("SELECT name FROM customers WHERE id = ?"); $q->execute([$cid]); $nm = $q->fetchColumn() ?: null; }
        }
        $sid = session_id() !== '' ? substr(md5(session_id()), 0, 12) : null;
        $page = mb_substr((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), 0, 160);
        $pdo->prepare("INSERT INTO customer_activity (customer_id, customer_name, session_key, action, detail, page, ref_code, ip, device) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$cid ?: null, $nm ? mb_substr($nm, 0, 100) : null, $sid, mb_substr($action, 0, 40), mb_substr(strip_tags($detail), 0, 250), $page, $ref ? mb_substr($ref, 0, 40) : null, client_ip(), activity_device()]);
        if (random_int(1, 200) === 1) $pdo->exec("DELETE FROM customer_activity WHERE created_at < (NOW() - INTERVAL 120 DAY)");
    } catch (Throwable $e) { error_log('log_activity: ' . $e->getMessage()); }
}

/** page views: at most one line per page per 20 seconds per browser, so refresh-spam does not flood the log */
function log_page_view(PDO $pdo, string $title): void {
    $key = 'pv:' . md5((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if (!empty($_SESSION['__pv'][$key]) && time() - $_SESSION['__pv'][$key] < 20) return;
    $_SESSION['__pv'] = array_slice(($_SESSION['__pv'] ?? []) + [$key => time()], -30, 30, true); $_SESSION['__pv'][$key] = time();
    log_activity($pdo, 'page_view', 'Opened ' . $title);
}

/** nice label + colour + icon for the admin screen */
function activity_meta(string $a): array {
    static $m = [
        'login' => ['Logged in', '🔓', '#22c55e'], 'login_failed' => ['Wrong password', '⚠️', '#ef4444'], 'logout' => ['Logged out', '🚪', '#94a3b8'], 'register' => ['Registered', '🆕', '#06b6d4'],
        'page_view' => ['Viewed page', '👁️', '#64748b'], 'view_item' => ['Viewed dish', '🍽️', '#8b5cf6'], 'search' => ['Searched', '🔎', '#8b5cf6'], 'filter_menu' => ['Filtered menu', '🎛️', '#8b5cf6'],
        'add_to_cart' => ['Added to cart', '🛒', '#f59e0b'], 'remove_from_cart' => ['Removed from cart', '➖', '#f59e0b'], 'cart_cleared' => ['Cleared cart', '🗑️', '#f59e0b'], 'checkout_click' => ['Went to checkout', '🧾', '#f59e0b'],
        'coupon_applied' => ['Applied coupon', '🏷️', '#ec4899'], 'order_placed' => ['Placed order', '🧾', '#a855f7'], 'order_cancelled' => ['Cancelled order', '✖️', '#ef4444'], 'reorder' => ['Order again', '🔁', '#a855f7'],
        'payment_started' => ['Opened payment page', '💳', '#3b82f6'], 'payment_method' => ['Chose payment method', '👆', '#3b82f6'], 'payment_submitted' => ['Sent UPI reference', '⏳', '#3b82f6'],
        'payment_success' => ['Payment successful', '✅', '#22c55e'], 'payment_failed' => ['Payment failed', '❌', '#ef4444'], 'payment_cash' => ['Will pay at counter', '💵', '#f59e0b'], 'payment_cancelled' => ['Left payment page', '↩️', '#94a3b8'],
        'favourite' => ['Favourite', '❤️', '#ec4899'], 'review' => ['Wrote a review', '⭐', '#eab308'], 'feedback' => ['Sent feedback', '💬', '#eab308'], 'reservation' => ['Booked a table', '📅', '#06b6d4'],
        'service_request' => ['Called staff', '🛎️', '#f97316'], 'profile_update' => ['Updated profile', '👤', '#64748b'], 'password_change' => ['Changed password', '🔑', '#64748b'], 'password_reset' => ['Password reset', '🔑', '#64748b'],
        'data_export' => ['Downloaded own data', '⬇️', '#64748b'], 'account_deleted' => ['Deleted account', '🗑️', '#ef4444'], 'invoice_view' => ['Opened invoice', '🧾', '#64748b'],
        'share' => ['Shared', '📤', '#64748b'], 'table_claimed' => ['Took a table', '🪑', '#06b6d4'], 'table_joined' => ['Joined a table (PIN)', '👥', '#06b6d4'], 'suggestion_added' => ['Added a suggestion', '✨', '#f59e0b'], 'theme_change' => ['Changed theme', '🎨', '#64748b'], 'language_change' => ['Changed language', '🌐', '#64748b'], 'table_scan' => ['Scanned table QR', '📷', '#06b6d4'], 'search_voice' => ['Voice search', '🎤', '#8b5cf6'],
    ];
    return $m[$a] ?? [ucfirst(str_replace('_', ' ', $a)), '•', '#94a3b8'];
}

