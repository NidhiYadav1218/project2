/**
 * assets/js/app.js
 * Shared helpers used across customer pages.
 */

function debounce(fn, delay = 350) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
}

/* tell the server what the visitor did (shown to the owner in Admin -> Customer activity) */
window.SMActivity = {
    log(action, detail, ref) {
        try {
            const url = ((window.SM && SM.base) || '..') + '/api/activity_api.php';
            const body = JSON.stringify({ action, detail: detail || '', ref: ref || '' });
            if (navigator.sendBeacon) { navigator.sendBeacon(url, new Blob([body], { type: 'application/json' })); }
            else { fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, keepalive: true }); }
        } catch (e) { }
    }
};

async function fetchJSON(url, options = {}) {
    const res = await fetch(url, options);
    return res.json();
}


/* ===== Dish name split: English / local (foreign) / native script =====
 * name may be "Local Name (English Translation)" (Korean/Japanese/some
 * Italian) or just the local name with a separate item.english_name
 * column (Mexican, most Italian) or already an English-friendly name
 * with no translation needed at all (Indian, Pizza Margherita, ...). */
function splitDishName(item) {
    let english = item.english_name || null;
    let local = item.name;
    const m = /^(.*)\s\(([^()]+)\)\s*$/.exec(item.name || '');
    if (m) { local = m[1].trim(); if (!english) english = m[2].trim(); }
    if (!english) english = item.name;
    const native = (item.native_name && item.native_name !== item.name) ? item.native_name : null;
    return { english, local: local !== english ? local : null, native };
}

/* ===== Sound (Web Audio, no files needed) ===== */
const SMSound = (() => {
    let ctx = null;
    const isOn = () => localStorage.getItem('smartmenu_sound') !== 'off';
    function tone(freq, start, dur, type = 'sine', vol = 0.18) {
        const o = ctx.createOscillator(), g = ctx.createGain();
        o.type = type; o.frequency.value = freq;
        g.gain.setValueAtTime(0, ctx.currentTime + start);
        g.gain.linearRampToValueAtTime(vol, ctx.currentTime + start + 0.02);
        g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + dur);
        o.connect(g); g.connect(ctx.destination);
        o.start(ctx.currentTime + start); o.stop(ctx.currentTime + start + dur + 0.05);
    }
    function play(kind) {
        if (!isOn()) return;
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
            if (ctx.state === 'suspended') ctx.resume();
            if (kind === 'like')  { tone(659, 0, 0.18); tone(880, 0.09, 0.22); tone(1319, 0.18, 0.35, 'triangle', 0.12); }
            if (kind === 'unlike'){ tone(440, 0, 0.16, 'sine', 0.12); }
            if (kind === 'cart')  { tone(523, 0, 0.12); tone(784, 0.1, 0.25); }
            if (kind === 'click') { tone(700, 0, 0.07, 'sine', 0.1); }
        } catch (e) { }
    }
    function refreshBtn() { const b = document.getElementById('sound-toggle'); if (b) b.textContent = isOn() ? '🔊' : '🔇'; }
    document.addEventListener('DOMContentLoaded', () => {
        refreshBtn();
        const b = document.getElementById('sound-toggle');
        if (b) b.addEventListener('click', () => { localStorage.setItem('smartmenu_sound', isOn() ? 'off' : 'on'); refreshBtn(); play('like'); });
    });
    return { play };
})();


/* ===== Click sound for every button on the site ===== */
document.addEventListener('click', function (e) {
    const el = e.target.closest('button, .btn, input[type="submit"], input[type="button"]');
    if (!el || el.classList.contains('fav-toggle') || el.id === 'sound-toggle') return;
    SMSound.play('click');
}, true);

/* ===== Heart animation ===== */
function heartBurst(btn) {
    btn.classList.remove('pop'); void btn.offsetWidth; btn.classList.add('pop');
    const r = btn.getBoundingClientRect();
    for (let i = 0; i < 9; i++) {
        const h = document.createElement('span');
        h.className = 'heart-particle';
        h.textContent = ['❤️', '💖', '💗', '❤'][i % 4];
        const ang = (Math.PI * 2 * i) / 9, dist = 40 + Math.random() * 30;
        h.style.left = (r.left + r.width / 2) + 'px';
        h.style.top = (r.top + r.height / 2) + 'px';
        h.style.setProperty('--dx', Math.cos(ang) * dist + 'px');
        h.style.setProperty('--dy', (Math.sin(ang) * dist - 30) + 'px');
        document.body.appendChild(h);
        setTimeout(() => h.remove(), 900);
    }
}
function setHeart(btn, on) {
    const txt = on ? '❤️' : '🤍';
    if (btn.classList.contains('active') !== on) btn.classList.toggle('active', on);
    if (btn.textContent.trim() !== txt) btn.textContent = txt;   // only touch the DOM when something changed
}

/* ===== Favorites: server for logged-in users, localStorage for guests ===== */
const GUEST_KEY = 'smartmenu_guest_favs';
const guestFavs = () => { try { return JSON.parse(localStorage.getItem(GUEST_KEY)) || []; } catch (e) { return []; } };

async function toggleFavorite(menuItemId, btnEl) {
    const id = Number(menuItemId);
    let now;
    if (window.SM && SM.loggedIn) {
        try {
            const data = await fetchJSON(SM.base + '/api/profile_api.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'toggle_favorite', menu_item_id: id })
            });
            if (!data.success) return;
            now = data.is_favorite;
        } catch (e) { console.error('Favorite toggle failed', e); return; }
    } else {
        let list = guestFavs();
        now = !list.includes(id);
        list = now ? [...list, id] : list.filter(x => x !== id);
        localStorage.setItem(GUEST_KEY, JSON.stringify(list));
    }
    setHeart(btnEl, now);
    if (now) { heartBurst(btnEl); SMSound.play('like'); } else { SMSound.play('unlike'); }
}

// guests: paint saved hearts (also for cards injected later by AJAX)
function paintGuestHearts(root = document) {
    if (window.SM && SM.loggedIn) return;
    const list = guestFavs();
    root.querySelectorAll('.fav-toggle').forEach(b => setHeart(b, list.includes(Number(b.dataset.id))));
}
// after login: push guest likes to the account
async function syncGuestFavs() {
    if (!(window.SM && SM.loggedIn)) return;
    const list = guestFavs();
    if (!list.length) return;
    try {
        await fetchJSON(SM.base + '/api/profile_api.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'sync_favorites', ids: list })
        });
        localStorage.removeItem(GUEST_KEY);
    } catch (e) { }
}
document.addEventListener('DOMContentLoaded', () => {
    syncGuestFavs(); paintGuestHearts();
    if (!(window.SM && SM.loggedIn)) {
        // repaint hearts only when new cards are added (AJAX grids); debounced so it can never loop
        let t = null;
        new MutationObserver(muts => {
            if (!muts.some(m => [...m.addedNodes].some(n => n.nodeType === 1 && (n.matches('.food-card, .fav-toggle') || n.querySelector('.fav-toggle'))))) return;
            clearTimeout(t); t = setTimeout(() => paintGuestHearts(), 60);
        }).observe(document.body, { childList: true, subtree: true });
    }
});

document.addEventListener('click', (e) => {
    const favBtn = e.target.closest('.fav-toggle');
    if (favBtn) {
        e.preventDefault();
        e.stopPropagation();
        toggleFavorite(favBtn.dataset.id, favBtn);
    }
});

/**
 * 3D tilt-card interaction. Applies to every .card / .food-card /
 * .category-card / .offer-card on the page, including ones injected
 * later via AJAX (menu.php / search.php re-render their grids), since
 * we bind on mouseenter via event delegation rather than per-element.
 */
(function () {
    const MAX_TILT = 6; // degrees
    const LIFT = 10;    // px translateZ on hover
    const SEL = '.card, .food-card, .category-card, .offer-card';
    let current = null;

    // Layout box that ignores CSS transforms (getBoundingClientRect() includes the tilt,
    // which made the card measure itself while rotated and spiral out of control).
    function layoutRect(el) {
        let x = 0, y = 0, n = el;
        while (n) { x += n.offsetLeft - (n !== el && n !== document.body ? n.scrollLeft : 0); y += n.offsetTop - (n !== el && n !== document.body ? n.scrollTop : 0); n = n.offsetParent; }
        return { left: x - window.scrollX, top: y - window.scrollY, width: el.offsetWidth, height: el.offsetHeight };
    }
    function reset(card) {
        if (!card) return;
        card.style.setProperty('--rx', '0deg'); card.style.setProperty('--ry', '0deg');
        card.style.setProperty('--tz', '0px');  card.style.setProperty('--sc', '1');
    }
    function handleMove(e) {
        const card = e.target.closest ? e.target.closest(SEL) : null;
        if (card !== current) { reset(current); current = card; }
        if (!card) return;
        const r = layoutRect(card);
        if (!r.width || !r.height) return;
        const px = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
        const py = Math.min(1, Math.max(0, (e.clientY - r.top) / r.height));
        card.style.setProperty('--rx', ((0.5 - py) * MAX_TILT * 2).toFixed(2) + 'deg');
        card.style.setProperty('--ry', ((px - 0.5) * MAX_TILT * 2).toFixed(2) + 'deg');
        card.style.setProperty('--tz', LIFT + 'px');
        card.style.setProperty('--sc', '1.01');
        card.classList.add('tilt');
    }
    // Only enable on devices with a real pointer
    if (window.matchMedia('(pointer: fine)').matches) {
        document.addEventListener('mousemove', handleMove, { passive: true });
        document.addEventListener('mouseleave', () => { reset(current); current = null; });
        window.addEventListener('scroll', () => { reset(current); current = null; }, { passive: true });
        window.addEventListener('blur', () => { reset(current); current = null; });
    }
})();;
