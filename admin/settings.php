<?php
require_once __DIR__ . '/_init.php'; admin_require();
$tab = $_GET['tab'] ?? 'general';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = $_POST['act'] ?? '';
    try {
        if ($act === 'general') {
            $upi = trim($_POST['upi_id'] ?? '');
            if ($upi !== '' && !preg_match('/^[A-Za-z0-9._\-]{2,}@[A-Za-z0-9]{2,}$/', $upi)) throw new RuntimeException('UPI ID looks wrong (example: name@okbank).');
            foreach (['restaurant_name' => 80, 'tagline' => 120, 'phone' => 30, 'address' => 160, 'upi_name' => 60, 'public_base_url' => 200] as $k => $max) setting_save($pdo, $k, mb_substr(trim($_POST[$k] ?? ''), 0, $max));
            setting_save($pdo, 'upi_id', $upi);
            foreach (['open_time', 'close_time'] as $k) if (preg_match('/^\d{2}:\d{2}$/', $_POST[$k] ?? '')) setting_save($pdo, $k, $_POST[$k]);
            setting_save($pdo, 'tax_percent', (string) max(0, min(40, (float) ($_POST['tax_percent'] ?? 5))));
            setting_save($pdo, 'service_charge_percent', (string) max(0, min(30, (float) ($_POST['service_charge_percent'] ?? 0))));
            setting_save($pdo, 'accepting_orders', isset($_POST['accepting_orders']) ? '1' : '0'); setting_save($pdo, 'demo_mode', isset($_POST['demo_mode']) ? '1' : '0');
            // v3 settings
            $em = trim($_POST['email'] ?? ''); if ($em !== '' && !valid_email($em)) throw new RuntimeException('Email address looks wrong.'); setting_save($pdo, 'email', $em);
            setting_save($pdo, 'announcement', mb_substr(trim(strip_tags($_POST['announcement'] ?? '')), 0, 160));
            setting_save($pdo, 'maintenance_mode', isset($_POST['maintenance_mode']) ? '1' : '0');
            $tips = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_POST['tip_options'] ?? '0,5,10'))), fn($v) => $v >= 0 && $v <= 30))); sort($tips); setting_save($pdo, 'tip_options', implode(',', $tips ?: [0]));
            setting_save($pdo, 'point_value', (string) max(0, min(5, (float) ($_POST['point_value'] ?? 0.25))));
            setting_save($pdo, 'max_redeem_percent', (string) max(0, min(100, (int) ($_POST['max_redeem_percent'] ?? 20))));
            setting_save($pdo, 'referral_bonus', (string) max(0, min(1000, (int) ($_POST['referral_bonus'] ?? 50))));
            setting_save($pdo, 'cancel_window_min', (string) max(0, min(30, (int) ($_POST['cancel_window_min'] ?? 2))));
            setting_save($pdo, 'reservation_max_party', (string) max(1, min(50, (int) ($_POST['reservation_max_party'] ?? 12))));
            admin_log($pdo, 'settings', 'general'); flash('ok', 'Settings saved.');
        } elseif ($act === 'password') {
            $a = $pdo->prepare("SELECT password FROM admin WHERE id = ?"); $a->execute([$_SESSION['admin_id']]);
            if (!password_verify($_POST['current'] ?? '', (string) $a->fetchColumn())) throw new RuntimeException('Current password is wrong.');
            $n = $_POST['new'] ?? ''; if (strlen($n) < 8 || !preg_match('/[A-Za-z]/', $n) || !preg_match('/\d/', $n)) throw new RuntimeException('New password needs 8+ characters with letters and numbers.');
            if ($n !== ($_POST['confirm'] ?? '')) throw new RuntimeException('The two new passwords do not match.');
            $pdo->prepare("UPDATE admin SET password = ? WHERE id = ?")->execute([password_hash($n, PASSWORD_DEFAULT), $_SESSION['admin_id']]); admin_log($pdo, 'password_change'); flash('ok', 'Password changed.'); $tab = 'security';
        } elseif ($act === 'add_admin' && ($_SESSION['admin_role'] ?? '') === 'owner') {
            $u = trim($_POST['username'] ?? ''); $nm = trim($_POST['name'] ?? ''); $pw = $_POST['password'] ?? '';
            if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $u) || $nm === '' || strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) throw new RuntimeException('Enter a name, a username (3–30 letters/numbers) and a password of 8+ characters with letters and numbers.');
            $role = in_array($_POST['role'] ?? '', ['owner', 'manager', 'staff', 'kitchen', 'waiter'], true) ? $_POST['role'] : 'staff';
            $pdo->prepare("INSERT INTO admin (name, username, password, role) VALUES (?,?,?,?)")->execute([$nm, $u, password_hash($pw, PASSWORD_DEFAULT), $role]); admin_log($pdo, 'admin_add', "$u ($role)"); flash('ok', 'Manager account created.'); $tab = 'security';
        } elseif ($act === 'dedupe') {
            $n = $pdo->exec("DELETE m1 FROM menu_items m1 JOIN menu_items m2 ON m1.category_id = m2.category_id AND LOWER(TRIM(m1.name)) = LOWER(TRIM(m2.name)) AND m1.id > m2.id");
            admin_log($pdo, 'dedupe', "$n removed"); flash('ok', $n . ' duplicate dish(es) removed (the oldest copy is kept).'); $tab = 'health';
        }
    } catch (RuntimeException $e) { flash('err', $e->getMessage()); $tab = $act === 'general' ? 'general' : 'security'; }
    catch (PDOException $e) { flash('err', ($e->errorInfo[1] ?? 0) == 1062 ? 'That username is taken.' : 'Database error: ' . $e->getMessage()); $tab = 'security'; }
    header('Location: settings.php?tab=' . $tab); exit;
}
$S = settings_all($pdo);
$g = fn($k, $d = '') => $S[$k] ?? $d;
admin_header($pdo, 'Settings', 'settings', 'Restaurant profile, payments, security and data health.');
?>
<div class="toolbar"><?php foreach (['general' => '🏪 Restaurant & payments', 'security' => '🔐 Security', 'health' => '🩺 Data health', 'log' => '📜 Activity log'] as $k => $l): ?><a class="btn <?= $tab === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?tab=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>

<?php if ($tab === 'general'): ?>
<form method="post" class="card glass panel"><?= csrf_field() ?><input type="hidden" name="act" value="general">
<div class="fgrid">
<div class="fld"><label>Restaurant name</label><input class="glass-input" name="restaurant_name" value="<?= e($g('restaurant_name')) ?>"></div>
<div class="fld"><label>Tagline</label><input class="glass-input" name="tagline" value="<?= e($g('tagline')) ?>"></div>
<div class="fld"><label>Phone</label><input class="glass-input" name="phone" value="<?= e($g('phone')) ?>"></div>
<div class="fld"><label>Address</label><input class="glass-input" name="address" value="<?= e($g('address')) ?>"></div>
<div class="fld"><label>Opens</label><input class="glass-input" type="time" name="open_time" value="<?= e($g('open_time', '10:00')) ?>"></div>
<div class="fld"><label>Closes</label><input class="glass-input" type="time" name="close_time" value="<?= e($g('close_time', '23:00')) ?>"></div>
<div class="fld"><label>UPI ID (customers pay to this)</label><input class="glass-input" name="upi_id" value="<?= e($g('upi_id')) ?>" placeholder="yourname@okbank"></div>
<div class="fld"><label>UPI payee name</label><input class="glass-input" name="upi_name" value="<?= e($g('upi_name')) ?>"></div>
<div class="fld"><label>GST %</label><input class="glass-input" type="number" step="0.5" min="0" max="40" name="tax_percent" value="<?= e($g('tax_percent', 5)) ?>"></div>
<div class="fld"><label>Service charge %</label><input class="glass-input" type="number" step="0.5" min="0" max="30" name="service_charge_percent" value="<?= e($g('service_charge_percent', 0)) ?>"></div>
<div class="fld full"><label>Public site URL <small>— used inside QR codes so phones can open them. Leave empty to auto-detect. Example: http://192.168.1.5/person1</small></label><input class="glass-input" name="public_base_url" value="<?= e($g('public_base_url')) ?>"></div>
</div>
<h4 style="margin:22px 0 10px">✨ Customer experience</h4>
<div class="fgrid">
<div class="fld"><label>Public email</label><input class="glass-input" name="email" value="<?= e($g('email')) ?>" maxlength="100"></div>
<div class="fld full"><label>Announcement banner <small>— shown at the top of every customer page (leave empty to hide)</small></label><input class="glass-input" name="announcement" value="<?= e($g('announcement')) ?>" maxlength="160" placeholder="e.g. Free dessert on orders above ₹500 this weekend!"></div>
<div class="fld"><label>Tip choices % <small>(comma separated)</small></label><input class="glass-input" name="tip_options" value="<?= e($g('tip_options', '0,5,10')) ?>"></div>
<div class="fld"><label>Value of 1 loyalty point (₹)</label><input class="glass-input" type="number" step="0.05" min="0" max="5" name="point_value" value="<?= e($g('point_value', '0.25')) ?>"></div>
<div class="fld"><label>Max bill % payable with points</label><input class="glass-input" type="number" min="0" max="100" name="max_redeem_percent" value="<?= e($g('max_redeem_percent', '20')) ?>"></div>
<div class="fld"><label>Referral bonus (points, each)</label><input class="glass-input" type="number" min="0" max="1000" name="referral_bonus" value="<?= e($g('referral_bonus', '50')) ?>"></div>
<div class="fld"><label>Customer can cancel within (minutes)</label><input class="glass-input" type="number" min="0" max="30" name="cancel_window_min" value="<?= e($g('cancel_window_min', '2')) ?>"></div>
<div class="fld"><label>Largest online reservation (guests)</label><input class="glass-input" type="number" min="1" max="50" name="reservation_max_party" value="<?= e($g('reservation_max_party', '12')) ?>"></div>
</div>
<div style="display:flex;gap:28px;flex-wrap:wrap;margin:20px 0;">
<label class="switch"><input type="checkbox" name="maintenance_mode" <?= $g('maintenance_mode', '0') === '1' ? 'checked' : '' ?>> Maintenance mode <small class="muted">(customers see a "back soon" page; admin keeps working)</small></label>
<label class="switch"><input type="checkbox" name="accepting_orders" <?= $g('accepting_orders', '1') === '1' ? 'checked' : '' ?>> Accepting new orders</label>
<label class="switch"><input type="checkbox" name="demo_mode" <?= $g('demo_mode', '1') === '1' ? 'checked' : '' ?>> Demo payment mode <small class="muted">(shows “Simulate payment” — turn OFF in real use)</small></label></div>
<button class="btn btn-primary">💾 Save settings</button></form>

<?php elseif ($tab === 'security'): ?>
<div class="panel-grid pg-eq">
<form method="post" class="card glass panel"><?= csrf_field() ?><input type="hidden" name="act" value="password"><h3>Change my password</h3>
<div class="fld" style="margin-bottom:12px"><label>Current password</label><input class="glass-input" type="password" name="current" required></div>
<div class="fld" style="margin-bottom:12px"><label>New password <small>(8+ chars, letters &amp; numbers)</small></label><input class="glass-input" type="password" name="new" required></div>
<div class="fld" style="margin-bottom:16px"><label>Confirm new password</label><input class="glass-input" type="password" name="confirm" required></div><button class="btn btn-primary">Update password</button></form>
<?php if (($_SESSION['admin_role'] ?? '') === 'owner'): $admins = $pdo->query("SELECT name, username, role, last_login FROM admin ORDER BY id")->fetchAll(); ?>
<div class="card glass panel"><h3>Staff accounts</h3>
<?php foreach ($admins as $a): ?><div class="sum-line"><span><b><?= e($a['name']) ?></b> <span class="muted">@<?= e($a['username']) ?></span></span><span class="st-badge" style="--c:<?= $a['role'] === 'owner' ? '#a855f7' : '#3b82f6' ?>"><?= e($a['role']) ?></span></div><?php endforeach; ?>
<form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="act" value="add_admin"><div class="fgrid"><div class="fld"><label>Name</label><input class="glass-input" name="name" required></div><div class="fld"><label>Username</label><input class="glass-input" name="username" required></div><div class="fld full"><label>Role</label><select class="glass-input" name="role"><option value="staff">Staff — orders, billing, tables, requests (no menu/settings)</option><option value="kitchen">Kitchen — kitchen screen only</option><option value="waiter">Waiter</option><option value="manager">Manager — everything except settings</option><option value="owner">Owner — everything</option></select></div><div class="fld full"><label>Password</label><input class="glass-input" type="password" name="password" required></div></div><button class="btn btn-outline" style="margin-top:12px">Add manager</button></form></div>
<?php endif; ?></div>

<?php elseif ($tab === 'health'):
    $dups = $pdo->query("SELECT c.name cat, m.name, COUNT(*) n FROM menu_items m JOIN categories c ON c.id = m.category_id GROUP BY m.category_id, LOWER(TRIM(m.name)) HAVING n > 1")->fetchAll();
    $noimg = $pdo->query("SELECT m.id, m.name, c.name cat FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE c.status='active' AND NOT EXISTS (SELECT 1 FROM menu_item_media x WHERE x.menu_item_id = m.id) AND (m.image IS NULL OR m.image = '')")->fetchAll();
    $shared = $pdo->query("SELECT image_path, GROUP_CONCAT(m.name SEPARATOR ' / ') names FROM menu_item_media x JOIN menu_items m ON m.id = x.menu_item_id GROUP BY image_path HAVING COUNT(DISTINCT m.id) > 1")->fetchAll();
    $broken = []; foreach ($pdo->query("SELECT m.name, x.image_path FROM menu_item_media x JOIN menu_items m ON m.id = x.menu_item_id")->fetchAll() as $r) if (!is_file(dirname(__DIR__) . '/' . $r['image_path'])) $broken[] = $r; ?>
<div class="panel-grid pg-eq">
<div class="card glass panel"><h3>Duplicate dishes <span class="st-badge" style="--c:<?= $dups ? '#ef4444' : '#22c55e' ?>"><?= count($dups) ?></span></h3>
<?php foreach ($dups as $d): ?><div class="sum-line"><span><?= e($d['name']) ?> <span class="muted">· <?= e($d['cat']) ?></span></span><span>×<?= (int) $d['n'] ?></span></div><?php endforeach; ?>
<?php if ($dups): ?><form method="post" data-confirm="Remove duplicate dishes? The oldest copy of each is kept."><?= csrf_field() ?><input type="hidden" name="act" value="dedupe"><button class="btn btn-danger" style="margin-top:12px">Remove duplicates</button></form><?php else: ?><p class="muted">No duplicate dishes. A database rule also blocks new ones. ✅</p><?php endif; ?></div>
<div class="card glass panel"><h3>Dishes without a photo <span class="st-badge" style="--c:<?= $noimg ? '#f59e0b' : '#22c55e' ?>"><?= count($noimg) ?></span></h3>
<?php foreach ($noimg as $d): ?><div class="sum-line"><span><?= e($d['name']) ?> <span class="muted">· <?= e($d['cat']) ?></span></span><a class="btn btn-outline btn-sm" href="edit-item.php?id=<?= $d['id'] ?>">Add photo</a></div><?php endforeach; if (!$noimg) echo '<p class="muted">Every dish has a photo. ✅</p>'; ?></div>
<div class="card glass panel"><h3>Photo used by several dishes <span class="st-badge" style="--c:<?= $shared ? '#f59e0b' : '#22c55e' ?>"><?= count($shared) ?></span></h3>
<?php foreach ($shared as $d): ?><div class="sum-line"><span><?= e($d['names']) ?></span></div><?php endforeach; if (!$shared) echo '<p class="muted">Every photo belongs to exactly one dish. ✅</p>'; ?></div>
<div class="card glass panel"><h3>Missing photo files <span class="st-badge" style="--c:<?= $broken ? '#ef4444' : '#22c55e' ?>"><?= count($broken) ?></span></h3>
<?php foreach ($broken as $d): ?><div class="sum-line"><span><?= e($d['name']) ?></span><span class="muted"><?= e($d['image_path']) ?></span></div><?php endforeach; if (!$broken) echo '<p class="muted">All photo files exist on disk. ✅</p>'; ?></div>
</div>

<?php else: $log = $pdo->query("SELECT l.*, a.username FROM admin_log l LEFT JOIN admin a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 60")->fetchAll(); ?>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($log as $l): ?><tr><td class="sub"><?= date('d M, h:i A', strtotime($l['created_at'])) ?></td><td><?= e($l['username'] ?: '—') ?></td><td><code><?= e($l['action']) ?></code></td><td><?= e($l['detail']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
<?php admin_footer(); ?>
