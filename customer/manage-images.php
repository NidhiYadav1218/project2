<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";

$items = $pdo->query("
    SELECT m.id, m.name, c.name AS cat, (SELECT COUNT(*) FROM menu_item_media x WHERE x.menu_item_id = m.id) AS n
    FROM menu_items m JOIN categories c ON c.id = m.category_id
    WHERE c.status = 'active' ORDER BY c.sort_order, m.subcategory, m.name
")->fetchAll();
try {
    $combos = $pdo->query("SELECT c.id, c.name, (SELECT COUNT(*) FROM combo_media x WHERE x.combo_id = c.id) AS n FROM combos c WHERE c.status = 1")->fetchAll();
} catch (PDOException $e) { $combos = []; }

$pageTitle = "Manage Images";
$basePath = "..";
$activePage = "";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Upload Images <span class="tag">3D / 360°</span></div>
    <div class="card" style="max-width:640px;">
        <p style="color:var(--text-dim);margin-bottom:14px;line-height:1.6;">
            Pick a dish or combo, then choose photos. <strong>1 photo</strong> = 3D tilt view.
            <strong>2+ photos</strong> (shot in a circle, named in order e.g. <code>dish-01.jpg, dish-02.jpg…</code>) = full 360° spin.
        </p>
        <div class="field">
            <label>Type</label>
            <select id="u-type"><option value="item">Dish</option><option value="combo">Combo</option></select>
        </div>
        <div class="field">
            <label>Choose</label>
            <select id="u-id"></select>
        </div>
        <div class="field">
            <label>Photos (JPG / PNG / WEBP)</label>
            <input type="file" id="u-files" accept="image/jpeg,image/png,image/webp" multiple>
        </div>
        <div style="display:flex;gap:10px;">
            <button class="btn btn-primary" id="u-go">Upload</button>
            <button class="btn btn-danger" id="u-clear">Remove all photos</button>
        </div>
        <p id="u-msg" style="margin-top:12px;"></p>
    </div>
</div>
<?php include "../includes/footer.php"; ?>
<script>
const DATA = { item: <?= json_encode($items) ?>, combo: <?= json_encode($combos) ?> };
const typeEl = document.getElementById('u-type'), idEl = document.getElementById('u-id'), msg = document.getElementById('u-msg');
function fill() {
    idEl.innerHTML = DATA[typeEl.value].map(x =>
        `<option value="${x.id}">${x.cat ? x.cat + ' — ' : ''}${x.name.replace(/</g,'&lt;')} (${x.n} photos)</option>`).join('');
}
typeEl.addEventListener('change', fill); fill();

async function send(fd) {
    msg.textContent = 'Working…';
    try {
        const r = await fetch('../api/upload_media_api.php', { method: 'POST', body: fd });
        const d = await r.json();
        msg.style.color = d.success ? 'var(--success)' : 'var(--error)';
        msg.textContent = d.message + (d.skipped && d.skipped.length ? ' · skipped: ' + d.skipped.join(', ') : '');
    } catch (e) { msg.style.color = 'var(--error)'; msg.textContent = 'Upload failed'; }
}
document.getElementById('u-go').addEventListener('click', () => {
    const files = document.getElementById('u-files').files;
    if (!files.length) { msg.textContent = 'Choose at least one photo'; return; }
    const fd = new FormData();
    fd.append('type', typeEl.value); fd.append('id', idEl.value);
    [...files].forEach(f => fd.append('images[]', f));
    send(fd);
});
document.getElementById('u-clear').addEventListener('click', () => {
    if (!confirm('Remove all photos for this one?')) return;
    const fd = new FormData();
    fd.append('type', typeEl.value); fd.append('id', idEl.value); fd.append('action', 'clear');
    send(fd);
});
</script>
