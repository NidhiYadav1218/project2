<?php
require_once "../config/database.php";

function generateOtp(): string {
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}
function hashOtp(string $otp): string {
    return hash('sha256', $otp);
}

$error = "";
$demoOtpMessage = "";

$step = !empty($_SESSION['fp_identifier']) ? 'verify' : 'request';

if (isset($_GET['restart'])) {
    unset($_SESSION['fp_identifier']);
    header("Location: forgot-password.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---------- STEP 1: request OTP ----------
    if ($step === 'request' && isset($_POST['identifier'])) {
        $identifier = trim($_POST['identifier']);

        if ($identifier === '') {
            $error = "Please enter your registered email or mobile number.";
        } else {
            $identifier = valid_mobile(norm_mobile($identifier)) ? norm_mobile($identifier) : $identifier;
            if (!rate_allow($pdo, 'otp_request', 8, 900) || !rate_allow($pdo, 'otp_req:' . md5(strtolower($identifier)), 3, 900)) {
                $error = "Too many code requests. Please wait 15 minutes and try again.";
            } else {
                $stmt = $pdo->prepare("SELECT id, email, mobile FROM customers WHERE email = ? OR mobile = ? LIMIT 1");
                $stmt->execute([$identifier, $identifier]);
                $customer = $stmt->fetch();
                // Same screen whether or not the account exists, so nobody can test which numbers are registered.
                if ($customer) {
                    $otp = generateOtp();
                    $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));
                    $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE identifier = ? AND user_type = 'customer' AND is_used = 0")->execute([$identifier]);
                    $pdo->prepare("INSERT INTO password_resets (user_type, identifier, otp_hash, expires_at, is_used) VALUES ('customer', ?, ?, ?, 0)")
                        ->execute([$identifier, hashOtp($otp), $expiresAt]);
                    // The OTP is shown on screen ONLY in demo mode (no SMS gateway). In real use, staff read it from Admin > Customers after checking who is asking.
                    if (setting($pdo, 'demo_mode', '0') === '1') $demoOtpMessage = "Demo mode: your verification code is <strong>$otp</strong> (valid 10 minutes).";
                    else $pdo->prepare("INSERT INTO admin_log (admin_id, action, detail) VALUES (NULL, 'otp_request', ?)")->execute(["OTP $otp for " . $identifier]);
                }
                $_SESSION['fp_identifier'] = $identifier;
                $step = 'verify';
                if ($demoOtpMessage === '') $demoOtpMessage = "If this account exists, a code has been prepared. Ask the restaurant staff for your code (they will verify who you are first).";
            }
        }
    }

    // ---------- STEP 2: verify OTP ----------
    if ($step === 'verify' && isset($_POST['otp'])) {
        $identifier = $_SESSION['fp_identifier'];
        $entered = implode('', array_map('trim', $_POST['otp']));

        if (strlen($entered) !== 6 || !ctype_digit($entered)) {
            $error = "Please enter the complete 6-digit code.";
        } else {
            $stmt = $pdo->prepare("
                SELECT id, otp_hash, expires_at, is_used, attempts FROM password_resets
                WHERE identifier = ? AND user_type = 'customer'
                ORDER BY id DESC LIMIT 1
            ");
            $stmt->execute([$identifier]);
            $reset = $stmt->fetch();

            if (!$reset) {
                $error = "No verification request found. Please start again.";
            } elseif ($reset['is_used']) {
                $error = "This code has already been used.";
            } elseif (strtotime($reset['expires_at']) < time()) {
                $error = "This code has expired. Please request a new one.";
            } elseif ((int) $reset['attempts'] >= 5) {
                $error = "Too many wrong codes. Please request a new code.";
            } elseif (!hash_equals($reset['otp_hash'], hashOtp($entered))) {
                $pdo->prepare("UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?")->execute([$reset['id']]);
                $left = max(0, 4 - (int) $reset['attempts']);
                $error = "Incorrect code. " . ($left > 0 ? "$left tries left." : "Please request a new code.");
            } else {
                $_SESSION['reset_verified'] = true;
                $_SESSION['reset_identifier'] = $identifier;
                $_SESSION['reset_token_id'] = $reset['id'];
                unset($_SESSION['fp_identifier']);
                header("Location: reset-password.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password | Smart Menu</title>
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

<?php if ($step === 'request'): ?>

    <div class="auth-icon">🔑</div>
    <h1>Forgot Password</h1>
    <p class="sub">Enter your registered email or mobile number and we'll send you a verification code.</p>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST">
        <div class="field">
            <label>Email or Mobile Number</label>
            <input type="text" name="identifier" placeholder="you@example.com or 9876543210" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Send Verification Code</button>
    </form>

<?php else: ?>

    <div class="auth-icon">✉️</div>
    <h1>Verify Code</h1>
    <p class="sub">Enter the 6-digit code sent to<br><strong><?= htmlspecialchars($_SESSION['fp_identifier']) ?></strong></p>

    <?php if ($demoOtpMessage): ?><div class="alert alert-demo"><?= $demoOtpMessage ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST">
        <div class="otp-boxes">
            <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" required>
            <?php endfor; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Verify Code</button>
    </form>

    <p class="auth-footer">Didn't get the code? <a href="forgot-password.php?restart=1">Resend</a></p>

<?php endif; ?>

    <p class="auth-footer">Remembered your password? <a href="login.php">Back to Login</a></p>
</div>
</div>

<script>
  const boxes = document.querySelectorAll('.otp-boxes input');
  boxes.forEach((box, i) => {
    box.addEventListener('input', () => {
      box.value = box.value.replace(/[^0-9]/g, '');
      if (box.value && i < boxes.length - 1) boxes[i + 1].focus();
    });
    box.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !box.value && i > 0) boxes[i - 1].focus();
    });
  });
</script>

<script src="../assets/js/v3.js" defer></script>
</body>
</html>
