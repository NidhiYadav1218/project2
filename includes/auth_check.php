<?php
/**
 * includes/auth_check.php
 * Include at the top of any customer/*.php page to require login.
 * Also logs out stale sessions (e.g. account no longer exists after the DB was reset).
 */

if (empty($_SESSION['customer_id'])) {
    header("Location: ../auth/login.php?next=" . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    exit;
}

if (isset($pdo)) {
    try {
        $__chk = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
        $__chk->execute([$_SESSION['customer_id']]);
        if (!$__chk->fetchColumn()) {
            $_SESSION = [];
            session_destroy();
            header("Location: ../auth/login.php");
            exit;
        }
    } catch (PDOException $e) { /* ignore; page will handle DB errors */ }
}
