<?php
/**
 * includes/auth_optional.php
 * For PUBLIC pages (browse menu, categories, offers, details, search).
 * Guests are allowed; a stale session (account deleted) is silently cleared.
 * Provides $customerId (0 for guests) and $isGuest.
 */
$customerId = (int) ($_SESSION['customer_id'] ?? 0);
if ($customerId && isset($pdo)) {
    try {
        $__chk = $pdo->prepare("SELECT id FROM customers WHERE id = ?");
        $__chk->execute([$customerId]);
        if (!$__chk->fetchColumn()) { $_SESSION = []; $customerId = 0; }
    } catch (PDOException $e) { }
}
$isGuest = ($customerId === 0);
