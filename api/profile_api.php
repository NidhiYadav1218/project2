<?php
require_once "../config/database.php";
header('Content-Type: application/json');

if (empty($_SESSION['customer_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$customerId = $_SESSION['customer_id'];

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: $_POST;
$action = $body['action'] ?? '';

switch ($action) {

    case 'get_stats':
        $customer = $pdo->prepare("SELECT loyalty_points FROM customers WHERE id = ?");
        $customer->execute([$customerId]);
        $stats = $customer->fetch();

        $favCount = $pdo->prepare("SELECT COUNT(*) AS c FROM favorites WHERE customer_id = ?");
        $favCount->execute([$customerId]);

        $orderStats = $pdo->prepare("
            SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount),0) AS total_spent
            FROM orders WHERE customer_id = ?
        ");
        $orderStats->execute([$customerId]);
        $orderRow = $orderStats->fetch();

        echo json_encode([
            'success' => true,
            'loyalty_points' => (int) ($stats['loyalty_points'] ?? 0),
            'total_spent' => (float) $orderRow['total_spent'],
            'favorites' => (int) $favCount->fetch()['c'],
            'orders' => (int) $orderRow['order_count'],
        ]);
        break;

    case 'update_profile':
        $name = trim($body['name'] ?? '');
        $mobile = trim($body['mobile'] ?? '');

        $mobile = norm_mobile($mobile);
        if (!valid_name($name)) { echo json_encode(['success' => false, 'message' => 'Please enter your name (2–60 characters).']); break; }
        if (!valid_mobile($mobile)) { echo json_encode(['success' => false, 'message' => 'Please enter a valid 10-digit Indian mobile number.']); break; }
        $dup = $pdo->prepare("SELECT id FROM customers WHERE mobile = ? AND id <> ?"); $dup->execute([$mobile, $customerId]);
        if ($dup->fetch()) { echo json_encode(['success' => false, 'message' => 'That mobile number is already used by another account.']); break; }

        $pdo->prepare("UPDATE customers SET name = ?, mobile = ? WHERE id = ?")
            ->execute([$name, $mobile, $customerId]);
        $_SESSION['user_name'] = $name;

        log_activity($pdo, 'profile_update', 'Changed name/mobile');
        echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
        break;

    case 'change_password':
        $current = $body['current_password'] ?? '';
        $new = $body['new_password'] ?? '';

        if (!rate_allow($pdo, 'chpw:' . $customerId, 8, 900)) { echo json_encode(['success' => false, 'message' => 'Too many tries. Please wait 15 minutes.']); break; }
        $stmt = $pdo->prepare("SELECT password FROM customers WHERE id = ?");
        $stmt->execute([$customerId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($current, $row['password'])) {
            echo json_encode(['success' => false, 'message' => 'Current password is incorrect']);
            break;
        }
        if ($pwProblem = password_problem($new)) {
            echo json_encode(['success' => false, 'message' => $pwProblem]);
            break;
        }

        $hash = password_hash($new, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE customers SET password = ? WHERE id = ?")->execute([$hash, $customerId]);

        log_activity($pdo, 'password_change', 'Changed password');
        echo json_encode(['success' => true, 'message' => 'Password changed successfully']);
        break;

    case 'toggle_favorite':
        $menuItemId = (int) ($body['menu_item_id'] ?? 0);

        $check = $pdo->prepare("SELECT id FROM favorites WHERE customer_id = ? AND menu_item_id = ?");
        $check->execute([$customerId, $menuItemId]);
        $existing = $check->fetch();

        if ($existing) {
            $pdo->prepare("DELETE FROM favorites WHERE id = ?")->execute([$existing['id']]);
            echo json_encode(['success' => true, 'is_favorite' => false]);
        } else {
            $pdo->prepare("INSERT INTO favorites (customer_id, menu_item_id) VALUES (?, ?)")
                ->execute([$customerId, $menuItemId]);
            log_activity($pdo, 'favourite', 'Added dish #' . $menuItemId . ' to favourites');
            echo json_encode(['success' => true, 'is_favorite' => true]);
        }
        break;

    case 'sync_favorites':
        $ids = array_unique(array_map('intval', (array) ($body['ids'] ?? [])));
        $ins = $pdo->prepare("INSERT IGNORE INTO favorites (customer_id, menu_item_id)
                              SELECT ?, id FROM menu_items WHERE id = ?");
        foreach (array_slice($ids, 0, 200) as $mid) { $ins->execute([$customerId, $mid]); }
        echo json_encode(['success' => true]);
        break;

    case 'delete_account':
        // needs the password (a stray request must never be able to delete an account) and no active order
        if (!rate_allow($pdo, 'delacct:' . $customerId, 6, 900)) { echo json_encode(['success' => false, 'message' => 'Too many tries. Please wait 15 minutes.']); break; }
        $h = $pdo->prepare("SELECT password FROM customers WHERE id = ?"); $h->execute([$customerId]);
        if (!password_verify((string) ($body['password'] ?? ''), (string) $h->fetchColumn())) { echo json_encode(['success' => false, 'message' => 'Password is not correct.']); break; }
        $open = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status NOT IN ('completed','cancelled')"); $open->execute([$customerId]);
        if ($open->fetchColumn() > 0) { echo json_encode(['success' => false, 'message' => 'You still have an active order. Please wait until it is completed.']); break; }
        delete_customer_account($pdo, (int) $customerId);
        session_unset();
        session_destroy();
        echo json_encode(['success' => true, 'message' => 'Account deleted']);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
}
