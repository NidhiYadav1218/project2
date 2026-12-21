<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";

$favRows = $pdo->prepare("SELECT menu_item_id FROM favorites WHERE customer_id = ?");
$favRows->execute([$customerId]);
$favIds = array_column($favRows->fetchAll(), 'menu_item_id');

$initialQuery = $_GET['q'] ?? '';
if (trim($initialQuery) !== '') log_activity($pdo, 'search', 'Searched for "' . mb_substr(trim($initialQuery), 0, 60) . '"');

$pageTitle = "Search";
$basePath = "..";
$activePage = "search";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Search Dishes</div>

    <div class="field" style="max-width:520px;">
        <input type="text" id="search-input" placeholder="Try 'Paneer', 'Dosa', 'Spicy'..." value="<?= htmlspecialchars($initialQuery) ?>" autofocus>
    </div>

    <div class="results-bar">
        <span class="results-count" id="results-count"></span>
    </div>
    <div class="grid grid-3" id="search-results"></div>
</div>

<?php include "../includes/footer.php"; ?>

<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>
<script>
const favIds = <?= json_encode($favIds) ?>;
const foodTypeBadge = { veg: ['🟢','badge-veg'], jain: ['🌿','badge-veg'], vegan: ['🥦','badge-veg'], nonveg: ['🔴','badge-nonveg'] };

function foodCardHTML(item) {
    const isFav = favIds.includes(item.id);
    const originTag = item.origin_region ? `<span class="tag-pill">📍 ${item.origin_region}</span>` : '';
    const { english, local, native } = splitDishName(item);
    const nativeName = local ? `<p class="native-name">${local}${native ? ' · ' + native : ''}</p>` : (native ? `<p class="native-name">${native}</p>` : '');
    const iconKey = foodIconKeyForItem(item.category_name, item.subcategory);
    const desc = (item.description || '').slice(0, 55);
    return `
    <a href="item-details.php?id=${item.id}" class="card food-card">
        <button class="fav-toggle ${isFav ? 'active' : ''}" data-id="${item.id}">${isFav ? '❤️' : '🤍'}</button>
        <div class="viewer-stage" data-item-id="${item.id}" data-icon-key="${iconKey}"></div>
        <h3>${english}</h3>
        ${nativeName}
        <p class="desc">${desc}${desc.length === 55 ? '...' : ''}</p>
        <div class="tags">${originTag}</div>
        <div class="food-meta">
            <span class="price">₹${Number(item.price).toFixed(0)}</span>
            <span class="rating">🔥 ${item.popularity}</span>
        </div>
    </a>`;
}

async function runSearch(q) {
    const resultsEl = document.getElementById('search-results');
    const countEl = document.getElementById('results-count');

    if (!q.trim()) {
        resultsEl.innerHTML = '<div class="empty-state"><div class="emoji">🔎</div><p>Start typing to search the menu.</p></div>';
        countEl.textContent = '';
        return;
    }

    resultsEl.innerHTML = '<div class="spinner"></div>';
    const res = await fetch('../api/search_api.php?q=' + encodeURIComponent(q));
    const data = await res.json();

    if (!data.items || data.items.length === 0) {
        resultsEl.innerHTML = '<div class="empty-state"><div class="emoji">🍽️</div><p>No dishes found for "' + q + '".</p></div>';
        countEl.textContent = '0 results';
        return;
    }

    countEl.textContent = data.count + ' result' + (data.count === 1 ? '' : 's') + ' for "' + q + '"';
    resultsEl.innerHTML = data.items.map(foodCardHTML).join('');
    initAllMiniViewers(resultsEl);
}

const searchInput = document.getElementById('search-input');
const debouncedSearch = debounce(() => runSearch(searchInput.value), 350);
searchInput.addEventListener('input', debouncedSearch);

if (searchInput.value.trim()) runSearch(searchInput.value);
else document.getElementById('search-results').innerHTML = '<div class="empty-state"><div class="emoji">🔎</div><p>Start typing to search the menu.</p></div>';
</script>
