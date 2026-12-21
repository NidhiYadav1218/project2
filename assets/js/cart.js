/* assets/js/cart.js — simple browser cart (localStorage), works for dishes and combos */
const Cart = (() => {
    // one saved cart per user: hidden while logged out, restored when that user logs in again
    const guest = () => window.SM && !SM.loggedIn;
    const key = () => 'smartmenu_cart_' + ((window.SM && SM.userId) || window.SM_USER_ID || 'u');
    const read = () => {
        if (guest()) return [];
        try { return JSON.parse(localStorage.getItem(key())) || []; } catch (e) { return []; }
    };
    const write = list => { if (guest()) return; localStorage.setItem(key(), JSON.stringify(list)); badge(); };
    function badge() {
        const n = read().reduce((s, i) => s + i.qty, 0);
        document.querySelectorAll('#cart-badge').forEach(b => { b.textContent = n || ''; b.dataset.n = n; });
    }
    function needLogin(item) {
        try { localStorage.setItem('smartmenu_pending', JSON.stringify(item)); } catch (e) { }
        const base = (window.SM && SM.base) || '..';
        const next = encodeURIComponent(location.pathname + location.search);
        const m = document.createElement('div');
        m.className = 'login-modal';
        m.innerHTML = `<div class="login-modal-box">
            <div style="font-size:2.4rem">🔐</div>
            <h3>Login to add to cart</h3>
            <p>You can browse everything freely. Please log in or create an account to order — <b>${String(item.name).replace(/</g, '&lt;')}</b> will be added automatically after you log in.</p>
            <div style="display:flex;gap:10px;justify-content:center;margin-top:16px;flex-wrap:wrap">
                <a class="btn btn-primary" href="${base}/auth/login.php?next=${next}">Login</a>
                <a class="btn btn-outline" href="${base}/auth/register.php">Register</a>
                <button class="btn btn-outline" data-close>Maybe later</button>
            </div></div>`;
        m.addEventListener('click', e => { if (e.target === m || e.target.hasAttribute('data-close')) m.remove(); });
        document.body.appendChild(m);
    }
    function add(item) {      // {type,id,name,price,qty,note}
        if (window.SM && !SM.loggedIn) { needLogin(item); return; }
        if (typeof SMSound !== 'undefined') SMSound.play('cart');
        const list = read();
        const key = item.type + ':' + item.id + ':' + (item.note || '');
        const found = list.find(i => i.key === key);
        if (found) found.qty += item.qty || 1;
        else list.push({ ...item, key, qty: item.qty || 1 });
        write(list);
        window.dispatchEvent(new CustomEvent('cart:added', { detail: item }));
        if (window.SMActivity) SMActivity.log('add_to_cart', (item.qty || 1) + ' × ' + item.name + ' (₹' + item.price + ')');
        toast(item.name + ' added to cart');
    }
    function setQty(key, qty) {
        const it = read().find(i => i.key === key);
        if (window.SMActivity && it && qty <= 0) SMActivity.log('remove_from_cart', 'Removed ' + it.name);
        write(read().map(i => i.key === key ? { ...i, qty } : i).filter(i => i.qty > 0));
    }
    function clear(silent) { if (window.SMActivity && !silent && read().length) SMActivity.log('cart_cleared', 'Emptied the cart (' + read().length + ' line(s))'); write([]); }
    function total() { return read().reduce((s, i) => s + i.price * i.qty, 0); }
    function toast(msg) {
        const t = document.createElement('div');
        t.textContent = '🛒 ' + msg;
        t.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#a855f7;color:#fff;padding:12px 20px;border-radius:12px;z-index:9999;font-size:.9rem;box-shadow:0 10px 30px rgba(0,0,0,.4)';
        document.body.appendChild(t); setTimeout(() => t.remove(), 1800);
    }
    document.addEventListener('DOMContentLoaded', () => {
        try { localStorage.removeItem('smartmenu_cart'); } catch (e) { }   // old shared cart key from the previous version
        badge();
        // finish an add-to-cart that was interrupted by login
        if (window.SM && SM.loggedIn) {
            try {
                const p = JSON.parse(localStorage.getItem('smartmenu_pending'));
                if (p) { localStorage.removeItem('smartmenu_pending'); add(p); }
            } catch (e) { }
        }
    });
    return { read, add, setQty, clear, total, badge };
})();