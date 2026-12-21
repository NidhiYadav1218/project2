<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";

$categories = $pdo->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();

$favRows = $pdo->prepare("SELECT menu_item_id FROM favorites WHERE customer_id = ?");
$favRows->execute([$customerId]);
$favIds = array_column($favRows->fetchAll(), 'menu_item_id');

$preselectCategory = $_GET['category_id'] ?? '';
$preselectSub = $_GET['subcategory'] ?? '';
$preselectFoodType = $_GET['food_type'] ?? ($_COOKIE['sm_veg_only'] ?? '' === '1' ? 'veg' : '');

$pageTitle = "Menu";
$basePath = "..";
$activePage = "menu";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Our Menu <span class="tag">Fresh &amp; Made to Order</span></div>

    <div class="menu-layout">

        <button type="button" class="filters-toggle" id="filters-toggle" aria-expanded="false" aria-controls="filters-panel"><span>🎛️ Filters &amp; sort options</span><span class="f-count" id="f-count"></span></button>
        <aside class="filters-panel collapsed" id="filters-panel">
            <h4>Cuisine / Category</h4>
            <label class="filter-check"><input type="radio" name="category_id" value="" <?= $preselectCategory === '' ? 'checked' : '' ?>> All Categories</label>
            <?php foreach ($categories as $cat): ?>
            <label class="filter-check">
                <input type="radio" name="category_id" value="<?= $cat['id'] ?>" <?= $preselectCategory == $cat['id'] ? 'checked' : '' ?>>
                <?= htmlspecialchars(preg_replace('/[^\x20-\x7E]/', '', $cat['name'])) ?>
            </label>
            <?php endforeach; ?>

            <div id="subcategory-block" style="display:none;">
                <h4>Section</h4>
                <div id="subcategory-chips"></div>
            </div>

            <h4>Price Range</h4>
            <div class="price-range">
                <input type="number" id="f-min-price" placeholder="Min">
                <input type="number" id="f-max-price" placeholder="Max">
            </div>

            <h4>Food Type</h4>
            <label class="filter-check"><input type="checkbox" name="food_type" value="veg" <?= $preselectFoodType==='veg'?'checked':'' ?>> 🟢 Veg</label>

            <h4>Spice level</h4>
            <?php foreach (['none' => '😌 No spice', 'mild' => '🌶️ Mild', 'medium' => '🌶️🌶️ Medium', 'hot' => '🔥 Hot'] as $k => $lbl): ?>
            <label class="filter-check"><input type="checkbox" class="f-spice" value="<?= $k ?>"> <?= $lbl ?></label>
            <?php endforeach; ?>

            <h4>Free from <span class="hint" title="Only dishes whose allergen info has been added are shown here.">ⓘ</span></h4>
            <?php foreach (['dairy' => '🥛 Dairy', 'gluten' => '🌾 Gluten', 'nuts' => '🥜 Nuts', 'egg' => '🥚 Egg', 'soy' => '🫘 Soy', 'sesame' => '⚪ Sesame', 'seafood' => '🐟 Seafood'] as $k => $lbl): ?>
            <label class="filter-check"><input type="checkbox" class="f-allergen" value="<?= $k ?>"> <?= $lbl ?></label>
            <?php endforeach; ?>
            <p class="allergen-note">Allergen tags are a guide. If you have a serious allergy, please tell the staff.</p>

            <h4>Other</h4>
            <label class="filter-check"><input type="checkbox" id="f-spicy"> 🌶️ Spicy</label>
            <label class="filter-check"><input type="checkbox" id="f-special"> Today's Special</label>
            <label class="filter-check"><input type="checkbox" id="f-chef"> Chef's Recommend</label>
            <label class="filter-check"><input type="checkbox" id="f-soldout" checked> Show sold-out dishes</label>

            <button class="btn btn-outline btn-block clear-filters" id="clear-filters">Clear Filters</button>
        </aside>

        <div>
            <div class="quick-chips" id="quick-chips" role="group" aria-label="Quick filters">
                <button type="button" class="qchip" data-max="100">Under ₹100</button>
                <button type="button" class="qchip" data-max="200">Under ₹200</button>
                <button type="button" class="qchip" data-sort="rating">⭐ Top rated</button>
                <button type="button" class="qchip" data-chef="1">👨‍🍳 Chef's pick</button>
                <button type="button" class="qchip" data-spicy="1">🌶️ Spicy</button>
                <button type="button" class="qchip" id="surprise-btn">🎲 Surprise me</button>
            </div>
            <div class="results-bar">
                <span class="results-count" id="results-count">Loading...</span>
                <label class="sort-box">Sort
                    <select id="f-sort">
                        <option value="">Recommended</option>
                        <option value="popular">Most popular</option>
                        <option value="rating">Top rated</option>
                        <option value="price_asc">Price: low to high</option>
                        <option value="price_desc">Price: high to low</option>
                        <option value="name">Name A–Z</option>
                    </select>
                </label>
            </div>
            <div class="grid grid-3" id="menu-results"></div>
        </div>

    </div>
</div>

<?php include "../includes/footer.php"; ?>

<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
<script>
const favIds = <?= json_encode($favIds) ?>;
const foodTypeBadge = { veg: ['🟢','badge-veg'], jain: ['🌿','badge-veg'], vegan: ['🥦','badge-veg'], nonveg: ['🔴','badge-nonveg'] };
let currentSubcategory = <?= json_encode($preselectSub) ?>;
const initialSub = currentSubcategory;

function foodCardHTML(item) {
    const isFav = favIds.includes(item.id);
    const chefTag = item.is_chef_recommend == 1 ? '<span class="tag-pill">👨‍🍳 Chef&#39;s Pick</span>' : '';
    const originTag = item.origin_region ? `<span class="tag-pill">📍 ${item.origin_region}</span>` : '';
    const spiceTag = item.spice_level && item.spice_level !== 'none' ? `<span class="tag-pill">🌶️ ${item.spice_level.charAt(0).toUpperCase() + item.spice_level.slice(1)}</span>` : '';
    const { english, local, native } = splitDishName(item);
    const nativeName = local ? `<p class="native-name">${local}${native ? ' · ' + native : ''}</p>` : (native ? `<p class="native-name">${native}</p>` : '');
    const iconKey = foodIconKeyForItem(item.category_name, item.subcategory);
    const desc = (item.description || '').slice(0, 55);

    const sold = item.stock_status !== 'in_stock';
    const rating = Number(item.rating_count) > 0 ? `<span class="rating" title="${item.rating_count} review(s)">⭐ ${Number(item.rating_avg).toFixed(1)} <small>(${item.rating_count})</small></span>` : `<span class="rating">🔥 ${item.popularity}</span>`;
    const allergenNames = { dairy: 'Dairy', gluten: 'Gluten', nuts: 'Nuts', egg: 'Egg', soy: 'Soy', sesame: 'Sesame', seafood: 'Seafood' };
    const al = (item.allergens || '').split(',').filter(x => allergenNames[x]);
    const allergenTag = al.length ? `<span class="tag-pill allergen" title="Contains">⚠️ ${al.map(x => allergenNames[x]).join(', ')}</span>` : '';
    const prepTag = item.prep_time ? `<span class="tag-pill">⏱ ${item.prep_time} min</span>` : '';
    const quick = sold ? '' : `<button type="button" class="quick-add" data-add-id="${item.id}" data-add-name="${String(english).replace(/"/g, '&quot;')}" data-add-price="${item.price}" aria-label="Add ${String(english).replace(/"/g, '&quot;')} to cart">＋</button>`;

    return `
    <a href="item-details.php?id=${item.id}" class="card food-card${sold ? ' soldout' : ''}" data-item-id-card="${item.id}">
        <button class="fav-toggle ${isFav ? 'active' : ''}" data-id="${item.id}" aria-label="Favourite">${isFav ? '❤️' : '🤍'}</button>
        ${sold ? '<span class="soldout-badge">Sold out · back soon</span>' : ''}
        <div class="viewer-stage" data-item-id="${item.id}" data-icon-key="${iconKey}"></div>
        <h3>${english}</h3>
        ${nativeName}
        <p class="desc">${desc}${desc.length === 55 ? '...' : ''}</p>
        <div class="tags"><span class="tag-pill">${item.food_type.charAt(0).toUpperCase() + item.food_type.slice(1)}</span> ${originTag} ${chefTag} ${spiceTag} ${prepTag} ${allergenTag}</div>
        <div class="food-meta">
            <span class="price">₹${Number(item.price).toFixed(0)}</span>
            ${rating}
            ${quick}
        </div>
    </a>`;
}

function buildQuery() {
    const params = new URLSearchParams();
    const cat = document.querySelector('input[name="category_id"]:checked')?.value;
    const foodType = document.querySelector('input[name="food_type"]:checked')?.value;
    if (cat) params.set('category_id', cat);
    if (foodType) params.set('food_type', foodType);
    if (currentSubcategory) params.set('subcategory', currentSubcategory);
    const minP = document.getElementById('f-min-price').value;
    const maxP = document.getElementById('f-max-price').value;
    if (minP) params.set('min_price', minP);
    if (maxP) params.set('max_price', maxP);
    if (document.getElementById('f-spicy').checked) params.set('spicy', '1');
    if (document.getElementById('f-special').checked) params.set('special', '1');
    if (document.getElementById('f-chef').checked) params.set('chef_recommend', '1');
    const sp = [...document.querySelectorAll('.f-spice:checked')].map(x => x.value); if (sp.length) params.set('spice', sp.join(','));
    const al = [...document.querySelectorAll('.f-allergen:checked')].map(x => x.value); if (al.length) params.set('no_allergen', al.join(','));
    const so = document.getElementById('f-sort').value; if (so) params.set('sort', so);
    if (document.getElementById('f-soldout').checked) params.set('show_soldout', '1');
    return params.toString();
}

async function loadSubcategoryChips() {
    const cat = document.querySelector('input[name="category_id"]:checked')?.value;
    const block = document.getElementById('subcategory-block');
    const chipsEl = document.getElementById('subcategory-chips');

    if (!cat) {
        block.style.display = 'none';
        currentSubcategory = '';
        return;
    }

    const res = await fetch('../api/menu_api.php?list_subcategories=1&category_id=' + cat);
    const data = await res.json();

    if (!data.subcategories || data.subcategories.length === 0) {
        block.style.display = 'none';
        currentSubcategory = '';
        return;
    }

    block.style.display = 'block';
    // keep a section chosen via URL (?subcategory=...) only if it exists in this category
    const keep = (window.__firstLoad && data.subcategories.includes(initialSub)) ? initialSub : '';
    currentSubcategory = keep;
    chipsEl.innerHTML =
        `<label><input type="radio" name="subcat" value="" ${keep === '' ? 'checked' : ''}><span class="chip-label">All Sections</span></label>` +
        data.subcategories.map(s =>
            `<label><input type="radio" name="subcat" value="${s}" ${s === keep ? 'checked' : ''}><span class="chip-label">${s}</span></label>`
        ).join('');

    chipsEl.querySelectorAll('input[name=subcat]').forEach(el => {
        el.addEventListener('change', () => {
            currentSubcategory = el.value;
            loadMenu();
        });
    });
}

let loadSeq = 0;   // only the LATEST request may draw the list (a slow older response must never overwrite a newer one)
async function loadMenu() {
    const mySeq = ++loadSeq;
    const resultsEl = document.getElementById('menu-results');
    const countEl = document.getElementById('results-count');
    resultsEl.innerHTML = Array.from({ length: 6 }, () => '<div class="card food-card skeleton-card" aria-hidden="true"><div class="sk sk-img"></div><div class="sk sk-line"></div><div class="sk sk-line short"></div></div>').join('');

    const query = buildQuery();
    let data;
    try {
        const res = await fetch('../api/menu_api.php?' + query);
        data = await res.json();
        if (mySeq !== loadSeq) return;
    } catch (e) {
        if (mySeq !== loadSeq) return;
        resultsEl.innerHTML = '<div class="empty-state"><div class="emoji">⚠️</div><p>The menu database is not set up yet. <a href="../install.php" style="color:var(--purple-3)">Click here to run the installer</a>, then reload.</p></div>';
        countEl.textContent = '';
        return;
    }

    if (!data.items || data.items.length === 0) {
        resultsEl.innerHTML = '<div class="empty-state"><div class="emoji">🍽️</div><p>No dishes match your filters. Try adjusting them.</p></div>';
        countEl.textContent = '0 items found';
        return;
    }

    window.__lastItems = data.items;
    countEl.textContent = data.count + ' item' + (data.count === 1 ? '' : 's') + ' found';
    resultsEl.innerHTML = data.items.map(foodCardHTML).join('');
    initAllMiniViewers(resultsEl);
}

document.querySelectorAll('input[name="category_id"]').forEach(el => {
    el.addEventListener('change', () => { loadSubcategoryChips(); loadMenu(); });
});
const logFilter = debounce(() => { const q = buildQuery().toString(); if (q && window.SMActivity) SMActivity.log('filter_menu', 'Filtered menu: ' + q.slice(0, 150)); }, 1500);
document.querySelectorAll('.filters-panel input[name="food_type"], #f-min-price, #f-max-price, #f-spicy, #f-special, #f-chef, #f-soldout, .f-spice, .f-allergen, #f-sort').forEach(el => {
    el.addEventListener('change', () => { loadMenu(); logFilter(); });
});
document.getElementById('clear-filters').addEventListener('click', () => {
    document.querySelectorAll('.filters-panel input[type=radio]').forEach(r => r.checked = (r.value === ''));
    document.querySelectorAll('.filters-panel input[type=checkbox]').forEach(c => c.checked = false);
    document.getElementById('f-min-price').value = '';
    document.getElementById('f-max-price').value = '';
    document.getElementById('f-sort').value = '';
    document.getElementById('f-soldout').checked = true;
    document.querySelectorAll('.qchip.on').forEach(c => c.classList.remove('on'));
    document.getElementById('subcategory-block').style.display = 'none';
    currentSubcategory = '';
    loadMenu();
});

// phones: filters live behind a button; the badge counts what is active
const fpanel = document.getElementById('filters-panel'), ftoggle = document.getElementById('filters-toggle');
ftoggle.addEventListener('click', () => { const open = fpanel.classList.toggle('collapsed') === false; ftoggle.setAttribute('aria-expanded', open); });
function countFilters() {
    let n = document.querySelectorAll('.f-spice:checked, .f-allergen:checked, #f-spicy:checked, #f-special:checked, #f-chef:checked').length;
    if (document.getElementById('f-min-price').value || document.getElementById('f-max-price').value) n++;
    if (document.querySelector('input[name="category_id"]:checked')?.value) n++;
    if (document.querySelector('input[name="food_type"]:checked')?.value) n++;
    if (document.getElementById('f-sort').value) n++;
    document.getElementById('f-count').textContent = n || '';
}
document.addEventListener('change', countFilters); document.addEventListener('click', e => { if (e.target.closest('#quick-chips, #clear-filters')) setTimeout(countFilters, 50); });

// remember the chosen sort order on this device
try { const sv = localStorage.getItem('sm_menu_sort'); if (sv) document.getElementById('f-sort').value = sv; } catch (e) { }
document.getElementById('f-sort').addEventListener('change', e => { try { localStorage.setItem('sm_menu_sort', e.target.value); } catch (x) { } });

// quick filter chips
document.getElementById('quick-chips').addEventListener('click', e => {
    const c = e.target.closest('.qchip'); if (!c) return;
    if (c.id === 'surprise-btn') {
        const pool = (window.__lastItems || []).filter(i => i.stock_status === 'in_stock');
        if (!pool.length) return;
        location.href = 'item-details.php?id=' + pool[Math.floor(Math.random() * pool.length)].id; return;
    }
    c.classList.toggle('on'); const on = c.classList.contains('on');
    if (c.dataset.max) { document.querySelectorAll('.qchip[data-max]').forEach(o => { if (o !== c) o.classList.remove('on'); }); document.getElementById('f-max-price').value = on ? c.dataset.max : ''; }
    if (c.dataset.sort) document.getElementById('f-sort').value = on ? c.dataset.sort : '';
    if (c.dataset.chef) document.getElementById('f-chef').checked = on;
    if (c.dataset.spicy) document.getElementById('f-spicy').checked = on;
    loadMenu();
});

window.__firstLoad = true;
loadSubcategoryChips().then(() => { window.__firstLoad = false; loadMenu(); });
</script>
