<?php
/**
 * includes/navbar.php — v2 header on every customer page: info bar + glass navigation.
 * Expects $basePath and (optionally) $activePage in scope.
 */
$activePage = $activePage ?? '';
if (isset($pdo)) log_page_view($pdo, (string) ($pageTitle ?? 'page'));
$navName = $_SESSION['user_name'] ?? '';
$navCats = []; $navRn = 'Smart Menu'; $navOpen = null; $navPromo = null; $navPhone = '';
if (isset($pdo)) {
    try {
        $navCats = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order")->fetchAll();
        $navRn = setting($pdo, 'restaurant_name', 'Smart Menu'); $navPhone = setting($pdo, 'phone', '');
        $navO = setting($pdo, 'open_time', '10:00'); $navC = setting($pdo, 'close_time', '23:00'); $navNow = date('H:i');
        $navOpen = (setting($pdo, 'accepting_orders', '1') === '1') && ($navO <= $navC ? ($navNow >= $navO && $navNow <= $navC) : ($navNow >= $navO || $navNow <= $navC));
        $navHours = date('g:i A', strtotime($navO)) . ' – ' . date('g:i A', strtotime($navC));
        $navPromo = $pdo->query("SELECT title, coupon_code, discount_percent FROM offers WHERE status = 1 AND coupon_code IS NOT NULL AND (valid_to IS NULL OR valid_to >= CURDATE()) ORDER BY discount_percent DESC LIMIT 1")->fetch() ?: null;
    } catch (PDOException $e) { $navCats = []; }
}
$vegOnly = (($_COOKIE['sm_veg_only'] ?? '') === '1');
$navParts = explode(' ', $navRn, 2);
$navAnn = isset($pdo) ? trim((string) setting($pdo, 'announcement', '')) : '';
?>
<?php if ($navAnn !== ''): ?>
<div class="announce-bar" id="announce-bar" role="status"><span>📢 <?= e($navAnn) ?></span><button type="button" id="announce-close" aria-label="Dismiss">✕</button></div>
<?php endif; ?>
<div class="topbar">
    <div class="topbar-in">
        <span class="tb-item"><?php if ($navOpen !== null): ?><i class="dot <?= $navOpen ? 'on' : 'off' ?>"></i><?= $navOpen ? 'Open now' : 'Closed' ?> · <?= e($navHours ?? '') ?><?php endif; ?></span>
        <?php if ($navPromo): ?><span class="tb-promo">🎉 <?= e(rtrim(rtrim($navPromo['discount_percent'], '0'), '.')) ?>% off with code <b><?= e($navPromo['coupon_code']) ?></b></span><?php endif; ?>
        <span class="tb-right">
            <?php if ($navPhone): ?><span class="tb-item tb-phone">📞 <?= e($navPhone) ?></span><?php endif; ?>
            <?php if (!empty($_SESSION['table_no'])): ?>
                <a href="<?= $basePath ?>/customer/table.php" class="table-chip" title="Your table (detected from QR)">🪑 <?= htmlspecialchars($_SESSION['table_label'] ?? ('Table ' . (int) $_SESSION['table_no'])) ?></a>
            <?php else: ?>
                <a href="<?= $basePath ?>/customer/table.php" class="tb-link">📷 <span data-i18n="scan_qr">Scan table QR</span></a>
            <?php endif; ?>
            <select id="lang-switch" class="lang-switch" aria-label="Language" title="Language">
                <option value="en">EN</option><option value="hi">हिं</option><option value="gu">ગુ</option>
            </select>
            <button type="button" class="a11y-toggle" id="a11y-toggle" title="Accessibility: text size, motion, contrast" aria-label="Accessibility options">Aa</button>
            <button type="button" class="theme-toggle" id="theme-toggle" title="Switch light/dark theme">🌙</button>
            <button type="button" class="sound-toggle" id="sound-toggle" title="Sound on/off">🔊</button>
        </span>
    </div>
</div>
<nav class="navbar nav2">
    <div class="nav-inner">
        <a href="<?= $basePath ?>/customer/dashboard.php" class="brand">
            <span class="brand-mark logo-slot" aria-label="Smart Menu logo"><img src="<?= $basePath ?>/assets/images/logo.svg" alt="Smart Menu logo" width="40" height="40"></span>
            <span><?= e($navParts[0]) ?><em><?= e($navParts[1] ?? '') ?></em></span>
        </a>

        <button type="button" class="nav-burger" id="nav-burger" aria-label="Menu">☰</button>

        <div class="nav-links nav-pill" id="nav-links">
            <a href="<?= $basePath ?>/customer/dashboard.php" class="<?= $activePage == 'dashboard' ? 'active' : '' ?>">🏠 <span data-i18n="home">Home</span></a>
            <a href="<?= $basePath ?>/customer/menu.php" class="<?= $activePage == 'menu' ? 'active' : '' ?>">🍽️ <span data-i18n="menu">Menu</span></a>
            <div class="nav-dropdown">
                <button type="button" class="nav-drop-btn <?= $activePage == 'categories' ? 'active' : '' ?>">🌍 <span data-i18n="cuisines">Cuisines</span> ▾</button>
                <div class="nav-drop-panel">
                    <a href="<?= $basePath ?>/customer/categories.php"><span data-i18n="all_cuisines">All cuisines</span></a>
                    <?php foreach ($navCats as $navCat): ?><a href="<?= $basePath ?>/customer/menu.php?category_id=<?= $navCat['id'] ?>"><?= htmlspecialchars($navCat['name']) ?></a><?php endforeach; ?>
                </div>
            </div>
            <a href="<?= $basePath ?>/customer/offers.php" class="<?= $activePage == 'offers' ? 'active' : '' ?>">🏷️ <span data-i18n="offers">Offers</span></a>
            <a href="<?= $basePath ?>/customer/track.php" class="<?= $activePage == 'track' ? 'active' : '' ?>">📍 <span data-i18n="track">Track order</span></a>
            <div class="nav-dropdown">
                <button type="button" class="nav-drop-btn"><span data-i18n="more">More</span> ▾</button>
                <div class="nav-drop-panel">
                    <a href="<?= $basePath ?>/customer/reserve.php">📅 <span data-i18n="reserve">Book a table</span></a>
                    <a href="<?= $basePath ?>/customer/about.php"><span data-i18n="about">About us</span></a>
                    <a href="<?= $basePath ?>/customer/contact.php"><span data-i18n="contact">Contact</span></a>
                    <a href="<?= $basePath ?>/customer/policies.php"><span data-i18n="policies">Policies</span></a>
                    <a href="<?= $basePath ?>/customer/table.php">Table &amp; QR</a>
                </div>
            </div>
        </div>

        <div class="nav-actions">
            <form class="nav-search" action="<?= $basePath ?>/customer/search.php" method="GET">
                <input type="text" name="q" placeholder="Search dishes…" data-i18n-ph="search_ph" autocomplete="off"><button type="submit">🔍</button>
            </form>
            <button type="button" class="veg-toggle <?= $vegOnly ? 'active' : '' ?>" id="veg-toggle" title="Show vegetarian dishes only">🌱 Veg</button>
            <a href="<?= $basePath ?>/customer/cart.php" class="nav-cart <?= $activePage == 'cart' ? 'active' : '' ?>" title="Cart">🛒<span class="cart-badge" id="cart-badge"></span></a>
            <?php if (!empty($_SESSION['customer_id'])): ?>
            <div class="nav-dropdown nav-user">
                <button type="button" class="nav-avatar nav-drop-btn"><span><?= htmlspecialchars($navName !== '' ? strtoupper($navName[0]) : 'U') ?></span></button>
                <div class="nav-drop-panel right">
                    <div class="nav-hello">Hi, <?= e($navName) ?></div>
                    <a href="<?= $basePath ?>/customer/profile.php">👤 <span data-i18n="profile">My profile</span></a>
                    <a href="<?= $basePath ?>/customer/orders.php">🧾 <span data-i18n="orders">My orders</span></a>
                    <a href="<?= $basePath ?>/customer/favourites.php">❤️ <span data-i18n="favs">Favourites</span></a>
                    <a href="<?= $basePath ?>/customer/profile.php#loyalty">⭐ <span data-i18n="loyalty">Loyalty &amp; referrals</span></a>
                    <a href="<?= $basePath ?>/customer/reserve.php">📅 <span data-i18n="reserve">Book a table</span></a>
                    <a href="<?= $basePath ?>/auth/logout.php">🚪 <span data-i18n="logout">Logout</span></a>
                </div>
            </div>
            <?php else: ?>
            <a href="<?= $basePath ?>/auth/login.php?next=<?= urlencode($_SERVER['REQUEST_URI'] ?? '') ?>" class="btn btn-outline btn-sm"><span data-i18n="login">Login</span></a>
            <a href="<?= $basePath ?>/auth/register.php" class="btn btn-primary btn-sm"><span data-i18n="register">Register</span></a>
            <?php endif; ?>
        </div>
    </div>
</nav>
<script>
(function () { var b = document.getElementById('nav-burger'), l = document.getElementById('nav-links'); if (b) b.addEventListener('click', function () { l.classList.toggle('open'); }); })();
(function () { document.querySelectorAll('.nav-dropdown > button').forEach(function (b) { b.addEventListener('click', function (e) { e.stopPropagation(); var d = b.parentElement, on = d.classList.contains('open'); document.querySelectorAll('.nav-dropdown.open').forEach(function (x) { x.classList.remove('open'); }); if (!on) d.classList.add('open'); }); }); document.addEventListener('click', function () { document.querySelectorAll('.nav-dropdown.open').forEach(function (x) { x.classList.remove('open'); }); }); })();
(function () {
    var t = document.getElementById('theme-toggle');
    if (!t) return;
    function paint() { var l = document.documentElement.getAttribute('data-theme') === 'light'; t.textContent = l ? '☀️' : '🌙'; t.title = l ? 'White theme on - click for Black' : 'Black theme on - click for White'; }
    paint();
    t.addEventListener('click', function () {
        var light = document.documentElement.getAttribute('data-theme') === 'light';
        if (light) { document.documentElement.removeAttribute('data-theme'); localStorage.setItem('smartmenu_theme', 'dark'); }
        else { document.documentElement.setAttribute('data-theme', 'light'); localStorage.setItem('smartmenu_theme', 'light'); }
        paint();
    });
})();
(function () {
    var b = document.getElementById('veg-toggle');
    if (!b) return;
    b.addEventListener('click', function () {
        var on = !b.classList.contains('active');
        document.cookie = 'sm_veg_only=' + (on ? '1' : '0') + ';path=/;max-age=' + (60 * 60 * 24 * 180);
        b.classList.toggle('active', on);
        var vegBox = document.querySelector('input[name="food_type"][value="veg"]');
        if (vegBox) { vegBox.checked = on; vegBox.dispatchEvent(new Event('change', { bubbles: true })); }
    });
})();
</script>
