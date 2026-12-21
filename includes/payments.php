<?php
/**
 * includes/payments.php — one place that decides what "paid", "failed" and "waiting" mean.
 * Payment states of an order (orders.payment_status):
 *   unpaid     nothing paid yet (or the customer chose "pay at the counter")
 *   verifying  customer sent a UPI reference, the restaurant must confirm it
 *   paid       money received (online, or confirmed by staff)
 *   failed     last attempt failed / was rejected; customer can try again
 *   refunded   a paid order was cancelled; money must go back
 */
function order_is_mine(array $o): bool {
    return isset($_SESSION['my_orders'][$o['order_code']]) || (!empty($_SESSION['customer_id']) && (int) $_SESSION['customer_id'] === (int) $o['customer_id']);
}
function payment_row(PDO $pdo, int $orderId): array {
    $s = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1"); $s->execute([$orderId]);
    return $s->fetch() ?: [];
}
function pay_needed(string $ps): bool { return in_array($ps, ['unpaid', 'failed'], true); }
function method_label(string $m): string { return ['upi' => 'UPI', 'card' => 'Card', 'cash' => 'Cash'][$m] ?? strtoupper($m); }

/** big plain-language line for customers: [icon, headline, detail, colour] */
function pay_human(array $o, array $p = []): array {
    $m = method_label((string) ($o['payment_method'] ?? ''));
    switch ($o['payment_status']) {
        case 'paid':      return ['✅', 'Payment done', "Paid by $m" . (!empty($p['paid_at']) ? ' on ' . date('d M, h:i A', strtotime($p['paid_at'])) : ''), '#22c55e'];
        case 'verifying': return ['⏳', 'Payment being verified', 'We received your UPI reference. The restaurant is confirming it.', '#3b82f6'];
        case 'failed':    return ['❌', 'Payment not completed', ($p['failure_reason'] ?? '') !== '' ? $p['failure_reason'] : 'The last attempt did not go through. Please try again.', '#ef4444'];
        case 'refunded':  return ['↩️', 'Refunded', 'The payment was marked for refund.', '#a855f7'];
        default:          return ['💳', ($o['payment_method'] ?? '') === 'cash' ? 'Pay at the counter' : 'Payment pending', ($o['payment_method'] ?? '') === 'cash' ? 'Show your order code at the counter and pay by cash or card.' : 'Complete the payment to confirm your order.', '#f59e0b'];
    }
}

function luhn_ok(string $n): bool {
    $s = 0; $alt = false;
    for ($i = strlen($n) - 1; $i >= 0; $i--) { $d = (int) $n[$i]; if ($alt) { $d *= 2; if ($d > 9) $d -= 9; } $s += $d; $alt = !$alt; }
    return strlen($n) >= 12 && $s % 10 === 0;
}
function card_brand(string $n): string {
    if (preg_match('/^4/', $n)) return 'Visa';
    if (preg_match('/^(5[1-5]|2[2-7])/', $n)) return 'Mastercard';
    if (preg_match('/^(60|65|81|82|508)/', $n)) return 'RuPay';
    if (preg_match('/^3[47]/', $n)) return 'Amex';
    return 'Card';
}

/** Record a successful payment. Safe to call twice. Auto-confirms a fresh order. */
function payment_mark_paid(PDO $pdo, array $o, string $method, ?string $ref, string $by, string $note = '', array $card = []): bool {
    $cur = $pdo->prepare("SELECT payment_status FROM orders WHERE id = ?"); $cur->execute([$o['id']]);
    $ps = $cur->fetchColumn();
    if ($ps === 'paid' || $ps === 'refunded' || $ps === false) return false;
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE payments SET method=?, status='paid', txn_ref=COALESCE(?, txn_ref), paid_at=NOW(), failure_reason=NULL, card_last4=COALESCE(?, card_last4), card_brand=COALESCE(?, card_brand), attempts=attempts+1, updated_at=NOW() WHERE order_id=?")
            ->execute([$method, $ref, $card['last4'] ?? null, $card['brand'] ?? null, $o['id']]);
        $pdo->prepare("UPDATE orders SET payment_method=?, payment_status='paid', updated_at=NOW() WHERE id=?")->execute([$method, $o['id']]);
        $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?,?,?,?)")
            ->execute([$o['id'], $o['status'], mb_substr('Payment received (' . method_label($method) . ')' . ($note ? ' - ' . $note : ''), 0, 160), $by]);
        $pdo->commit();
    } catch (PDOException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('payment_mark_paid: ' . $e->getMessage()); return false; }
    if ($o['status'] === 'placed') order_set_status($pdo, (int) $o['id'], 'confirmed', 'system', 'Payment received - order confirmed automatically');
    log_activity($pdo, 'payment_success', 'Payment of ₹' . number_format((float) $o['total_amount'], 2) . ' done by ' . method_label($method) . ($by !== 'customer' && $by !== 'system' ? ' (confirmed by staff)' : ''), $o['order_code'], (int) $o['customer_id'] ?: null);
    return true;
}

/** Record a failed / rejected payment attempt. The order stays open so the customer can retry. */
function payment_mark_failed(PDO $pdo, array $o, string $reason, string $by, ?string $method = null, array $card = []): void {
    $cur = $pdo->prepare("SELECT payment_status FROM orders WHERE id = ?"); $cur->execute([$o['id']]);
    if (in_array($cur->fetchColumn(), ['paid', 'refunded'], true)) return;
    $pdo->prepare("UPDATE payments SET status='failed', failure_reason=?, txn_ref=NULL, method=COALESCE(?, method), card_last4=COALESCE(?, card_last4), card_brand=COALESCE(?, card_brand), attempts=attempts+1, updated_at=NOW() WHERE order_id=?")
        ->execute([mb_substr($reason, 0, 120), $method, $card['last4'] ?? null, $card['brand'] ?? null, $o['id']]);
    $pdo->prepare("UPDATE orders SET payment_status='failed', updated_at=NOW() WHERE id=?")->execute([$o['id']]);
    $pdo->prepare("INSERT INTO order_status_log (order_id, status, note, changed_by) VALUES (?,?,?,?)")->execute([$o['id'], $o['status'], mb_substr('Payment failed: ' . $reason, 0, 160), $by]);
    log_activity($pdo, 'payment_failed', 'Payment failed: ' . $reason, $o['order_code'], (int) $o['customer_id'] ?: null);
}
