<?php
require_once "../config/database.php";
require_once "../includes/auth_check.php";

$customerId = $_SESSION['customer_id'];

$stmt = $pdo->prepare("SELECT name, email, mobile, loyalty_points, referral_code FROM customers WHERE id = ?");
$stmt->execute([$customerId]);
$user = $stmt->fetch();

$favCount = $pdo->prepare("SELECT COUNT(*) AS c FROM favorites WHERE customer_id = ?");
$favCount->execute([$customerId]);
$favCount = $favCount->fetch()['c'];

$orderStats = $pdo->prepare("SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount),0) AS total_spent FROM orders WHERE customer_id = ?");
$orderStats->execute([$customerId]);
$orderStats = $orderStats->fetch();

$favorites = $pdo->prepare("
    SELECT m.*, c.name AS category_name FROM favorites f
    JOIN menu_items m ON m.id = f.menu_item_id
    JOIN categories c ON c.id = m.category_id
    WHERE f.customer_id = ? ORDER BY f.created_at DESC
");
$favorites->execute([$customerId]);
$favorites = $favorites->fetchAll();
$favIds = array_column($favorites, 'id');

$user['referral_code'] = ensure_referral_code($pdo, (int) $customerId);
$tier = loyalty_tier((int) $user['loyalty_points']);
$refCount = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE referred_by = ?"); $refCount->execute([$customerId]); $refCount = (int) $refCount->fetchColumn();
$ptVal = points_value($pdo); $bonus = (int) setting($pdo, 'referral_bonus', 50);
$refLink = (!empty($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/') : '') . '/auth/register.php?ref=' . urlencode((string) $user['referral_code']);
$pageTitle = "Profile";
$basePath = "..";
$activePage = "profile";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<div class="container page-body">
    <div class="section-title" style="margin-top:0;">My Profile</div>

    <div class="profile-layout">
        <aside class="profile-side">
            <div class="profile-avatar"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
            <h3><?= htmlspecialchars($user['name']) ?></h3>
            <p style="color:var(--text-dim);font-size:0.82rem;margin-top:4px;"><?= htmlspecialchars($user['email'] ?: $user['mobile']) ?></p>

            <div style="margin-top:18px;">
                <div class="stat-mini"><span>Total Orders</span><strong><?= (int) $orderStats['order_count'] ?></strong></div>
                <div class="stat-mini"><span>Favorite Items</span><strong><?= $favCount ?></strong></div>
                <div class="stat-mini"><span>Loyalty Points</span><strong><?= (int) $user['loyalty_points'] ?></strong></div>
                <div class="stat-mini"><span>Total Spent</span><strong>₹<?= number_format($orderStats['total_spent'], 0) ?></strong></div>
            </div>

            <a href="../auth/logout.php" class="btn btn-outline btn-block" style="margin-top:20px;">Logout</a>
        </aside>

        <div>
            <div class="tabs">
                <button class="tab-btn active" data-tab="info">Personal Info</button>
                <button class="tab-btn" data-tab="loyalty" id="loyalty">⭐ Loyalty &amp; Referrals</button>
                <button class="tab-btn" data-tab="security">Change Password</button>
                <button class="tab-btn" data-tab="favorites">Favorites</button>
                <button class="tab-btn" data-tab="danger">Account</button>
            </div>

            <div class="tab-content active" id="tab-info">
                <div class="card">
                    <div id="info-alert"></div>
                    <div class="field"><label>Full Name</label><input type="text" id="edit-name" value="<?= htmlspecialchars($user['name']) ?>"></div>
                    <div class="field"><label>Email Address</label><input type="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" disabled></div>
                    <div class="field"><label>Mobile Number</label><input type="text" id="edit-mobile" value="<?= htmlspecialchars($user['mobile']) ?>"></div>
                    <button class="btn btn-primary" id="save-profile">Save Changes</button>
                </div>
            </div>

            <div class="tab-content" id="tab-loyalty">
                <div class="card loyalty-card">
                    <div class="tier-head"><span class="tier-badge"><?= $tier[1] ?> <?= e($tier[0]) ?></span><b><?= (int) $user['loyalty_points'] ?> points</b></div>
                    <?php if ($tier[3] !== null): $pct = min(100, max(0, ((int) $user['loyalty_points'] - $tier[2]) / ($tier[3] - $tier[2]) * 100)); ?>
                    <div class="tier-bar"><i style="width:<?= round($pct) ?>%"></i></div>
                    <p class="muted"><?= $tier[3] - (int) $user['loyalty_points'] ?> more points to reach the next level.</p>
                    <?php else: ?><p class="muted">You are at the top level — thank you! 💎</p><?php endif; ?>
                    <p>Your points are worth <b>₹<?= number_format((int) $user['loyalty_points'] * $ptVal, 0) ?></b> at checkout (₹<?= rtrim(rtrim(number_format($ptVal, 2), '0'), '.') ?> per point). You earn 1 point for every ₹10 once an order is completed.</p>
                </div>
                <div class="card" style="margin-top:14px;" id="refer">
                    <h3>🎁 Refer a friend</h3>
                    <p class="muted">When a friend signs up with your code, you both get <b><?= $bonus ?> bonus points</b>.</p>
                    <div class="ref-code"><code id="ref-code"><?= e($user['referral_code']) ?></code>
                        <button class="btn btn-outline btn-sm" type="button" data-share data-title="Join me on <?= e(setting($pdo, 'restaurant_name', 'Smart Menu')) ?> and get <?= $bonus ?> bonus points! Code: <?= e($user['referral_code']) ?>" data-url="<?= e($refLink) ?>">🔗 Share link</button>
                        <button class="btn btn-outline btn-sm" type="button" data-share data-wa="1" data-title="Join me on <?= e(setting($pdo, 'restaurant_name', 'Smart Menu')) ?> — use my code <?= e($user['referral_code']) ?> for <?= $bonus ?> bonus points" data-url="<?= e($refLink) ?>">💬 WhatsApp</button>
                    </div>
                    <p class="muted" style="margin-top:8px;">Friends joined with your code: <b><?= $refCount ?></b></p>
                </div>
            </div>

            <div class="tab-content" id="tab-security">
                <div class="card">
                    <div id="security-alert"></div>
                    <div class="field"><label>Current Password</label><input type="password" id="current-password"></div>
                    <div class="field"><label>New Password</label><input type="password" id="new-password" data-strength></div>
                    <button class="btn btn-primary" id="change-password">Update Password</button>
                </div>
            </div>

            <div class="tab-content" id="tab-favorites">
                <?php if ($favorites): ?>
                <div class="grid grid-3">
                    <?php foreach ($favorites as $item): ?>
                        <?php include "../includes/_food_card.php"; ?>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <div class="empty-state"><div class="emoji">🤍</div><p>You haven't favorited any dishes yet.</p></div>
                <?php endif; ?>
            </div>

            <div class="tab-content" id="tab-danger">
                <div class="card" style="margin-bottom:14px;">
                    <h3 style="margin-bottom:10px;">📦 Download my data</h3>
                    <p style="color:var(--text-dim);font-size:0.85rem;margin-bottom:12px;">Get a copy of your profile, orders, reviews and bookings as a file.</p>
                    <a class="btn btn-outline" href="../api/account_api.php?action=export">Download my data (JSON)</a>
                </div>
                <div class="card">
                    <h3 style="margin-bottom:10px;">Delete Account</h3>
                    <p style="color:var(--text-dim);font-size:0.85rem;margin-bottom:16px;">This will permanently remove your account and favorites. Your past order history stays on record but will no longer be linked to your profile. This action cannot be undone.</p>
                    <button class="btn btn-danger" id="delete-account">Delete My Account</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include "../includes/footer.php"; ?>
<script src="../assets/js/food-icons.js"></script>
<script src="../assets/js/product-viewer.js"></script>

<script>
if (location.hash === '#loyalty' || location.hash === '#refer') { document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active')); document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active')); document.querySelector('[data-tab=loyalty]').classList.add('active'); document.getElementById('tab-loyalty').classList.add('active'); }
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
    });
});

document.getElementById('save-profile').addEventListener('click', async () => {
    const name = document.getElementById('edit-name').value;
    const mobile = document.getElementById('edit-mobile').value;
    const res = await fetch('../api/profile_api.php', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({action:'update_profile', name, mobile})
    });
    const data = await res.json();
    document.getElementById('info-alert').innerHTML =
        `<div class="alert ${data.success ? 'alert-success' : 'alert-error'}">${data.message}</div>`;
});

document.getElementById('change-password').addEventListener('click', async () => {
    const current_password = document.getElementById('current-password').value;
    const new_password = document.getElementById('new-password').value;
    const res = await fetch('../api/profile_api.php', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({action:'change_password', current_password, new_password})
    });
    const data = await res.json();
    document.getElementById('security-alert').innerHTML =
        `<div class="alert ${data.success ? 'alert-success' : 'alert-error'}">${data.message}</div>`;
    if (data.success) {
        document.getElementById('current-password').value = '';
        document.getElementById('new-password').value = '';
    }
});

document.getElementById('delete-account').addEventListener('click', async () => {
    if (!confirm('Are you sure you want to permanently delete your account?')) return;
    const password = prompt('Type your password to confirm:'); if (!password) return;
    const res = await fetch('../api/profile_api.php', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({action:'delete_account', password})
    });
    const data = await res.json();
    if (data.success) window.location.href = '../auth/login.php'; else alert(data.message);
});
</script>
