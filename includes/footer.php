<?php
$footerCats = [];
if (isset($pdo)) {
    try { $footerCats = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order")->fetchAll(); }
    catch (PDOException $e) { $footerCats = []; }
}
$fbase = $basePath ?? '..';
?>
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-col footer-brand">
            <a href="<?= $fbase ?>/customer/dashboard.php" class="brand">
                <span class="brand-mark logo-slot" aria-label="Smart Menu logo"><img src="<?= $basePath ?>/assets/images/logo.svg" alt="Smart Menu logo" width="40" height="40"></span>
                <span>Smart<em>Menu</em></span>
            </a>
            <p style="color:var(--text-faint);font-size:0.82rem;margin-top:10px;max-width:240px;">Fresh, made-to-order dishes from five cuisines, on your screen.</p>
            <div class="footer-social">
                <a href="#" title="Facebook" aria-label="Facebook">📘</a>
                <a href="#" title="Instagram" aria-label="Instagram">📷</a>
                <a href="#" title="Twitter / X" aria-label="Twitter">🐦</a>
                <a href="#" title="WhatsApp" aria-label="WhatsApp">💬</a>
            </div>
        </div>

        <div class="footer-col">
            <h4>Quick Links</h4>
            <a href="<?= $fbase ?>/customer/dashboard.php">Home</a>
            <a href="<?= $fbase ?>/customer/menu.php">Menu</a>
            <a href="<?= $fbase ?>/customer/offers.php">Offers</a>
            <a href="<?= $fbase ?>/customer/about.php">About</a>
            <a href="<?= $fbase ?>/customer/contact.php">Contact</a>
            <a href="<?= $fbase ?>/admin/login.php">🔐 Admin panel</a>
        </div>

        <div class="footer-col">
            <h4>Cuisines</h4>
            <?php foreach ($footerCats as $c): ?>
            <a href="<?= $fbase ?>/customer/menu.php?category_id=<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="footer-col">
            <h4>Contact</h4>
            <?php if (isset($pdo)): $fAddr = setting($pdo, 'address', ''); $fPhone = setting($pdo, 'phone', ''); $fMail = setting($pdo, 'email', ''); $fO = setting($pdo, 'open_time', '10:00'); $fC = setting($pdo, 'close_time', '23:00'); ?>
            <?php if ($fAddr): ?><p>📍 <?= e($fAddr) ?></p><?php endif; ?>
            <?php if ($fPhone): ?><p>📞 <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $fPhone)) ?>"><?= e($fPhone) ?></a></p><?php endif; ?>
            <?php if ($fMail): ?><p>✉️ <a href="mailto:<?= e($fMail) ?>"><?= e($fMail) ?></a></p><?php endif; ?>
            <p>🕒 <?= e(date('g:i A', strtotime($fO))) ?> – <?= e(date('g:i A', strtotime($fC))) ?></p>
            <?php endif; ?>
        </div>

        <div class="footer-col">
            <h4>More</h4>
            <a href="<?= $fbase ?>/customer/policies.php#privacy">Privacy Policy</a>
            <a href="<?= $fbase ?>/customer/policies.php#terms">Terms of Service</a>
            <a href="<?= $fbase ?>/customer/policies.php#refund">Refund Policy</a>
            <a href="<?= $fbase ?>/customer/contact.php#feedback">Feedback / Rate Us</a>
        </div>
    </div>

    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> Smart Menu | Rights Reserved</p>
    </div>
</footer>

<?php $__tbl = (int) ($_SESSION['table_no'] ?? 0); ?>
<nav class="bottom-nav" id="bottom-nav" aria-label="Quick navigation">
    <a href="<?= $fbase ?>/customer/dashboard.php" data-bn="dashboard"><span>🏠</span><small data-i18n="home">Home</small></a>
    <a href="<?= $fbase ?>/customer/menu.php" data-bn="menu"><span>🍽️</span><small data-i18n="menu">Menu</small></a>
    <a href="<?= $fbase ?>/customer/cart.php" data-bn="cart"><span>🛒</span><small>Cart</small><i class="bn-badge" id="bn-badge"></i></a>
    <a href="<?= $fbase ?>/customer/track.php" data-bn="track"><span>📍</span><small data-i18n="track">Track</small></a>
    <a href="<?= $fbase ?>/customer/profile.php" data-bn="profile"><span>👤</span><small>Me</small></a>
</nav>
<button type="button" class="to-top" id="to-top" aria-label="Back to top">↑</button>
<?php if ($__tbl): ?><button type="button" class="assist-fab" id="assist-fab" aria-label="Call the waiter">🛎️<span data-i18n="call_waiter">Call waiter</span></button><?php endif; ?>
<script>window.SM = { loggedIn: <?= !empty($_SESSION['customer_id']) ? 'true' : 'false' ?>, userId: <?= (int) ($_SESSION['customer_id'] ?? 0) ?>, table: <?= $__tbl ?>, base: <?= json_encode($fbase) ?> };</script>
<script src="<?= $fbase ?>/assets/js/app.js"></script>
<script src="<?= $fbase ?>/assets/js/cart.js"></script>
<script src="<?= $fbase ?>/assets/js/v3.js" defer></script>
<script src="<?= $fbase ?>/assets/js/suggest.js" defer></script>
</body>
</html>
