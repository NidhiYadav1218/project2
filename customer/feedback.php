<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";
$code = trim($_GET['code'] ?? $_POST['code'] ?? '');
$st = $pdo->prepare("SELECT * FROM orders WHERE order_code = ? AND customer_id = ?"); $st->execute([$code, $_SESSION['customer_id']]);
$o = $st->fetch();
$done = false; $err = '';
if ($o && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
    $comment = mb_substr(trim(strip_tags($_POST['comment'] ?? '')), 0, 500);
    try {
        $pdo->prepare("INSERT INTO feedback (customer_id, order_id, rating, comment) VALUES (?,?,?,?)")->execute([$_SESSION['customer_id'], $o['id'], $rating, $comment ?: null]);
        $pdo->prepare("UPDATE customers SET loyalty_points = loyalty_points + 10 WHERE id = ?")->execute([$_SESSION['customer_id']]);
        $done = true;
        log_activity($pdo, 'feedback', 'Rated the meal ' . $rating . '/5' . ($comment ? ' — "' . mb_substr($comment, 0, 80) . '"' : ''), $code);
    } catch (PDOException $e) { $err = 'You have already reviewed this order.'; }
}
$pageTitle = "Rate your meal"; $basePath = ".."; $activePage = "orders";
include "../includes/header.php"; include "../includes/navbar.php";
?>
<div class="container page-body" style="max-width:560px;">
<?php if (!$o): ?>
    <div class="empty-state glass"><div class="emoji">🔍</div><p>Order not found.</p><a class="btn btn-primary" href="orders.php">My orders</a></div>
<?php elseif ($done): ?>
    <div class="card glass-strong" style="text-align:center;"><div style="font-size:3rem">💜</div><h2>Thank you!</h2><p class="muted" style="margin:8px 0 16px;">Your feedback helps us improve. You earned <b>10 bonus loyalty points</b>.</p><a class="btn btn-primary" href="dashboard.php">Back to home</a></div>
<?php else: ?>
    <div class="card glass-strong">
        <h2 style="margin-bottom:4px;">How was your meal?</h2><p class="muted" style="margin-bottom:16px;">Order <?= e($code) ?></p>
        <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($code) ?>">
            <div class="stars" id="stars"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="s<?= $i ?>" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>><label for="s<?= $i ?>">★</label><?php endfor; ?></div>
            <textarea name="comment" class="glass-input" rows="4" maxlength="500" placeholder="Tell us what you loved (or what we can fix)…" style="margin:14px 0;"></textarea>
            <button class="btn btn-primary" style="width:100%;">Submit feedback</button>
        </form>
    </div>
<?php endif; ?>
</div>
<?php include "../includes/footer.php"; ?>
