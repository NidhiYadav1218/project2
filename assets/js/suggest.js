/* assets/js/suggest.js — "Goes well with…" for every dish.
 *  - bottom sheet right after a dish is added to the cart (menu / dish page)
 *  - strip "Complete your meal" on the cart page, and cards on every dish page
 */
const SMSuggest = (() => {
    const base = () => ((window.SM && SM.base) || '..');
    const ids = () => { try { return (JSON.parse(localStorage.getItem('smartmenu_cart')) || []).filter(i => i.type === 'item').map(i => i.id); } catch (e) { return []; } };
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    async function fetchFor(list, last, limit) {
        if (!list.length) return [];
        try { const r = await fetch(base() + '/api/suggest_api.php?ids=' + list.join(',') + '&last=' + (last || 0) + '&limit=' + (limit || 3), { cache: 'no-store' }); return (await r.json()).items || []; } catch (e) { return []; }
    }
    function card(i) {
        return `<div class="sg-card"><span class="sg-ic">${i.icon}</span><div class="sg-tx"><b>${esc(i.name)}</b><small>${esc(i.reason)}</small></div>
            <div class="sg-pr">₹${Math.round(i.price)}</div><button type="button" class="btn btn-primary btn-sm" data-sg-add='${esc(JSON.stringify({ type: 'item', id: i.id, name: i.name, price: i.price }))}'>Add</button></div>`;
    }
    function wire(root, after) {
        root.querySelectorAll('[data-sg-add]').forEach(b => b.onclick = () => {
            const it = JSON.parse(b.getAttribute('data-sg-add'));
            Cart.add(Object.assign({ qty: 1, fromSuggest: true }, it));
            if (window.SMActivity) SMActivity.log('suggestion_added', 'Added suggested ' + it.name);
            b.textContent = 'Added ✓'; b.disabled = true;
            if (after) after();
        });
    }
    async function strip(el) {
        if (!el) return; const list = ids(); const items = await fetchFor(list, list[list.length - 1], 3);
        if (!items.length) { el.innerHTML = ''; return; }
        el.innerHTML = '<div class="card glass-strong"><h4>✨ Complete your meal</h4><div class="sg-list">' + items.map(card).join('') + '</div></div>';
        wire(el, () => { if (typeof render === 'function') setTimeout(render, 150); });
    }
    let lastShown = 0;
    async function sheet(added) {
        const p = location.pathname; if (/cart\.php|pay\.php|track\.php|invoice\.php/.test(p)) return;
        if (Date.now() - lastShown < 45000 || sessionStorage.getItem('sg_off') === '1') return;
        const items = await fetchFor(ids(), added.id, 3); if (!items.length) return;
        lastShown = Date.now();
        document.querySelectorAll('.sg-sheet').forEach(x => x.remove());
        const s = document.createElement('div'); s.className = 'sg-sheet';
        s.innerHTML = `<div class="sg-head"><div><b>Nice choice! 😋</b><small>${esc(added.name)} goes well with…</small></div><button type="button" class="sg-x" aria-label="Close">✕</button></div>
            <div class="sg-list">${items.map(card).join('')}</div>
            <div class="sg-foot"><a class="btn btn-outline btn-sm" href="${base()}/customer/cart.php">View cart</a><button type="button" class="btn btn-outline btn-sm" data-off>No more suggestions</button></div>`;
        document.body.appendChild(s); requestAnimationFrame(() => s.classList.add('on'));
        const close = () => { s.classList.remove('on'); setTimeout(() => s.remove(), 250); };
        s.querySelector('.sg-x').onclick = close; s.querySelector('[data-off]').onclick = () => { sessionStorage.setItem('sg_off', '1'); close(); };
        wire(s); setTimeout(close, 14000);
    }
    window.addEventListener('cart:added', e => { const it = e.detail || {}; if (it.fromSuggest || it.type !== 'item') return; setTimeout(() => sheet(it), 700); });
    return { strip, wire };
})();
