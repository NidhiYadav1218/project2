<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
require_once "../includes/_food_icons.php";

$userName = $_SESSION['user_name'] ?? '';

$popular = $pdo->query("
    SELECT m.*, c.name AS category_name FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE m.is_special = 1 AND m.stock_status = 'in_stock' AND c.status = 'active'
      AND m.id = (SELECT MIN(d.id) FROM menu_items d WHERE d.category_id = m.category_id AND d.name = m.name)
    ORDER BY m.popularity DESC LIMIT 4
")->fetchAll();

// "Recommended" must not repeat the dishes already shown under "Popular"
$popularIds = array_map('intval', array_column($popular, 'id'));
$skipPopular = $popularIds ? "AND m.id NOT IN (" . implode(',', $popularIds) . ")" : "";

$recommended = $pdo->query("
    SELECT m.*, c.name AS category_name FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE m.stock_status = 'in_stock' AND c.status = 'active'
      $skipPopular
      AND m.id = (SELECT MIN(d.id) FROM menu_items d WHERE d.category_id = m.category_id AND d.name = m.name)
    ORDER BY m.popularity DESC LIMIT 4
")->fetchAll();

// Dish of the day: one chef's pick that changes every day (same all day, same for everyone)
$dod = $pdo->query("SELECT m.id, m.name, m.price, m.description, m.is_chef_recommend, (SELECT image_path FROM menu_item_media x WHERE x.menu_item_id = m.id ORDER BY x.sort_order LIMIT 1) AS photo
    FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status = 'active' AND m.stock_status = 'in_stock'
    ORDER BY m.is_chef_recommend DESC, MD5(CONCAT(m.id, CURDATE())) LIMIT 1")->fetch();
$surpriseId = (int) $pdo->query("SELECT m.id FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status = 'active' AND m.stock_status = 'in_stock' ORDER BY RAND() LIMIT 1")->fetchColumn();
$categories = $pdo->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name LIMIT 8")->fetchAll();

$todaySpecial = $pdo->query("SELECT * FROM offers WHERE offer_type = 'today' AND status = 1 LIMIT 1")->fetch();

$offers = $pdo->query("SELECT * FROM offers WHERE status = 1 LIMIT 3")->fetchAll();

$favorites = $pdo->prepare("
    SELECT m.*, c.name AS category_name FROM favorites f
    JOIN menu_items m ON m.id = f.menu_item_id
    JOIN categories c ON c.id = m.category_id
    WHERE f.customer_id = ?
    ORDER BY f.created_at DESC LIMIT 4
");
$favorites->execute([$customerId]);
$favorites = $favorites->fetchAll();
$favIds = array_column($favorites, 'id');

// Recently ordered — real data from Person 2's orders/order_items tables
$recentOrders = $pdo->prepare("
    SELECT o.id, o.order_code, o.total_amount, o.status, o.created_at,
           GROUP_CONCAT(oi.item_name SEPARATOR ', ') AS items_summary
    FROM orders o
    JOIN order_items oi ON oi.order_id = o.id
    WHERE o.customer_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 3
");
$recentOrders->execute([$customerId]);
$recentOrders = $recentOrders->fetchAll();

$heroDish = $pdo->query("SELECT m.name, (SELECT image_path FROM menu_item_media x WHERE x.menu_item_id = m.id ORDER BY sort_order, id LIMIT 1) img FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status='active' AND m.stock_status='in_stock' ORDER BY m.popularity DESC, m.is_chef_recommend DESC, m.id LIMIT 1")->fetch();
$stats = $pdo->query("SELECT (SELECT COUNT(*) FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE c.status='active') dishes, (SELECT COUNT(*) FROM categories WHERE status='active') cuisines, (SELECT COALESCE(AVG(rating),0) FROM feedback WHERE status<>'hidden') rating")->fetch();
$reviews = $pdo->query("SELECT f.*, c.name cname FROM feedback f LEFT JOIN customers c ON c.id=f.customer_id WHERE f.status='approved' AND f.rating >= 4 ORDER BY f.id DESC LIMIT 3")->fetchAll();
$liveOrder = null;
if (!$isGuest) { $lo = $pdo->prepare("SELECT order_code, status, payment_status, eta_minutes FROM orders WHERE customer_id = ? AND status IN ('placed','confirmed','preparing','ready','served') ORDER BY id DESC LIMIT 1"); $lo->execute([$customerId]); $liveOrder = $lo->fetch() ?: null; }
$pageTitle = "Home";
$basePath = "..";
$activePage = "dashboard";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">

    <?php if ($liveOrder): ?>
    <div class="card glass-strong live-order">
        <span style="font-size:1.6rem">📍</span>
        <div style="flex:1;min-width:200px"><b>Your order <?= e($liveOrder['order_code']) ?> is on its way</b><div class="muted">Status: <?= status_badge($liveOrder['status']) ?> <?= pay_badge($liveOrder['payment_status']) ?></div></div>
        <?php if (pay_needed($liveOrder['payment_status'])): ?><a class="btn btn-outline btn-sm" href="pay.php?code=<?= urlencode($liveOrder['order_code']) ?>">Pay now</a><?php endif; ?>
        <a class="btn btn-primary btn-sm" href="track.php?code=<?= urlencode($liveOrder['order_code']) ?>">Track live →</a>
    </div>
    <?php endif; ?>

    <section class="hero">
        <div>
            <span class="hero-eyebrow"><?= $isGuest ? '👋 WELCOME' : '👋 WELCOME BACK' ?><?php if (!empty($_SESSION['table_no'])): ?> · 🪑 <?= e($_SESSION['table_label'] ?? 'Your table') ?><?php endif; ?></span>
            <h1><?= $isGuest ? 'What are you' : 'Hi ' . e($userName) . ', what are you' ?> <span>craving today?</span></h1>
            <p class="lead">Order from your table, pay with any UPI app and watch your food being prepared live — across <?= (int) $stats['cuisines'] ?> cuisines and <?= (int) $stats['dishes'] ?> dishes.<?php if ($isGuest): ?> Browse freely — <a href="../auth/login.php" style="text-decoration:underline">log in</a> only when you place the order.<?php endif; ?></p>
            <form class="hero-search" action="search.php" method="get"><input name="q" placeholder="Try “paneer”, “ramen”, “tacos”…" autocomplete="off"><button class="btn btn-primary btn-sm" style="border-radius:14px !important">🔍 Search</button></form>
            <div class="hero-chips">
                <a href="menu.php?food_type=veg">🌱 Pure veg</a><a href="offers.php">🏷️ Offers</a>
                <?php foreach (array_slice($categories, 0, 4) as $cc): ?><a href="menu.php?category_id=<?= $cc['id'] ?>"><?= e($cc['name']) ?></a><?php endforeach; ?>
            </div>
            <div class="hero-cta"><a class="btn btn-primary" href="menu.php">🍽️ Explore menu</a><a class="btn btn-outline" href="<?= !empty($_SESSION['table_no']) ? 'track.php' : 'table.php' ?>" style="background:rgba(255,255,255,.12)"><?= !empty($_SESSION['table_no']) ? '📍 Track my order' : '📷 Scan table QR' ?></a></div>
        </div>
        <div class="hero-art">
            <?php if ($heroDish && $heroDish['img']): ?><div class="hero-photo"><img src="../<?= e($heroDish['img']) ?>" alt="<?= e($heroDish['name']) ?>"><b>🔥 Most loved · <?= e($heroDish['name']) ?></b></div><?php endif; ?>
            <div class="hero-chips">
            <div class="float-card a"><span style="font-size:1.4rem">⚡</span><div><strong>Live tracking</strong>Placed → Served</div></div>
            <div class="float-card b"><span style="font-size:1.4rem">📱</span><div><strong>UPI QR pay</strong>Scan &amp; go</div></div>
            <div class="float-card c"><span style="font-size:1.4rem">⭐</span><div><strong><?= $stats['rating'] > 0 ? number_format($stats['rating'], 1) : 'New' ?></strong>Guest rating</div></div>
            </div>
        </div>
    </section>

    <div class="quick-tiles">
        <a class="card glass qtile" href="menu.php"><span class="qi">🍽️</span><div><b>Full menu</b><small><?= (int) $stats['dishes'] ?> dishes</small></div></a>
        <a class="card glass qtile" href="offers.php"><span class="qi">🏷️</span><div><b>Offers &amp; combos</b><small>Save on every order</small></div></a>
        <a class="card glass qtile" href="track.php"><span class="qi">📍</span><div><b>Track order</b><small>Live status &amp; ETA</small></div></a>
        <a class="card glass qtile" href="table.php"><span class="qi">🪑</span><div><b>My table</b><small><?= !empty($_SESSION['table_no']) ? e($_SESSION['table_label'] ?? 'Detected') : 'Scan the QR' ?></small></div></a>
        <a class="card glass qtile" href="reserve.php"><span class="qi">📅</span><div><b data-i18n="reserve">Book a table</b><small>Reserve ahead</small></div></a>
        <?php if ($surpriseId): ?><a class="card glass qtile" href="item-details.php?id=<?= $surpriseId ?>"><span class="qi">🎲</span><div><b data-i18n="surprise">Surprise me</b><small>A random dish</small></div></a><?php endif; ?>
    </div>

    <?php if ($dod): ?>
    <section class="card glass-strong dod" aria-label="Dish of the day">
        <?php if ($dod['photo']): ?><img src="../<?= e($dod['photo']) ?>" alt="<?= e($dod['name']) ?>" loading="lazy"><?php endif; ?>
        <div class="dod-body">
            <span class="tag-pill">✨ <span data-i18n="dish_day">Dish of the day</span></span>
            <h3><?= e($dod['name']) ?></h3>
            <p class="muted"><?= e(mb_strimwidth((string) $dod['description'], 0, 110, '…')) ?></p>
            <div class="dod-actions"><b class="price">₹<?= number_format($dod['price'], 0) ?></b>
                <a class="btn btn-outline btn-sm" href="item-details.php?id=<?= (int) $dod['id'] ?>">View</a>
                <button type="button" class="btn btn-primary btn-sm quick-add" data-add-id="<?= (int) $dod['id'] ?>" data-add-name="<?= e($dod['name']) ?>" data-add-price="<?= (float) $dod['price'] ?>">＋ Add to cart</button></div>
        </div>
    </section>
    <?php endif; ?>

    <div id="recent-viewed" style="display:none;">
        <div class="section-title" style="margin-top:0;">Recently Viewed <span class="tag">Pick up where you left</span></div>
        <div class="cat-subs" id="recent-list" style="border:0;padding:0;margin:0 0 8px;"></div>
    </div>

    <div class="section-title">Categories <span class="tag">Browse</span></div>
    <div class="grid grid-4">
        <?php foreach ($categories as $cat): ?>
        <a href="menu.php?category_id=<?= $cat['id'] ?>" class="card category-card">
            <div class="icon"><?= food_icon(food_icon_key_for_category($cat['name']), 72) ?></div>
            <h3><?= htmlspecialchars($cat['name']) ?></h3>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($todaySpecial): ?>
    <div class="section-title">Today's Special <span class="tag">Limited Time</span></div>
    <div class="offer-card">
        <div class="pct"><?= $todaySpecial['discount_percent'] ?>% OFF</div>
        <h3><?= htmlspecialchars($todaySpecial['title']) ?></h3>
        <p><?= htmlspecialchars($todaySpecial['description']) ?></p>
        <?php if ($todaySpecial['coupon_code']): ?>
            <span class="coupon-code"><?= htmlspecialchars($todaySpecial['coupon_code']) ?></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="section-title">Popular Foods <span class="tag">Trending</span></div>
    <div class="grid grid-4">
        <?php foreach ($popular as $item): ?>
            <?php include "../includes/_food_card.php"; ?>
        <?php endforeach; ?>
    </div>

    <div class="section-title">Recommended For You <span class="tag">Picked For You</span></div>
    <div class="grid grid-4">
        <?php foreach ($recommended as $item): ?>
            <?php include "../includes/_food_card.php"; ?>
        <?php endforeach; ?>
    </div>

    <div class="section-title">Active Offers <span class="tag">Save More</span></div>
    <div class="grid grid-3">
        <?php foreach ($offers as $o): ?>
        <div class="offer-card">
            <div class="pct"><?= $o['discount_percent'] ?>% OFF</div>
            <h3><?= htmlspecialchars($o['title']) ?></h3>
            <p><?= htmlspecialchars($o['description']) ?></p>
            <?php if ($o['coupon_code']): ?><span class="coupon-code"><?= htmlspecialchars($o['coupon_code']) ?></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="section-title">Recently Ordered <span class="tag">History</span></div>
    <?php if ($recentOrders): ?>
    <div class="grid grid-3">
        <?php foreach ($recentOrders as $o): ?>
        <div class="card">
            <span class="tag-pill"><?= htmlspecialchars($o['order_code']) ?></span>
            <h3 style="margin-top:8px;"><?= htmlspecialchars($o['items_summary']) ?></h3>
            <div class="food-meta" style="margin-top:12px;">
                <span class="price">₹<?= number_format($o['total_amount'], 0) ?></span>
                <?= status_badge($o['status']) ?>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
                <a class="btn btn-outline btn-sm" href="track.php?code=<?= urlencode($o['order_code']) ?>">Track / invoice</a>
                <?php if (!$isGuest): ?><button type="button" class="btn btn-primary btn-sm" data-reorder="<?= e($o['order_code']) ?>">🔁 <span data-i18n="order_again">Order again</span></button><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <div class="emoji">🧾</div>
        <p><?= $isGuest ? 'Log in to see your recent orders here.' : 'Your recent orders will show up here once you place your first order.' ?></p>
    </div>
    <?php endif; ?>

    <?php if ($reviews): ?>
    <div class="section-title">What guests say <span class="tag">Reviews</span></div>
    <div class="grid grid-3">
        <?php foreach ($reviews as $r): ?>
        <div class="card glass review-card"><div class="stars-s"><?= str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating']) ?></div>
            <p style="margin:10px 0;"><?= e($r['comment'] ?: 'Loved it!') ?></p><b>— <?= e($r['cname'] ?: 'Guest') ?></b>
            <?php if ($r['admin_reply']): ?><div class="reply">💬 <b>Restaurant:</b> <?= e($r['admin_reply']) ?></div><?php endif; ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($favorites): ?>
    <div class="section-title">Your Favorites <span class="tag">Saved</span></div>
    <div class="grid grid-4">
        <?php foreach ($favorites as $item): ?>
            <?php include "../includes/_food_card.php"; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>

<?php include "../includes/footer.php"; ?>
<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
<script>
(function(){ try {
    const r = JSON.parse(localStorage.getItem('smartmenu_recent')) || [];
    if (!r.length) return;
    document.getElementById('recent-viewed').style.display = 'block';
    document.getElementById('recent-list').innerHTML = r.map(i =>
        `<a class="sub-chip" href="item-details.php?id=${i.id}">🕘 ${String(i.name).replace(/</g,'&lt;')}</a>`).join('');
} catch(e){} })();
</script>
