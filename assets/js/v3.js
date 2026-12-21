/* assets/js/v3.js — v3 customer-side features. Loaded (deferred) by includes/footer.php on every customer page.
   Each block is independent, so one failing feature can never break the others. */
(function () {
    'use strict';
    var SM = window.SM || {};
    var base = SM.base || '..';
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var store = {
        get: function (k, d) { try { var v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } },
        set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { } },
        json: function (k, d) { try { return JSON.parse(localStorage.getItem(k)) || d; } catch (e) { return d; } }
    };
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function toast(msg, icon) {
        var t = document.createElement('div'); t.className = 'v3-toast'; t.setAttribute('role', 'status'); t.textContent = (icon || '') + ' ' + msg;
        document.body.appendChild(t); setTimeout(function () { t.classList.add('out'); }, 2400); setTimeout(function () { t.remove(); }, 2900);
    }
    window.SMToast = toast;
    function api(path, body) {
        return fetch(base + '/api/' + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}), credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    window.SMApi = api;

    /* 1. the cart belongs to ONE account: clear it when a different person logs in on this device */
    (function () {
        try {
            var owner = store.get('smartmenu_cart_owner', '');
            if (SM.userId) {
                if (owner && owner !== String(SM.userId)) { localStorage.removeItem('smartmenu_cart'); if (typeof Cart !== 'undefined') Cart.badge(); }
                store.set('smartmenu_cart_owner', String(SM.userId));
            }
        } catch (e) { }
    })();

    /* 2. back-to-top button */
    (function () {
        var b = $('#to-top'); if (!b) return;
        window.addEventListener('scroll', function () { b.classList.toggle('show', window.scrollY > 600); }, { passive: true });
        b.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    })();

    /* 3. offline / back-online banner */
   /* (function () {
        var bar;
        function show(off) {
            if (!bar) { bar = document.createElement('div'); bar.className = 'offline-bar'; bar.setAttribute('role', 'alert'); document.body.appendChild(bar); }
            bar.className = 'offline-bar ' + (off ? 'off' : 'on');
            bar.textContent = off ? '📡 You are offline — showing saved pages. Ordering needs internet.' : '✅ Back online';
            if (!off) setTimeout(function () { if (bar) { bar.remove(); bar = null; } }, 2200);
        }
        window.addEventListener('offline', function () { show(true); });
        window.addEventListener('online', function () { show(false); });
        if (!navigator.onLine) show(true);
    })();*/

    /* 4. accessibility panel: text size, reduce motion, high contrast (saved on this device) */
    (function () {
        var root = document.documentElement;
        function apply() {
            var size = parseInt(store.get('sm_fs', '100'), 10) || 100;
            root.style.fontSize = size + '%';
            root.classList.toggle('a11y-calm', store.get('sm_calm', '0') === '1');
            root.classList.toggle('a11y-contrast', store.get('sm_contrast', '0') === '1');
        }
        apply();
        var btn = $('#a11y-toggle'); if (!btn) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var old = $('#a11y-panel'); if (old) { old.remove(); return; }
            var p = document.createElement('div'); p.id = 'a11y-panel'; p.className = 'a11y-panel';
            p.innerHTML = '<h4>Accessibility</h4>' +
                '<div class="a11y-row"><span>Text size</span><span><button type="button" data-fs="-10" aria-label="Smaller text">A−</button> <b id="a11y-fs">' + (store.get('sm_fs', '100')) + '%</b> <button type="button" data-fs="10" aria-label="Larger text">A+</button></span></div>' +
                '<label class="a11y-row"><span>Reduce motion</span><input type="checkbox" id="a11y-calm"' + (store.get('sm_calm', '0') === '1' ? ' checked' : '') + '></label>' +
                '<label class="a11y-row"><span>High contrast</span><input type="checkbox" id="a11y-contrast"' + (store.get('sm_contrast', '0') === '1' ? ' checked' : '') + '></label>' +
                '<button type="button" class="a11y-reset" id="a11y-reset">Reset</button>';
            document.body.appendChild(p);
            p.addEventListener('click', function (ev) {
                ev.stopPropagation();
                var d = ev.target.getAttribute('data-fs');
                if (d) { var n = Math.max(80, Math.min(140, (parseInt(store.get('sm_fs', '100'), 10) || 100) + parseInt(d, 10))); store.set('sm_fs', String(n)); $('#a11y-fs').textContent = n + '%'; apply(); }
                if (ev.target.id === 'a11y-reset') { store.set('sm_fs', '100'); store.set('sm_calm', '0'); store.set('sm_contrast', '0'); apply(); p.remove(); }
            });
            $('#a11y-calm', p).addEventListener('change', function (ev) { store.set('sm_calm', ev.target.checked ? '1' : '0'); apply(); });
            $('#a11y-contrast', p).addEventListener('change', function (ev) { store.set('sm_contrast', ev.target.checked ? '1' : '0'); apply(); });
        });
        document.addEventListener('click', function () { var p = $('#a11y-panel'); if (p) p.remove(); });
    })();

    /* 5. language switcher: English / हिन्दी / ગુજરાતી (navigation + key labels) */
    var I18N = {
        en: {},
        hi: { home: 'होम', menu: 'मेन्यू', cuisines: 'व्यंजन', all_cuisines: 'सभी व्यंजन', offers: 'ऑफ़र', track: 'ऑर्डर ट्रैक करें', more: 'और', about: 'हमारे बारे में', contact: 'संपर्क', policies: 'नीतियाँ', search_ph: 'व्यंजन खोजें…', login: 'लॉगिन', register: 'रजिस्टर', scan_qr: 'टेबल QR स्कैन करें', profile: 'मेरी प्रोफ़ाइल', orders: 'मेरे ऑर्डर', logout: 'लॉगआउट', favs: 'पसंदीदा', loyalty: 'लॉयल्टी और रेफ़रल', reserve: 'टेबल बुक करें', call_waiter: 'वेटर बुलाएँ', recent: 'हाल में देखे गए', order_again: 'फिर से ऑर्डर करें', dish_day: 'आज का व्यंजन', surprise: 'सरप्राइज़ करें' },
        gu: { home: 'હોમ', menu: 'મેનુ', cuisines: 'વાનગીઓ', all_cuisines: 'બધી વાનગીઓ', offers: 'ઑફર્સ', track: 'ઑર્ડર ટ્રેક કરો', more: 'વધુ', about: 'અમારા વિશે', contact: 'સંપર્ક', policies: 'નીતિઓ', search_ph: 'વાનગી શોધો…', login: 'લૉગિન', register: 'નોંધણી', scan_qr: 'ટેબલ QR સ્કેન કરો', profile: 'મારી પ્રોફાઇલ', orders: 'મારા ઑર્ડર', logout: 'લૉગઆઉટ', favs: 'મનપસંદ', loyalty: 'લૉયલ્ટી અને રેફરલ', reserve: 'ટેબલ બુક કરો', call_waiter: 'વેઇટરને બોલાવો', recent: 'તાજેતરમાં જોયેલી', order_again: 'ફરી ઑર્ડર કરો', dish_day: 'આજની વાનગી', surprise: 'સરપ્રાઇઝ' }
    };
    window.SMi18n = I18N;
    function applyLang(l) {
        var d = I18N[l] || {}; document.documentElement.setAttribute('lang', l);
        $$('[data-i18n]').forEach(function (el) { if (!el.hasAttribute('data-en')) el.setAttribute('data-en', el.textContent); var k = el.getAttribute('data-i18n'); el.textContent = d[k] || el.getAttribute('data-en'); });
        $$('[data-i18n-ph]').forEach(function (el) { if (!el.hasAttribute('data-en-ph')) el.setAttribute('data-en-ph', el.getAttribute('placeholder') || ''); var k = el.getAttribute('data-i18n-ph'); el.setAttribute('placeholder', d[k] || el.getAttribute('data-en-ph')); });
    }
    window.SMApplyLang = function () { applyLang(store.get('sm_lang', 'en')); };
    (function () {
        var sel = $('#lang-switch'), cur = store.get('sm_lang', 'en');
        if (sel) { sel.value = cur; sel.addEventListener('change', function () { store.set('sm_lang', sel.value); applyLang(sel.value); }); }
        if (cur !== 'en') applyLang(cur);
    })();

    /* 6. installable app (PWA): service worker + "Install app" prompt */
    (function () {
        if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
            navigator.serviceWorker.register(base + '/sw.js').catch(function () { });
        }
        var deferred;
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault(); deferred = e;
            if (store.get('sm_install_dismissed', '0') === '1') return;
            var b = document.createElement('div'); b.className = 'install-bar';
            b.innerHTML = '<span>📲 Install Smart Menu on your phone</span><button type="button" id="inst-go">Install</button><button type="button" id="inst-x" aria-label="Close">✕</button>';
            document.body.appendChild(b);
            $('#inst-go', b).addEventListener('click', function () { deferred.prompt(); b.remove(); });
            $('#inst-x', b).addEventListener('click', function () { store.set('sm_install_dismissed', '1'); b.remove(); });
        });
    })();

    /* 7. search box: voice search, suggestions, recent searches */
    (function () {
        var form = $('.nav-search'); if (!form) return;
        var input = $('input[name=q]', form); if (!input) return;
        var panel = document.createElement('div'); panel.className = 'suggest-panel'; panel.hidden = true; form.appendChild(panel);
        form.style.position = 'relative';
        function recent() { return store.json('sm_recent_search', []); }
        function saveRecent(q) { q = q.trim(); if (q.length < 2) return; var r = recent().filter(function (x) { return x.toLowerCase() !== q.toLowerCase(); }); r.unshift(q); store.set('sm_recent_search', JSON.stringify(r.slice(0, 6))); }
        form.addEventListener('submit', function () { saveRecent(input.value); });
        var timer;
        function render(items, heading) {
            if (!items.length) { panel.hidden = true; return; }
            panel.innerHTML = (heading ? '<div class="sg-h">' + heading + '</div>' : '') + items.map(function (i) { return i; }).join('');
            panel.hidden = false;
        }
        function showRecent() {
            var r = recent();
            render(r.map(function (q) { return '<a class="sg-i" href="' + base + '/customer/search.php?q=' + encodeURIComponent(q) + '">🕘 ' + esc(q) + '</a>'; }), r.length ? 'Recent searches' : '');
        }
        input.addEventListener('focus', function () { if (!input.value.trim()) showRecent(); });
        input.addEventListener('input', function () {
            clearTimeout(timer); var q = input.value.trim();
            if (q.length < 2) { if (!q) showRecent(); else panel.hidden = true; return; }
            timer = setTimeout(function () {
                fetch(base + '/api/suggest_api.php?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (d) {
                    render((d.items || []).map(function (i) { return '<a class="sg-i" href="' + base + '/customer/item-details.php?id=' + i.id + '">🍽️ ' + esc(i.name) + '<small>₹' + Math.round(i.price) + '</small></a>'; }), (d.items || []).length ? 'Dishes' : '');
                }).catch(function () { });
            }, 220);
        });
        document.addEventListener('click', function (e) { if (!form.contains(e.target)) panel.hidden = true; });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') panel.hidden = true; });
        // voice search (Chrome/Edge/Safari)
        var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (SR) {
            var mic = document.createElement('button'); mic.type = 'button'; mic.className = 'mic-btn'; mic.title = 'Search by voice'; mic.setAttribute('aria-label', 'Search by voice'); mic.textContent = '🎤';
            form.insertBefore(mic, form.querySelector('button[type=submit]'));
            mic.addEventListener('click', function () {
                var r = new SR(); r.lang = ({ hi: 'hi-IN', gu: 'gu-IN' })[store.get('sm_lang', 'en')] || 'en-IN'; r.interimResults = false;
                mic.classList.add('listening'); toast('Listening… say a dish name', '🎤');
                r.onresult = function (ev) { var t = ev.results[0][0].transcript; input.value = t; saveRecent(t); form.submit(); };
                r.onend = function () { mic.classList.remove('listening'); };
                r.onerror = function () { mic.classList.remove('listening'); toast('Could not hear you. Please try again.', '🎤'); };
                try { r.start(); } catch (e) { mic.classList.remove('listening'); }
            });
        }
    })();

    /* 8. "＋" quick add on dish cards (works for every card on every page) */
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.quick-add'); if (!b) return;
        e.preventDefault(); e.stopPropagation();
        if (typeof Cart !== 'undefined') Cart.add({ type: 'item', id: parseInt(b.dataset.addId, 10), name: b.dataset.addName, price: parseFloat(b.dataset.addPrice), qty: 1 });
        b.classList.add('added'); setTimeout(function () { b.classList.remove('added'); }, 700);
        document.dispatchEvent(new CustomEvent('smcart', { detail: { id: b.dataset.addId } }));   // lets pages (e.g. the cart) refresh themselves
    }, true);

    /* 9. announcement bar can be dismissed (until the text changes) */
    (function () {
        var bar = $('#announce-bar'); if (!bar) return;
        var txt = bar.textContent.trim();
        if (store.get('sm_ann_closed', '') === txt) { bar.remove(); return; }
        $('#announce-close', bar).addEventListener('click', function () { store.set('sm_ann_closed', txt); bar.remove(); });
    })();

    /* 10. bottom navigation (phones): highlight current page + live cart count */
    (function () {
        var nav = $('#bottom-nav'); if (!nav) return;
        var path = location.pathname.split('/').pop().replace('.php', '');
        $$('a[data-bn]', nav).forEach(function (a) { if (a.getAttribute('data-bn') === path) a.classList.add('active'); });
        function sync() { var b = $('#bn-badge'); var n = 0; try { n = (JSON.parse(localStorage.getItem('smartmenu_cart')) || []).reduce(function (s, i) { return s + i.qty; }, 0); } catch (e) { } if (b) { b.textContent = n || ''; b.style.display = n ? 'grid' : 'none'; } }
        sync(); window.addEventListener('storage', sync); setInterval(sync, 1500);
    })();

    /* 11. call the waiter / ask for the bill (dine-in, table known from the QR code) */
    (function () {
        var fab = $('#assist-fab'); if (!fab) return;
        fab.addEventListener('click', function () {
            if ($('#assist-modal')) return;
            var m = document.createElement('div'); m.className = 'login-modal'; m.id = 'assist-modal';
            m.innerHTML = '<div class="login-modal-box"><div style="font-size:2.2rem">🛎️</div><h3>How can we help at Table ' + esc(SM.table) + '?</h3>' +
                '<div class="assist-grid">' +
                '<button data-t="waiter">🙋 Call waiter</button><button data-t="bill">🧾 Bring the bill</button>' +
                '<button data-t="water">💧 Water</button><button data-t="cleaning">🧽 Clean table</button></div>' +
                '<input id="assist-note" maxlength="100" placeholder="Add a note (optional)" style="width:100%;margin-top:12px;padding:10px;border-radius:10px;border:1px solid var(--line,#444);background:transparent;color:inherit">' +
                '<button class="btn btn-outline" data-close style="margin-top:12px">Close</button></div>';
            document.body.appendChild(m);
            m.addEventListener('click', function (e) {
                if (e.target === m || e.target.hasAttribute('data-close')) { m.remove(); return; }
                var t = e.target.getAttribute && e.target.getAttribute('data-t'); if (!t) return;
                api('service_request_api.php', { action: 'create', type: t, note: ($('#assist-note') || {}).value || '' }).then(function (d) { toast(d.message || 'Done', d.success ? '✅' : '⚠️'); if (d.success) m.remove(); });
            });
        });
    })();

    /* 12. share buttons: <button data-share data-title data-url> uses the phone's share sheet, else copies the link */
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-share]'); if (!b) return;
        e.preventDefault();
        var url = b.getAttribute('data-url') || location.href, title = b.getAttribute('data-title') || document.title;
        if (url.charAt(0) === '/' || url.indexOf('http') !== 0) url = new URL(url, location.href).href;
        if (navigator.share) { navigator.share({ title: title, text: title, url: url }).catch(function () { }); return; }
        if (b.getAttribute('data-wa') === '1') { window.open('https://wa.me/?text=' + encodeURIComponent(title + ' ' + url), '_blank', 'noopener'); return; }
        (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { toast('Link copied', '🔗'); }).catch(function () { prompt('Copy this link:', url); });
    });

    /* 13. password show/hide + strength meter (any <input type=password>; data-strength adds the meter) */
    (function () {
        $$('input[type=password]').forEach(function (inp) {
            if (inp.dataset.v3pw) return; inp.dataset.v3pw = '1';
            var wrap = inp.parentElement; if (wrap) wrap.style.position = wrap.style.position || 'relative';
            var eye = document.createElement('button'); eye.type = 'button'; eye.className = 'pw-eye'; eye.setAttribute('aria-label', 'Show or hide password'); eye.textContent = '👁';
            eye.addEventListener('click', function () { inp.type = inp.type === 'password' ? 'text' : 'password'; eye.textContent = inp.type === 'password' ? '👁' : '🙈'; });
            inp.insertAdjacentElement('afterend', eye);
            if (inp.hasAttribute('data-strength')) {
                var m = document.createElement('div'); m.className = 'pw-meter'; m.innerHTML = '<i></i><small></small>'; wrap.appendChild(m);
                inp.addEventListener('input', function () {
                    var v = inp.value, sc = 0; if (v.length >= 6) sc++; if (v.length >= 10) sc++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) sc++; if (/\d/.test(v)) sc++; if (/[^A-Za-z0-9]/.test(v)) sc++;
                    var lv = v ? (sc <= 2 ? 0 : sc === 3 ? 1 : 2) : -1, names = ['Weak', 'Okay', 'Strong'], cols = ['#ef4444', '#f59e0b', '#22c55e'];
                    var bar = $('i', m); bar.style.width = (lv < 0 ? 0 : (lv + 1) * 33.3) + '%'; bar.style.background = cols[lv] || 'transparent';
                    $('small', m).textContent = lv < 0 ? '' : names[lv] + (/[A-Za-z]/.test(v) && /\d/.test(v) ? '' : ' — add a letter and a number');
                });
            }
        });
    })();

    /* 14. recently viewed dishes (saved on this device) */
    (function () {
        var v = window.SM_VIEWED; if (v && v.id) {
            var list = store.json('sm_recent_dishes', []).filter(function (x) { return x.id !== v.id; });
            list.unshift({ id: v.id, name: v.name, price: v.price }); store.set('sm_recent_dishes', JSON.stringify(list.slice(0, 10)));
        }
        $$('[data-recent-strip]').forEach(function (el) {
            var list = store.json('sm_recent_dishes', []).filter(function (x) { return !(v && v.id === x.id); }).slice(0, 8);
            if (!list.length) { el.hidden = true; return; }
            el.querySelector('.strip-row').innerHTML = list.map(function (i) { return '<a class="strip-chip" href="' + base + '/customer/item-details.php?id=' + i.id + '"><b>' + esc(i.name) + '</b><small>₹' + Math.round(i.price) + '</small></a>'; }).join('');
            el.hidden = false;
        });
    })();

    /* 15. "Order again": copy a past order into the cart */
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-reorder]'); if (!b) return;
        e.preventDefault(); b.disabled = true;
        api('order_api.php', { action: 'reorder', code: b.getAttribute('data-reorder') }).then(function (d) {
            b.disabled = false;
            if (!d.success) { toast(d.message || 'Could not reorder', '⚠️'); return; }
            (d.items || []).forEach(function (i) { Cart.add({ type: i.type, id: i.id, name: i.name, price: i.price, qty: i.qty }); });
            if ((d.skipped || []).length) toast('Not available now: ' + d.skipped.join(', '), 'ℹ️');
            if ((d.items || []).length) setTimeout(function () { location.href = base + '/customer/cart.php'; }, 900);
        }).catch(function () { b.disabled = false; });
    });

    /* 16. cancel my own order (only allowed for a short time after placing) */
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-cancel-order]'); if (!b) return;
        e.preventDefault();
        if (!confirm('Cancel this order?')) return;
        api('order_api.php', { action: 'cancel_order', code: b.getAttribute('data-cancel-order'), reason: 'Cancelled by customer' }).then(function (d) {
            toast(d.message || 'Done', d.success ? '✅' : '⚠️'); if (d.success) setTimeout(function () { location.reload(); }, 900);
        });
    });

    /* 17. order status alerts on the tracking page: sound + vibration + browser notification
       (track.php already polls every 5s and calls SMNotifyStatus when the status changes) */
    (function () {
        var ask = $('#notify-btn');
        if (ask) {
            if ('Notification' in window) {
                if (Notification.permission === 'granted') ask.textContent = '🔔 Alerts on';
                ask.addEventListener('click', function () { Notification.requestPermission().then(function (p) { ask.textContent = p === 'granted' ? '🔔 Alerts on' : '🔕 Alerts blocked'; }); });
            } else ask.hidden = true;
        }
        var labels = { confirmed: 'Your order is confirmed ✅', preparing: 'The kitchen is preparing your food 👨‍🍳', ready: 'Your order is READY 🔔', served: 'Served — enjoy your meal 🍽️', completed: 'Thank you! Order completed 🎉', cancelled: 'Your order was cancelled' };
        window.SMNotifyStatus = function (status) {
            var msg = labels[status] || ('Status: ' + status);
            toast(msg, '📍'); if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
            if (window.SMSound && SMSound.play) { try { SMSound.play('like'); } catch (e) { } }
            if ('Notification' in window && Notification.permission === 'granted') { try { new Notification('Smart Menu', { body: msg }); } catch (e) { } }
        };
    })();
})();
