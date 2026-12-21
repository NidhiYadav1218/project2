<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";

$tables = [];
try { $tables = $pdo->query("SELECT * FROM restaurant_tables ORDER BY table_no")->fetchAll(); } catch (PDOException $e) { }
$current = (int) ($_SESSION['table_no'] ?? 0);
$board = table_board($pdo);
$flash = $_SESSION['table_flash'] ?? ''; unset($_SESSION['table_flash']);
$myPin = ''; if ($current) { $__c = table_claim($pdo, $current); $myPin = $__c['ok'] ? $__c['pin'] : ''; $isOwner = $__c['owner'] ?? false; }
$busyTry = (int) ($_SESSION['table_busy'] ?? 0); unset($_SESSION['table_busy']);

$pageTitle = "Your Table";
$basePath = "..";
$activePage = "table";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Table &amp; QR <span class="tag">Dine-in</span></div>
    <?php if ($flash): ?><div class="alert alert-error" style="margin-bottom:14px;">🚫 <?= e($flash) ?></div><?php endif; ?>
    <?php if ($busyTry): ?>
    <div class="card glass-strong" style="margin-bottom:16px;"><h4>Is this your group's table?</h4>
        <p class="muted" style="margin:6px 0 10px;">Ask the person who first scanned Table <?= $busyTry ?> (or your waiter) for the 4-digit table PIN.</p>
        <form method="GET" class="coupon-row"><input type="hidden" name="table" value="<?= $busyTry ?>"><input class="glass-input" name="pin" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="Table PIN" required><button class="btn btn-primary">Join table</button></form>
    </div><?php endif; ?>

    <div class="grid grid-2">
        <div class="card glass-strong table-hero">
            <?php if ($current): ?>
                <div class="table-big">🪑 <?= $current ?></div>
                <h3>You are seated at <?= htmlspecialchars($_SESSION['table_label'] ?? "Table $current") ?></h3>
                <p class="muted">Detected from your QR code. Every order you place is sent to this table.</p>
                <?php if ($myPin): ?><p style="margin-top:10px;">Table PIN for your group: <b style="font-size:1.3rem;letter-spacing:3px;"><?= e($myPin) ?></b><br><span class="muted" style="font-size:.85rem;">Friends at your table can enter this PIN to order on the same table. Nobody else can take your table.</span></p><?php endif; ?>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px;">
                    <a class="btn btn-primary" href="menu.php">Browse menu</a>
                    <a class="btn btn-outline" href="?clear_table=1">Leave table</a>
                </div>
            <?php else: ?>
                <div class="table-big">📷</div>
                <h3>No table detected yet</h3>
                <p class="muted">Scan the QR code on your table, or pick your table number below.</p>
            <?php endif; ?>
        </div>

        <div class="card glass-strong">
            <h3 style="margin-bottom:6px;">Scan a table QR</h3>
            <p class="muted" style="margin-bottom:14px;">Point your camera at the code on the table (works in Chrome / Edge on mobile).</p>
            <video id="qr-video" playsinline muted class="qr-video" hidden></video>
            <div id="qr-msg" class="muted" style="margin:10px 0;"></div>
            <button type="button" class="btn btn-primary" id="qr-start">Open camera</button>

            <h4 style="margin:22px 0 10px;">Or choose your table</h4>
            <form method="GET" class="table-pick">
                <?php foreach ($tables as $t): $bd = $board[(int) $t['table_no']] ?? ['state' => 'free', 'mine' => false]; $busy = in_array($bd['state'], ['busy', 'cleaning', 'reserved'], true) && !$bd['mine']; ?>
                    <button name="table" value="<?= (int) $t['table_no'] ?>" class="table-pill <?= $current === (int) $t['table_no'] ? 'active' : '' ?>" <?= $busy ? 'style="opacity:.45" title="' . e(ucfirst($bd['state'])) . '"' : '' ?>><?= (int) $t['table_no'] ?><?= $busy ? '<small style="display:block;font-size:.6rem">' . ($bd['state'] === 'busy' ? 'in use' : $bd['state']) . '</small>' : '' ?></button>
                <?php endforeach; ?>
                <?php if (!$tables): ?><span class="muted">Run install.php → "Add admin + table QR" first.</span><?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($tables): ?>
    <div class="section-title">Printable table QR codes <span class="tag">For staff</span></div>
    <div class="grid grid-4" id="qr-grid">
        <?php foreach ($tables as $t): ?>
        <div class="card glass qr-card">
            <div class="qr-box" data-table="<?= (int) $t['table_no'] ?>"></div>
            <h4><?= htmlspecialchars($t['label']) ?></h4>
            <span class="tag-pill"><?= (int) $t['seats'] ?> seats</span>
        </div>
        <?php endforeach; ?>
    </div>
    <div style="margin-top:18px;"><button type="button" class="btn btn-outline" onclick="window.print()">🖨 Print QR codes</button></div>
    <?php endif; ?>
</div>
<?php include "../includes/footer.php"; ?>
<script src="../assets/vendor/qrcode.js"></script>
<script src="../assets/js/qr.js"></script>
<script>
// QR codes point to  <site root>/?table=N  — the splash opens first, then the table is remembered.
(function () {
    var root = location.origin + location.pathname.replace(/customer\/table\.php.*$/, '');
    document.querySelectorAll('.qr-box').forEach(function (el) {
        SMQR.render(el, root + '?table=' + el.dataset.table, 150);
    });
})();

// camera scanning (BarcodeDetector API)
(function () {
    var btn = document.getElementById('qr-start'), vid = document.getElementById('qr-video'), msg = document.getElementById('qr-msg');
    btn.addEventListener('click', async function () {
        if (!('BarcodeDetector' in window)) { msg.textContent = 'This browser cannot scan QR codes — pick your table number instead.'; return; }
        try {
            var stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            vid.srcObject = stream; vid.hidden = false; await vid.play(); btn.disabled = true; msg.textContent = 'Looking for a QR code…';
            var det = new BarcodeDetector({ formats: ['qr_code'] });
            (async function loop() {
                try {
                    var codes = await det.detect(vid);
                    if (codes.length) {
                        var raw = codes[0].rawValue, m = raw.match(/[?&](table|t)=([A-Za-z0-9\-]+)/);
                        if (m) { stream.getTracks().forEach(function (t) { t.stop(); }); location.href = '?' + m[1] + '=' + m[2]; return; }
                        msg.textContent = 'That QR is not a table code.';
                    }
                } catch (e) { }
                requestAnimationFrame(loop);
            })();
        } catch (e) { msg.textContent = 'Camera not available: ' + e.message; }
    });
})();
</script>
