<?php
require_once "../config/database.php";

if (empty($_SESSION['reset_verified']) || empty($_SESSION['reset_identifier'])) {
    header("Location: forgot-password.php");
    exit;
}

$identifier = $_SESSION['reset_identifier'];
$error = "";
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($newPassword === '' || $confirmPassword === '') {
        $error = "Please fill in both password fields.";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "Passwords do not match.";
    } elseif ($pwProblem = password_problem($newPassword)) {
        $error = $pwProblem;
    } else {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        $pdo->prepare("UPDATE customers SET password = ? WHERE email = ? OR mobile = ?")
            ->execute([$hash, $identifier, $identifier]);

        if (!empty($_SESSION['reset_token_id'])) {
            $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?")
                ->execute([$_SESSION['reset_token_id']]);
        }
        $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE identifier = ? AND user_type = 'customer' AND is_used = 0")
            ->execute([$identifier]);

        unset($_SESSION['reset_verified'], $_SESSION['reset_identifier'], $_SESSION['reset_token_id']);
        log_activity($pdo, 'password_reset', 'Reset password with a verification code', null, null, 'Guest');
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password | Smart Menu</title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">
<script src="../assets/js/theme-fab.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/v3.css">
</head>
<body>

<div class="auth-shell">
<div class="auth-card">
<div style="text-align:center;margin-bottom:14px"><img src="../assets/images/logo.svg" alt="logo" width="52" height="52" style="border-radius:15px;box-shadow:0 8px 22px rgba(0,230,184,.3)"><div style="font-family:'Pacifico','Brush Script MT',cursive;font-size:1.5rem;margin-top:6px;background:linear-gradient(90deg,#6a4cff,#d63fd0,#ff9a3c);-webkit-background-clip:text;background-clip:text;color:transparent">Smart Digital Menu Display</div></div>
    <div class="auth-icon">🔒</div>
    <h1>Set New Password</h1>
    <p class="sub">Choose a strong new password for your account.</p>

    <?php if ($success): ?>
        <div class="alert alert-success">Password reset successfully. You can now log in.</div>
        <a href="login.php" class="btn btn-primary btn-block">Go to Login</a>
    <?php else: ?>

        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="POST">
            <div class="field">
                <label>New Password</label>
                <input type="password" name="new_password" placeholder="Enter new password" required>
                <div class="field-hint">Minimum 6 characters.</div>
            </div>
            <div class="field">
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" placeholder="Re-enter new password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Reset Password</button>
        </form>

    <?php endif; ?>
</div>
</div>

<script src="../assets/js/v3.js" defer></script>
</body>
</html>
