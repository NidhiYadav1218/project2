<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";   // guests may open the cart; login is asked only at "Place Order"
$tables = []; try { foreach (table_board($pdo) as $__t) $tables[] = $__t; } catch (PDOException $e) { }
$cfg = [
    'tax' => (float) setting($pdo, 'tax_percent', 5),
    'service' => (float) setting($pdo, 'service_charge_percent', 0),
    'table' => (int) ($_SESSION['table_no'] ?? 0),
    'accepting' => setting($pdo, 'accepting_orders', '1') === '1',
    'upi' => setting($pdo, 'upi_id', '') !== '',
];
$pageTitle = "Cart & Checkout";
$basePath = "..";
$activePage = "cart";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Your Cart <span class="tag">Checkout</span></div>
    <?php if (!$cfg['accepting']): ?><div class="alert alert-error">The kitchen is not accepting new orders right now. You can still browse the menu.</div><?php endif; ?>
    <div id="cart-root"></div>
    <div id="cart-suggest" class="suggest-strip" style="margin-top:16px;"></div>
</div>
<?php include "../includes/footer.php"; ?>
<script>
const CFG = <?= json_encode($cfg) ?>;
const TABLES = <?= json_encode($tables) ?>;
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let coupon = { code: '', percent: 0, title: '' };
let opt = { type: 'dine_in', table: CFG.table || 0, pay: 'upi', note: '', tip: 0, usePts: false };
let info = { points: 0, point_value: 0.25, max_percent: 20, tip_options: [0, 5, 10] };   // loaded from the server for logged-in customers
let eta = 0;
const NOTE_CHIPS = ['Less spicy', 'No onion', 'No garlic', 'Jain', 'Extra napkins', 'Pack separately', 'Serve together'];

async function api(payload) {
    const r = await fetch('../api/order_api.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(payload) });
    return r.json();
}
function totals() {
    const r2 = x => Math.round(x * 100) / 100;
    const sub = Cart.total(), disc = r2(sub * coupon.percent / 100);
    const room = Math.max(0, sub - disc) * info.max_percent / 100;
    const ptsMax = info.point_value > 0 ? Math.max(0, Math.min(info.points, Math.floor(room / info.point_value))) : 0;
    const ptsUsed = opt.usePts ? ptsMax : 0, ptsDisc = r2(ptsUsed * info.point_value);
    const taxable = Math.max(0, sub - disc - ptsDisc);
    const tax = r2(taxable * CFG.tax / 100), svc = r2(taxable * CFG.service / 100), tip = r2(sub * opt.tip / 100);
    return { sub, disc, ptsMax, ptsUsed, ptsDisc, tax, svc, tip, total: r2(taxable + tax + svc + tip) };
}
async function loadExtras() {
    if (window.SM && SM.loggedIn) { try { const d = await api({ action: 'checkout_info' }); if (d.success) { info = d; render(); } } catch (e) { } }
}
let etaTimer;
function refreshEta() {
    clearTimeout(etaTimer);
    etaTimer = setTimeout(async () => { const l = Cart.read(); if (!l.length || !(window.SM && SM.loggedIn)) return; try { const d = await api({ action: 'estimate', items: l.map(i => ({ type: i.type, id: i.id, qty: i.qty })) }); if (d.success && d.eta !== eta) { eta = d.eta; const el = document.getElementById('eta-line'); if (el) el.textContent = '⏱ Ready in about ' + eta + ' min'; } } catch (e) { } }, 300);
}

let __sgKey = '';
function render(msgHtml = '') {
    const list = Cart.read(), root = document.getElementById('cart-root');
    const sg = document.getElementById('cart-suggest'), home = root.parentNode;
    if (sg && sg.parentNode !== home) home.appendChild(sg);   // park it outside #cart-root so re-rendering doesn't destroy it
    const __k = list.map(i => i.id).join(','); if (__k !== __sgKey) { __sgKey = __k; if (window.SMSuggest) SMSuggest.strip(document.getElementById('cart-suggest')); else window.addEventListener('load', () => SMSuggest && SMSuggest.strip(document.getElementById('cart-suggest'))); }
    if (!list.length) {
        root.innerHTML = msgHtml + '<div class="empty-state glass"><div class="emoji">🛒</div><p>Your cart is empty.</p><a class="btn btn-primary" href="categories.php">Browse the menu</a></div>';
        return;
    }
    const t = totals();
    const tableOpts = TABLES.map(x => `<option value="${x.table_no}" ${opt.table == x.table_no ? 'selected' : ''} ${(x.state !== 'free' && !x.mine) ? 'disabled' : ''}>${esc(x.label)} · ${x.seats} seats${(x.state !== 'free' && !x.mine) ? ' — ' + (x.state === 'busy' ? 'in use' : x.state) : ''}</option>`).join('');
    root.innerHTML = msgHtml + `
    <div class="checkout-grid">
      <div id="cart-left">
        ${list.map(i => `
        <div class="card cart-line">
            <div style="flex:1;min-width:160px;">
                <h3>${esc(i.name)} ${i.type === 'combo' ? '<span class="tag-pill">Combo</span>' : ''}</h3>
                ${i.note ? `<p class="muted">${esc(i.note)}</p>` : ''}
                <span class="price">₹${Number(i.price).toFixed(0)}</span>
            </div>
            <div class="qty-selector">
                <button data-k="${esc(i.key)}" data-d="-1">−</button><span>${i.qty}</span><button data-k="${esc(i.key)}" data-d="1">+</button>
            </div>
            <strong>₹${(i.price * i.qty).toFixed(0)}</strong>
        </div>`).join('')}
        <div class="card" style="margin-top:12px;">
            <h4 style="margin-bottom:8px;">📝 Note for the kitchen</h4>
            <textarea id="note" class="glass-input" rows="2" maxlength="250" placeholder="Less spicy, no onion, allergy info…">${esc(opt.note)}</textarea>
            <div class="note-chips">${NOTE_CHIPS.map(c => `<button type="button" class="qchip ${opt.note.includes(c) ? 'on' : ''}" data-chip="${esc(c)}">${esc(c)}</button>`).join('')}</div>
        </div>
        <div style="margin-top:12px;"><button class="btn btn-outline" id="clear-cart">Clear cart</button></div>
      </div>

      <aside class="checkout-side">
        <div class="card glass-strong">
            <h4>How will you eat?</h4>
            <div class="seg" id="seg-type">
                <button data-type="dine_in" class="${opt.type === 'dine_in' ? 'on' : ''}">🪑 Dine-in</button>
                <button data-type="takeaway" class="${opt.type === 'takeaway' ? 'on' : ''}">🛍️ Takeaway</button>
            </div>
            ${opt.type === 'dine_in' ? `<select id="table-sel" class="glass-input" style="margin-top:12px;"><option value="0">Select your table…</option>${tableOpts}</select>
                ${CFG.table ? `<p class="muted" style="margin-top:6px;">✅ Table detected from your QR code.</p>` : ''}` : ''}
        </div>

        <div class="card glass-strong">
            <h4>Payment</h4>
            <p class="muted" style="margin-top:6px">After you place the order you choose how to pay on the next step: <b>UPI</b>, <b>Card</b> or <b>at the counter</b>.</p>
        </div>

        <div class="card glass-strong">
            <h4>💝 Tip the team <small class="muted">(optional)</small></h4>
            <div class="seg" id="seg-tip">${info.tip_options.map(p => `<button data-tip="${p}" class="${opt.tip === p ? 'on' : ''}">${p ? p + '%' : 'No tip'}</button>`).join('')}</div>
        </div>
        ${(window.SM && SM.loggedIn && info.points > 0 && t.ptsMax > 0) ? `<div class="card glass-strong"><label class="pts-row"><input type="checkbox" id="use-pts" ${opt.usePts ? 'checked' : ''}> <span>⭐ Use <b>${t.ptsMax}</b> loyalty points <small class="muted">(you have ${info.points}) — saves ₹${(t.ptsMax * info.point_value).toFixed(0)}</small></span></label></div>` : ''}

        <div class="card glass-strong">
            <div class="coupon-row">
                <input id="coupon-input" placeholder="Coupon code (try TODAY20)" value="${esc(coupon.code)}">
                <button class="btn btn-outline" id="apply-coupon">Apply</button>
            </div>
            <p id="coupon-msg" style="font-size:.82rem;margin-top:8px;color:var(--success)">${coupon.percent ? '✅ ' + esc(coupon.title) + ' applied (' + coupon.percent + '% off)' : ''}</p>
            <div style="margin-top:12px">
                <div class="sum-line"><span>Subtotal</span><span>₹${t.sub.toFixed(0)}</span></div>
                ${t.disc ? `<div class="sum-line"><span>Discount</span><span>− ₹${t.disc.toFixed(0)}</span></div>` : ''}
                ${t.ptsDisc ? `<div class="sum-line"><span>Loyalty points (${t.ptsUsed})</span><span>− ₹${t.ptsDisc.toFixed(0)}</span></div>` : ''}
                ${CFG.tax ? `<div class="sum-line"><span>GST (${CFG.tax}%)</span><span>₹${t.tax.toFixed(2)}</span></div>` : ''}
                ${CFG.service ? `<div class="sum-line"><span>Service charge (${CFG.service}%)</span><span>₹${t.svc.toFixed(2)}</span></div>` : ''}
                ${t.tip ? `<div class="sum-line"><span>Tip (${opt.tip}%)</span><span>₹${t.tip.toFixed(0)}</span></div>` : ''}
                <div class="sum-line total"><span>Total</span><span>₹${t.total.toFixed(0)}</span></div>
                <div class="sum-line"><span>Points you'll earn when completed</span><span>+${Math.floor(t.total / 10)}</span></div>
                <p class="muted" id="eta-line" style="margin-top:6px">${eta ? '⏱ Ready in about ' + eta + ' min' : ''}</p>
            </div>
            <button class="btn btn-primary" id="checkout" style="width:100%;margin-top:14px;" ${CFG.accepting ? '' : 'disabled'}>Place order &amp; continue to payment · ₹${t.total.toFixed(0)}</button>
        </div>
      </aside>
    </div>`;
    const slot = document.getElementById('cart-left'); if (sg && slot) slot.appendChild(sg);   // suggestions fill the empty space under the cart items
    refreshEta();
}
document.addEventListener('input', e => { if (e.target.id === 'note') opt.note = e.target.value; });
document.addEventListener('change', e => {
    if (e.target.id === 'use-pts') { opt.usePts = e.target.checked; render(); return; }
    if (e.target.id === 'table-sel') opt.table = Number(e.target.value);
    if (e.target.name === 'pay') { opt.pay = e.target.value; render(); }
});
document.addEventListener('click', async e => {
    const b = e.target.closest('[data-k]');
    if (b) { const it = Cart.read().find(i => i.key === b.dataset.k); Cart.setQty(b.dataset.k, it.qty + Number(b.dataset.d)); render(); return; }
    const chip = e.target.closest('[data-chip]');
    if (chip) { const c = chip.dataset.chip; const parts = opt.note.split(',').map(x => x.trim()).filter(Boolean); const i = parts.indexOf(c); if (i >= 0) parts.splice(i, 1); else parts.push(c); opt.note = parts.join(', ').slice(0, 250); render(); return; }
    const tipB = e.target.closest('#seg-tip button'); if (tipB) { opt.tip = Number(tipB.dataset.tip); render(); return; }
    const seg = e.target.closest('#seg-type button'); if (seg) { opt.type = seg.dataset.type; render(); return; }
    if (e.target.id === 'clear-cart') { Cart.clear(); coupon = { code:'', percent:0, title:'' }; render(); }
    if (e.target.id === 'apply-coupon') {
        const code = document.getElementById('coupon-input').value.trim();
        const d = await api({ action: 'apply_coupon', code });
        if (d.success) { coupon = { code: code.toUpperCase(), percent: d.percent, title: d.title }; render(); }
        else { coupon = { code:'', percent:0, title:'' }; render(); const m = document.getElementById('coupon-msg'); m.style.color = 'var(--error)'; m.textContent = '❌ ' + d.message; }
    }
    if (e.target.id === 'checkout') {
        if (!(window.SM && SM.loggedIn)) {   // paying is the moment login/register is required
            location.href = '../auth/login.php?next=' + encodeURIComponent(location.pathname + location.search);
            return;
        }
        if (opt.type === 'dine_in' && !opt.table) { alert('Please select your table first (or choose Takeaway).'); return; }
        if (window.SMActivity) SMActivity.log('checkout_click', 'Pressed Place order · ₹' + totals().total.toFixed(0));
        e.target.disabled = true; e.target.textContent = 'Placing…';
        const d = await api({ action: 'place_order', coupon: coupon.code, order_type: opt.type, table_no: opt.table, payment_method: 'upi', note: opt.note, tip_percent: opt.tip, use_points: opt.usePts ? totals().ptsUsed : 0,
            items: Cart.read().map(i => ({ type: i.type, id: i.id, qty: i.qty, price: i.price, note: i.note })) });
        if (d.success) {
            Cart.clear(true); SMSound.play('like');
            location.href = 'pay.php?new=1&code=' + encodeURIComponent(d.order_code);
        } else if (d.login) { location.href = '../auth/login.php?next=' + encodeURIComponent(location.pathname + location.search);
        } else { alert(d.message || 'Could not place order'); render(); }
    }
});
render();
loadExtras();
</script>