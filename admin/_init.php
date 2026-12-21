<?php
/**
 * admin/_init.php — loaded by every admin page: auth guard + glass layout.
 * Admin and customer logins use different session keys, so both can be open at once.
 */
require_once __DIR__ . '/../config/database.php';

function admin_require(): void {
    if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
    if (($_SESSION['admin_role'] ?? '') === 'waiter' && basename($_SERVER['SCRIPT_NAME'] ?? '', '.php') !== 'waiter' && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? '', '.php'), ['index', 'login', 'logout', 'api', '_init', 'waiter_api'], true)) { header('Location: waiter.php'); exit; }
    // role check: every page declares the permission it needs (see admin_page_perm in includes/v3.php)
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
    if (!in_array($page, ['index', 'login', 'logout', 'api', '_init'], true) && !admin_can(admin_page_perm($page))) {
        if (($_SESSION['admin_role'] ?? '') === 'kitchen' && $page !== 'kitchen') { header('Location: kitchen.php'); exit; }
        admin_require_perm(admin_page_perm($page));
    }
}
function admin_counts(PDO $pdo): array {
    $q = fn($sql) => (int) $pdo->query($sql)->fetchColumn();
    return [
        'orders'   => $q("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed','preparing','ready')"),
        'payments' => $q("SELECT COUNT(*) FROM orders WHERE payment_status = 'verifying' AND status <> 'cancelled'"),
        'stock'    => $q("SELECT COUNT(*) FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE c.status = 'active' AND m.stock_qty <= m.low_stock_alert"),
        'feedback' => $q("SELECT COUNT(*) FROM feedback WHERE status = 'new'"),
        'requests' => $q("SELECT COUNT(*) FROM service_requests WHERE status = 'open'"),
        'reserve'  => $q("SELECT COUNT(*) FROM reservations WHERE status = 'pending' AND res_date >= CURDATE()"),
    ];
}
function admin_header(PDO $pdo, string $title, string $active, string $subtitle = '', string $actions = ''): void {
    $n = admin_counts($pdo);
    $rn = setting($pdo, 'restaurant_name', 'Smart Menu');
    $all = [
        ['Overview', [['dashboard','📊','Dashboard',0],['analytics','📈','Analytics',0],['reports','🧮','Reports & GST',0],['closing','🧾','Daily closing',0]]],
        ['Operations', [['waiter','🛎️','Waiter desk',$n['requests']],['orders','🧾','Orders',$n['orders']],['kitchen','👨‍🍳','Kitchen display',0],['billing','💳','Billing & payments',$n['payments']],['requests','🛎️','Service requests',$n['requests']],['reservations','📅','Reservations',$n['reserve']],['tablemap','🗺️','Table map',0],['tables','🪑','Tables & QR',0]]],
        ['Menu', [['menu','🍽️','Manage menu',0],['add-item','➕','Add item',0],['categories','🗂️','Categories',0],['inventory','📦','Inventory',$n['stock']],['offers','🏷️','Offers & coupons',0],['combos','🎁','Combos',0],['tools','🧰','Menu tools',0]]],
        ['People', [['customers','👥','Customers',0],['activity','🕵️','Customer activity',0],['feedback','⭐','Feedback',$n['feedback']]]],
        ['System', [['audit','📜','Activity log',0],['selftest','✅','System self-test',0],['settings','⚙️','Settings',0]]],
    ];
    // each person only sees the pages their role may open
    $nav = [];
    foreach ($all as [$grp, $links]) { $keep = array_values(array_filter($links, fn($l) => admin_can(admin_page_perm($l[0])))); if ($keep) $nav[] = [$grp, $keep]; }
    ?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>(function(){try{var t=localStorage.getItem("smartmenu_theme");if(t==="light")document.documentElement.setAttribute("data-theme","light");}catch(e){}})();</script>
<title><?= e($title) ?> · Admin · <?= e($rn) ?></title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/v2.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<link rel="stylesheet" href="../assets/css/v3.css">
</head><body class="admin">
<div class="adm">
  <aside class="adm-side" id="adm-side">
    <a class="adm-brand" href="dashboard.php"><span class="brand-mark logo-slot"><img src="../assets/images/logo.svg" alt="logo" width="38" height="38"></span><span>Smart<em style="font-style:normal;background:linear-gradient(90deg,var(--purple-3),var(--pink));-webkit-background-clip:text;background-clip:text;color:transparent">Admin</em></span></a>
    <?php foreach ($nav as [$group, $links]): ?>
      <div class="adm-group"><?= e($group) ?></div>
      <?php foreach ($links as [$file, $ic, $label, $cnt]): ?>
        <a class="adm-link <?= $active === $file ? 'on' : '' ?>" href="<?= $file ?>.php"><i><?= $ic ?></i><?= e($label) ?><?php if ($cnt): ?><span class="n"><?= $cnt ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="adm-user">
      <b><?= e($_SESSION['admin_name'] ?? 'Admin') ?></b><br><span class="muted"><?= e(ucfirst($_SESSION['admin_role'] ?? 'manager')) ?></span>
      <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;">
        <a class="btn btn-outline btn-sm" href="../customer/dashboard.php" target="_blank">View site</a>
        <a class="btn btn-danger btn-sm" href="logout.php">Logout</a>
        <button type="button" class="btn btn-outline btn-sm" id="theme-toggle">🌙</button>
      </div>
    </div>
  </aside>
  <main class="adm-main">
    <div class="adm-top">
      <div style="display:flex;gap:12px;align-items:center;">
        <button class="btn btn-outline btn-sm adm-burger" onclick="document.getElementById('adm-side').classList.toggle('open')">☰</button>
        <div><h1><?= e($title) ?></h1><?php if ($subtitle): ?><p><?= e($subtitle) ?></p><?php endif; ?></div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;"><button type="button" class="btn btn-outline btn-sm" id="qs-open" title="Search orders, customers, dishes (Ctrl+K)">🔍 Search <kbd>Ctrl K</kbd></button><?= $actions ?></div>
    </div>
    <?= flash_render() ?>
    <?php
    // warn while the account still uses the factory password (checked once per login)
    if (!isset($_SESSION['adm_default_pw'])) { $h = $pdo->prepare("SELECT password FROM admin WHERE id = ?"); $h->execute([$_SESSION['admin_id']]); $_SESSION['adm_default_pw'] = password_verify('admin123', (string) $h->fetchColumn()) ? 1 : 0; }
    if (!empty($_SESSION['adm_default_pw']) && admin_can('settings')): ?>
    <div class="alert alert-error" style="margin-bottom:14px">🔐 <b>You are still using the default password (admin123).</b> Anyone who knows it can open this panel. <a style="text-decoration:underline" href="settings.php?tab=security">Change it now</a>.</div>
    <?php endif; ?>
<?php
}
function admin_footer(string $extraJs = ''): void { ?>
  </main>
</div>
<script>
(function(){var t=document.getElementById('theme-toggle');function p(){t.textContent=document.documentElement.getAttribute('data-theme')==='light'?'☀️':'🌙';}p();
t.onclick=function(){var l=document.documentElement.getAttribute('data-theme')==='light';if(l){document.documentElement.removeAttribute('data-theme');localStorage.setItem('smartmenu_theme','dark');}else{document.documentElement.setAttribute('data-theme','light');localStorage.setItem('smartmenu_theme','light');}p();};})();
window.CSRF = <?= json_encode(csrf_token()) ?>;
window.adminPost = async function (url, data) {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF }, body: JSON.stringify(data) });
    return r.json();
};

// live notification: new order -> toast + beep (checks every 8 seconds)
(function () {
    var last = Number(sessionStorage.getItem('adm_last_order') || 0);
    function beep() { try { var c = new (window.AudioContext || window.webkitAudioContext)(), o = c.createOscillator(), g = c.createGain(); o.connect(g); g.connect(c.destination); o.type = 'sine'; o.frequency.value = 880; g.gain.setValueAtTime(.2, c.currentTime); g.gain.exponentialRampToValueAtTime(.001, c.currentTime + .6); o.start(); o.stop(c.currentTime + .6); } catch (e) {} }
    async function tick() {
        try {
            const d = await (await fetch('api.php?a=pulse', { cache: 'no-store' })).json();
            if (!d.ok) return;
            if (last && d.latest > last) {
                beep(); var t = document.createElement('div'); t.className = 'glass-strong';
                t.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:999;padding:16px 22px;border-radius:18px;font-weight:600;cursor:pointer';
                t.innerHTML = '🔔 New order received! <a href="orders.php" style="color:var(--purple-3);text-decoration:underline;margin-left:8px">View</a>';
                document.body.appendChild(t); setTimeout(function () { t.remove(); }, 9000);
            }
            last = d.latest; sessionStorage.setItem('adm_last_order', last);
        } catch (e) {}
    }
    tick(); setInterval(tick, 8000);
})();
/* global quick search (Ctrl+K): orders, customers, dishes */
(function () {
    var box;
    function close() { if (box) { box.remove(); box = null; } }
    function open() {
        if (box) return;
        box = document.createElement('div'); box.className = 'qs-overlay';
        box.innerHTML = '<div class="qs-box glass-strong"><input id="qs-input" placeholder="Search order code, customer name/mobile, dish…" autocomplete="off"><div id="qs-res"></div></div>';
        document.body.appendChild(box);
        box.addEventListener('click', function (e) { if (e.target === box) close(); });
        var inp = document.getElementById('qs-input'), res = document.getElementById('qs-res'), t;
        inp.focus();
        inp.addEventListener('input', function () {
            clearTimeout(t); var q = inp.value.trim();
            if (q.length < 2) { res.innerHTML = ''; return; }
            t = setTimeout(async function () {
                var d = await (await fetch('api.php?a=search&q=' + encodeURIComponent(q))).json(); if (!d.ok) return;
                var h = '', esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
                (d.orders || []).forEach(function (o) { h += '<a href="order-view.php?id=' + o.id + '">🧾 <b>' + esc(o.order_code) + '</b> <small>' + esc(o.status) + ' · ₹' + Math.round(o.total_amount) + ' · ' + esc(o.name || 'Guest') + '</small></a>'; });
                (d.customers || []).forEach(function (c) { h += '<a href="customers.php?q=' + encodeURIComponent(c.mobile) + '">👤 <b>' + esc(c.name) + '</b> <small>' + esc(c.mobile) + '</small></a>'; });
                (d.dishes || []).forEach(function (m) { h += '<a href="edit-item.php?id=' + m.id + '">🍽️ <b>' + esc(m.name) + '</b> <small>₹' + Math.round(m.price) + ' · ' + esc(m.stock_status) + '</small></a>'; });
                res.innerHTML = h || '<p class="muted" style="padding:14px">Nothing found.</p>';
            }, 200);
        });
        inp.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    }
    document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); open(); } });
    var b = document.getElementById('qs-open'); if (b) b.addEventListener('click', open);
})();
document.querySelectorAll('form[data-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); }); });
</script>
<?= $extraJs ?>
</body></html>
<?php }

/** tiny pagination helper: returns [offset, limit, pagesHtml] */
function paginate(int $total, int $per = 20): array {
    $page = max(1, (int) ($_GET['page'] ?? 1)); $pages = max(1, (int) ceil($total / $per)); $page = min($page, $pages);
    $qs = $_GET; $html = '';
    if ($pages > 1) {
        $html = '<div class="pager">';
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === 1 || $i === $pages || abs($i - $page) <= 2) { $qs['page'] = $i; $html .= $i === $page ? "<span class=\"on\">$i</span>" : '<a href="?' . e(http_build_query($qs)) . "\">$i</a>"; }
            elseif (abs($i - $page) === 3) $html .= '<span>…</span>';
        }
        $html .= '</div>';
    }
    return [($page - 1) * $per, $per, $html];
}
