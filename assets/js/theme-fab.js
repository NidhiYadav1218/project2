/* assets/js/theme-fab.js — Black / White theme switch for pages without the navbar
   (splash, login, register...). Uses the same saved choice as the navbar button. */
(function () {
    var KEY = 'smartmenu_theme', root = document.documentElement;
    function saved() { try { return localStorage.getItem(KEY) === 'light' ? 'light' : 'dark'; } catch (e) { return 'dark'; } }
    function apply(t) { if (t === 'light') root.setAttribute('data-theme', 'light'); else root.removeAttribute('data-theme'); }
    apply(saved());                                   // before first paint: no flash

    var css = document.createElement('style');
    css.textContent =
        '.theme-fab{position:fixed;top:16px;right:16px;z-index:9999;padding:9px 18px;border-radius:999px;' +
        'border:1px solid rgba(160,160,190,.5);background:rgba(18,12,36,.7);color:#fff;font:600 13px Poppins,"Segoe UI",Arial,sans-serif;' +
        'cursor:pointer;-webkit-backdrop-filter:blur(8px);backdrop-filter:blur(8px);transition:transform .2s}' +
        '.theme-fab:hover{transform:scale(1.06)}' +
        'html[data-theme="light"] .theme-fab{background:rgba(255,255,255,.9);color:#1a1625;border-color:rgba(60,60,90,.3)}';
    document.head.appendChild(css);

    document.addEventListener('DOMContentLoaded', function () {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'theme-fab';
        function paint() {
            var light = root.getAttribute('data-theme') === 'light';
            b.textContent = light ? '🌙 Black' : '☀️ White';
            b.title = light ? 'Switch to black theme' : 'Switch to white theme';
        }
        b.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            apply(next); try { localStorage.setItem(KEY, next); } catch (e) { }
            paint();
        });
        paint(); document.body.appendChild(b);
    });
})();
