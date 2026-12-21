<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
require_once "../includes/_food_icons.php";

$itemId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT m.*, c.name AS category_name FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE m.id = ?
");
$stmt->execute([$itemId]);
$item = $stmt->fetch();

if (!$item) {
    header("Location: menu.php");
    exit;
}

log_activity($pdo, 'view_item', 'Looked at ' . ($item['english_name'] ?? '') . ' / ' . $item['name'] . ' (₹' . (int) $item['price'] . ')');
$favCheck = $pdo->prepare("SELECT id FROM favorites WHERE customer_id = ? AND menu_item_id = ?");
$favCheck->execute([$customerId, $itemId]);
$isFav = (bool) $favCheck->fetch();

$similar = $pdo->prepare("
    SELECT m.*, c.name AS category_name FROM menu_items m
    JOIN categories c ON c.id = m.category_id
    WHERE m.category_id = ? AND m.id != ? AND m.stock_status = 'in_stock' LIMIT 4
");
$similar->execute([$item['category_id'], $itemId]);
$similar = $similar->fetchAll();

// "People also ordered": dishes that appear in the same orders as this one (falls back to the same cuisine)
$also = $pdo->prepare("SELECT m.*, c.name AS category_name, COUNT(*) AS together FROM order_items a JOIN order_items b ON b.order_id = a.order_id AND b.menu_item_id <> a.menu_item_id
    JOIN menu_items m ON m.id = b.menu_item_id JOIN categories c ON c.id = m.category_id WHERE a.menu_item_id = ? AND m.stock_status = 'in_stock' GROUP BY m.id ORDER BY together DESC, m.popularity DESC LIMIT 4");
$also->execute([$itemId]); $also = $also->fetchAll();
$addons = addons_for($item);
$allergenList = array_values(array_filter(explode(',', (string) ($item['allergens'] ?? '')), fn($x) => isset(allergen_names()[$x])));
$shareUrl = (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') : '') . '/item-details.php?id=' . $itemId;
$spiceLabels = ['none' => 'Not Spicy', 'mild' => 'Mild 🌶️', 'medium' => 'Medium 🌶️🌶️', 'hot' => 'Hot 🌶️🌶️🌶️'];
require_once '../includes/_dish_name.php';
$iconKey = food_icon_key_for_item($item['category_name'] ?? '', $item['subcategory'] ?? null);
$dn = split_dish_name($item['name'], $item['english_name'] ?? null, $item['native_name'] ?? null);
$pageTitle = $dn['english'];
$basePath = "..";
$activePage = "menu";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">

    <div class="details-layout">
        <div class="viewer-stage" id="product-viewer" data-item-id="<?= $item['id'] ?>" data-icon-key="<?= $iconKey ?>" style="height:340px;">
            <button class="fav-toggle <?= $isFav ? 'active' : '' ?>" data-id="<?= $item['id'] ?>" style="top:16px;right:16px;z-index:5;">
                <?= $isFav ? '❤️' : '🤍' ?>
            </button>
        </div>

        <div class="details-info">
            <span class="tag-pill"><?= htmlspecialchars($item['category_name']) ?></span>
            <?php if (!empty($item['subcategory'])): ?><span class="tag-pill"><?= htmlspecialchars($item['subcategory']) ?></span><?php endif; ?>
            <h1><?= htmlspecialchars($dn['english']) ?></h1>
            <?php if (!empty($item['origin_region'])): ?><p style="color:var(--text-dim);font-size:0.82rem;margin-top:6px;">📍 <?= htmlspecialchars($item['origin_region']) ?></p><?php endif; ?>

            <div class="tags" style="margin-top:10px;">
                <span class="tag-pill"><?= ucfirst($item['food_type']) ?></span>
                <?php if ($item['spice_level'] !== 'none'): ?><span class="tag-pill"><?= $spiceLabels[$item['spice_level']] ?></span><?php endif; ?>
                <?php if ($item['is_chef_recommend']): ?><span class="tag-pill">👨‍🍳 Chef's Recommend</span><?php endif; ?>
            </div>

            <p style="color:var(--text-dim);margin-top:14px;line-height:1.6;"><?= htmlspecialchars($item['description']) ?></p>

            <div class="allergen-box">
                <?php if ($allergenList): ?><b>⚠️ Contains:</b> <?= e(implode(', ', array_map(fn($x) => allergen_names()[$x], $allergenList))) ?>
                <?php elseif (($item['allergens'] ?? null) === 'none'): ?><b>✅ No common allergens listed</b>
                <?php else: ?><b>ℹ️ Allergen info not added yet</b> — please ask our staff.<?php endif; ?>
                <small>This is a guide, not a guarantee. If you have a serious allergy, please tell the staff when ordering.</small>
            </div>

            <?php require_once '../includes/suggest.php'; $__sg = suggest_for($pdo, [(int) $item['id']], 3, (int) $item['id']); if ($__sg): ?>
            <div class="card glass" style="margin-top:16px;"><h4>✨ Goes well with <?= htmlspecialchars($dn['english']) ?></h4><div class="sg-list">
                <?php foreach ($__sg as $__i): ?><div class="sg-card"><span class="sg-ic"><?= $__i['icon'] ?></span><div class="sg-tx"><b><?= e($__i['name']) ?></b><small><?= e($__i['reason']) ?></small></div><div class="sg-pr">₹<?= (int) round($__i['price']) ?></div>
                    <button type="button" class="btn btn-primary btn-sm" data-sg-add='<?= e(json_encode(['type' => 'item', 'id' => $__i['id'], 'name' => $__i['name'], 'price' => $__i['price']])) ?>'>Add</button></div><?php endforeach; ?>
            </div></div>
            <?php endif; ?>

            <div class="price" id="unit-price" data-base="<?= $item['price'] ?>">₹<?= number_format($item['price'], 0) ?></div>

            <div class="info-stats">
                <div><strong>🔥 <?= (int) $item['popularity'] ?></strong>Popularity</div>
                <?php if (!empty($item['prep_time'])): ?><div><strong>⏱ <?= (int) $item['prep_time'] ?> min</strong>Prep time</div><?php endif; ?>
                <div><strong id="rating-stat">⭐ –</strong>Rating</div>
                <div><strong><?= $spiceLabels[$item['spice_level']] ?? 'Not Spicy' ?></strong>Spice Level</div>
                <div><strong><?= $item['stock_status'] === 'in_stock' ? '✅ Available' : '❌ Out of Stock' ?></strong>Status</div>
            </div>

            <div class="custom-options">
                <h4 style="margin-bottom:6px;font-size:0.9rem;">Customize</h4>
                <?php foreach ($addons as $label => $price): ?>
                <label class="custom-row"><span><input type="checkbox" class="addon" data-price="<?= (int) $price ?>"> <?= e($label) ?></span> <span class="price-add"><?= $price > 0 ? '+₹' . (int) $price : 'free' ?></span></label>
                <?php endforeach; ?>
            </div>

            <div class="qty-selector">
                <button type="button" id="qty-minus">−</button>
                <span id="qty-value">1</span>
                <button type="button" id="qty-plus">+</button>
            </div>

            <div class="share-row">
                <button type="button" class="btn btn-outline btn-sm" data-share data-title="<?= e($dn['english']) ?> at <?= e(setting($pdo, 'restaurant_name', 'Smart Menu')) ?>" data-url="<?= e($shareUrl) ?>">🔗 Share dish</button>
                <button type="button" class="btn btn-outline btn-sm" data-share data-wa="1" data-title="Try <?= e($dn['english']) ?> 😋" data-url="<?= e($shareUrl) ?>">💬 WhatsApp</button>
            </div>

            <button class="btn btn-primary btn-block" id="add-to-cart" <?= $item['stock_status'] === 'in_stock' ? '' : 'disabled' ?>>
                <?= $item['stock_status'] === 'in_stock' ? 'Add to Cart — ₹' . number_format($item['price'], 0) : 'Currently Unavailable' ?>
            </button>
        </div>
    </div>

    <?php if ($also): ?>
    <div class="section-title">People also ordered <span class="tag">with this dish</span></div>
    <div class="grid grid-4">
        <?php foreach ($also as $sim): ?>
        <a href="item-details.php?id=<?= $sim['id'] ?>" class="card food-card">
            <div class="viewer-stage" data-item-id="<?= $sim['id'] ?>" data-icon-key="<?= food_icon_key_for_item($sim['category_name'], $sim['subcategory'] ?? null) ?>"></div>
            <h3><?= e(split_dish_name($sim['name'], $sim['english_name'] ?? null, null)['english']) ?></h3>
            <div class="food-meta"><span class="price">₹<?= number_format($sim['price'], 0) ?></span><span class="rating">🤝 <?= (int) $sim['together'] ?>×</span></div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="section-title" id="reviews">Reviews <span class="tag" id="reviews-count"></span></div>
    <div class="reviews-box">
        <div class="review-form card" id="review-form">
            <h4>Rate this dish</h4>
            <div class="stars-input" id="stars-input" role="radiogroup" aria-label="Rating">
                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-v="<?= $i ?>" aria-label="<?= $i ?> star">★</button><?php endfor; ?>
            </div>
            <textarea id="review-text" maxlength="300" rows="2" placeholder="Tell others what you liked (optional)"></textarea>
            <button class="btn btn-primary btn-sm" id="review-send" type="button">Submit review</button>
            <small class="muted">You can review dishes you have ordered.</small>
        </div>
        <div id="review-list" class="review-list"><p class="muted">Loading reviews…</p></div>
    </div>

    <?php if ($similar): ?>
    <div class="section-title">You Might Also Like</div>
    <div class="grid grid-4">
        <?php foreach ($similar as $sim): ?>
        <a href="item-details.php?id=<?= $sim['id'] ?>" class="card food-card">
            <div class="viewer-stage" data-item-id="<?= $sim['id'] ?>" data-icon-key="<?= food_icon_key_for_item($sim['category_name'], $sim['subcategory'] ?? null) ?>"></div>
            <h3><?= htmlspecialchars(split_dish_name($sim['name'], $sim['english_name'] ?? null, null)['english']) ?></h3>
            <div class="food-meta">
                <span class="price">₹<?= number_format($sim['price'], 0) ?></span>
                <span class="rating">🔥 <?= (int) $sim['popularity'] ?></span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>

<?php include "../includes/footer.php"; ?>

<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
<script>
// Initialize the 3D/360 viewer — fetches any uploaded photos for this
// dish; falls back to the animated 3D icon automatically if none exist.
(async () => {
    const stage = document.getElementById('product-viewer');
    stage.setAttribute('data-viewer-ready', '1'); // prevent the batch mini-viewer initializer from also touching this one
    const itemId = stage.dataset.itemId;
    const iconKey = stage.dataset.iconKey;
    let images = [];
    try {
        const res = await fetch('../api/media_api.php?type=item&id=' + itemId);
        const data = await res.json();
        images = data.images || [];
    } catch (e) { /* media table may not exist yet — fall back silently */ }
    initProductViewer(stage, { images, iconKey, size: 220 });
})();

window.SM_VIEWED = { id: <?= (int) $item['id'] ?>, name: <?= json_encode($dn['english']) ?>, price: <?= (float) $item['price'] ?> };

/* reviews */
(function () {
    const id = <?= (int) $item['id'] ?>; let stars = 0;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    function paint(n) { document.querySelectorAll('#stars-input button').forEach(b => b.classList.toggle('on', +b.dataset.v <= n)); }
    document.getElementById('stars-input').addEventListener('click', e => { const b = e.target.closest('button'); if (b) { stars = +b.dataset.v; paint(stars); } });
    async function load() {
        const d = await (await fetch('../api/review_api.php?action=list&item_id=' + id)).json();
        const list = document.getElementById('review-list');
        document.getElementById('reviews-count').textContent = d.count ? d.count + ' review' + (d.count > 1 ? 's' : '') : '';
        document.getElementById('rating-stat').textContent = d.count ? '⭐ ' + d.avg.toFixed(1) : '⭐ New';
        if (!d.count) { list.innerHTML = '<p class="muted">No reviews yet — be the first!</p>'; return; }
        const bars = [5, 4, 3, 2, 1].map(n => { const c = +(d.dist[n] || 0); return '<div class="dist-row"><span>' + n + '★</span><i><b style="width:' + (c / d.count * 100) + '%"></b></i><span>' + c + '</span></div>'; }).join('');
        list.innerHTML = '<div class="dist">' + bars + '</div>' + d.reviews.map(r => '<div class="review"><div><b>' + esc(r.name) + '</b> <span class="stars">' + '★'.repeat(r.rating) + '☆'.repeat(5 - r.rating) + '</span> <small>' + r.date + '</small></div>' + (r.comment ? '<p>' + esc(r.comment) + '</p>' : '') + '</div>').join('');
    }
    document.getElementById('review-send').addEventListener('click', async () => {
        if (!stars) { SMToast('Please choose a star rating', '⭐'); return; }
        const d = await SMApi('review_api.php', { action: 'save', item_id: id, rating: stars, comment: document.getElementById('review-text').value });
        SMToast(d.message, d.success ? '✅' : '⚠️'); if (d.success) { document.getElementById('review-text').value = ''; load(); }
        if (d.login) setTimeout(() => location.href = '../auth/login.php?next=' + encodeURIComponent(location.pathname + location.search), 1200);
    });
    load();
})();

let qty = 1;
const basePrice = parseFloat(document.getElementById('unit-price').dataset.base);
const addBtn = document.getElementById('add-to-cart');

function recalc() {
    let addons = 0;
    document.querySelectorAll('.addon:checked').forEach(a => addons += parseFloat(a.dataset.price));
    const total = (basePrice + addons) * qty;
    addBtn.textContent = 'Add to Cart — ₹' + total.toFixed(0);
}

document.getElementById('qty-plus').addEventListener('click', () => { qty++; document.getElementById('qty-value').textContent = qty; recalc(); });
document.getElementById('qty-minus').addEventListener('click', () => { if (qty > 1) qty--; document.getElementById('qty-value').textContent = qty; recalc(); });
document.querySelectorAll('.addon').forEach(a => a.addEventListener('change', recalc));
recalc();
try { // remember recently viewed
    let r = JSON.parse(localStorage.getItem('smartmenu_recent')) || [];
    r = r.filter(x => x.id !== <?= (int) $item['id'] ?>);
    r.unshift({ id: <?= (int) $item['id'] ?>, name: <?= json_encode($dn['english']) ?> });
    localStorage.setItem('smartmenu_recent', JSON.stringify(r.slice(0, 6)));
} catch (e) {}

document.querySelectorAll('[data-sg-add]').forEach(b => b.addEventListener('click', () => {
    const it = JSON.parse(b.getAttribute('data-sg-add')); Cart.add(Object.assign({ qty: 1, fromSuggest: true }, it));
    if (window.SMActivity) SMActivity.log('suggestion_added', 'Added suggested ' + it.name); b.textContent = 'Added ✓'; b.disabled = true;
}));
addBtn.addEventListener('click', () => {
    const notes = [...document.querySelectorAll('.addon:checked')].map(a => a.closest('label').innerText.replace(/\s*(\+₹\d+|free)\s*$/, '').trim());
    let addons = 0; document.querySelectorAll('.addon:checked').forEach(a => addons += parseFloat(a.dataset.price));
    Cart.add({ type: 'item', id: <?= (int) $item['id'] ?>, name: <?= json_encode($dn['english']) ?>,
               price: basePrice + addons, qty: qty, note: notes.join(', ') });
});
</script>
