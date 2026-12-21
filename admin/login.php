<?php
require_once __DIR__ . '/../config/database.php';
if (!empty($_SESSION['admin_id'])) { header('Location: dashboard.php'); exit; }
$err = '';
$_SESSION['adm_fail'] = array_filter($_SESSION['adm_fail'] ?? [], fn($t) => $t > time() - 600);   // failures in the last 10 min
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // lockout per account and per IP, stored in the DB so deleting cookies does not reset it
    $uKey = 'adminlogin:' . md5(mb_strtolower(trim($_POST['username'] ?? '')));
    if (count($_SESSION['adm_fail']) >= 5 || rate_count($pdo, $uKey, 600) >= 5 || rate_count($pdo, 'adminloginip', 600) >= 25) { $err = 'Too many failed attempts. Please wait 10 minutes and try again.'; }
    else {
        $st = $pdo->prepare("SELECT * FROM admin WHERE username = ? OR email = ?");
        $u = trim($_POST['username'] ?? ''); $st->execute([$u, $u]);
        $a = $st->fetch();
        if ($a && password_verify($_POST['password'] ?? '', $a['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $a['id']; $_SESSION['admin_name'] = $a['name']; $_SESSION['admin_role'] = $a['role'];
            $_SESSION['adm_fail'] = []; unset($_SESSION['adm_default_pw']); rate_clear($pdo, $uKey);
            $pdo->prepare("UPDATE admin SET last_login = NOW() WHERE id = ?")->execute([$a['id']]);
            admin_log($pdo, 'login', $a['username']);
            header('Location: ' . ($a['role'] === 'waiter' ? 'waiter.php' : ($a['role'] === 'kitchen' ? 'kitchen.php' : 'dashboard.php'))); exit;
        }
        $_SESSION['adm_fail'][] = time(); rate_hit($pdo, $uKey); rate_hit($pdo, 'adminloginip');
        $err = 'Wrong username or password.';
    }
}
$rn = setting($pdo, 'restaurant_name', 'Smart Menu');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>(function(){try{var t=localStorage.getItem("smartmenu_theme");if(t==="light")document.documentElement.setAttribute("data-theme","light");}catch(e){}})();</script>
<title>Admin login · <?= e($rn) ?></title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/v2.css"><link rel="stylesheet" href="../assets/css/admin.css">
</head><body class="admin">
<div class="adm-login"><div class="card glass-strong">
    <div style="text-align:center;margin-bottom:22px;"><span class="brand-mark logo-slot" style="width:64px;height:64px;margin:0 auto 10px;display:flex;"><img src="../assets/images/logo.svg" alt="logo" width="64" height="64"></span>
        <h2><?= e($rn) ?> Admin</h2><p class="muted">Sign in to manage your restaurant</p></div>
    <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
    <form method="post" autocomplete="off"><?= csrf_field() ?>
        <div class="fld" style="margin-bottom:14px;"><label>Username or email</label><input class="glass-input" name="username" required autofocus></div>
        <div class="fld" style="margin-bottom:18px;"><label>Password</label><input class="glass-input" type="password" name="password" required></div>
        <button class="btn btn-primary" style="width:100%;">Sign in</button>
    </form>
    <?php if (setting($pdo, 'demo_mode', '1') === '1'): ?><p class="muted center" style="margin-top:16px;font-size:.8rem;">Demo login: <b>admin</b> / <b>admin123</b> — change it in Settings.</p><?php endif; ?>
    <p class="center" style="margin-top:8px;"><a href="../customer/dashboard.php" style="color:var(--purple-3);font-size:.85rem;">← Back to restaurant site</a></p>
</div></div></body></html>
