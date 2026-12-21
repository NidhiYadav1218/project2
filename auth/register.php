<?php
require_once "../config/database.php";
require_once "../includes/_ensure_username.php";

if (!empty($_SESSION['customer_id'])) {
    header("Location: ../customer/dashboard.php");
    exit;
}

$message = "";

if (isset($_POST['register'])) {

    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $mobile   = trim($_POST['mobile'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm'] ?? '');

    if ($name === '' || $mobile === '' || $username === '' || $password === '') {
        $message = "Please fill in all the required fields.";
    } elseif ($password !== $confirm) {
        $message = "Passwords do not match.";
    } else {
        [$okReg, $msgReg] = register_customer($pdo, ['name' => $name, 'email' => $email, 'mobile' => $mobile, 'username' => $username, 'password' => $password, 'referral' => $_POST['referral'] ?? ($_GET['ref'] ?? '')]);
        if ($okReg) { header("Location: login.php?registered=1"); exit; }
        $message = $msgReg;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Registration | Smart Menu</title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

*{
margin:0;
padding:0;
box-sizing:border-box;
font-family:'Poppins',sans-serif;
}

body{
min-height:100vh;
display:flex;
flex-direction:column;
justify-content:flex-start;
align-items:center;
background:url('../assets/images/mini-sbg.jpg') no-repeat center;
background-size:cover;
background-attachment:fixed;
padding:24px 14px;
overflow-x:hidden;
}

.main-container{
margin:auto 0;
width:100%;
display:flex;
flex-direction:column;
justify-content:center;
align-items:center;
}

/* girl stands at the LEFT EDGE of the screen; the card is centred and never touched by her */
.stage{ position:relative; width:480px; max-width:100%; display:flex; justify-content:center; }
.girl-wrap{ position:fixed; left:260px; bottom:0; z-index:1; pointer-events:none; }
.girl-image{ display:block; height:min(78vh,560px); width:auto; max-width:30vw; object-fit:contain; object-position:left bottom; animation:floatGirl 3s ease-in-out infinite; filter:drop-shadow(0 20px 25px rgba(0,0,0,.15)); }
@keyframes floatGirl{ 0%,100%{ transform:translateY(0);} 50%{ transform:translateY(-15px);} }

.login-card{
flex:0 0 auto;
width:480px;
max-width:100%;
margin-left:0;
padding:34px 40px;
background:rgba(255,255,255,.0.18);
backdrop-filter:blur(3px);
-webkit-backdrop-filter:blur(18px);
border-radius:32px;
box-shadow: 0 25px 60px rgba(0, 0, 0, .2);

}

@media (max-width:1060px){
.girl-wrap{ display:none; }
.login-card{ padding:28px 22px; }
}

.login-card h1{

font-size:32px;
color:#2b1852;
margin-bottom:5px;

}

.subtitle{

color:#222;
margin-bottom:20px;

}

.input-box{

width:100%;
height:55px;
background: rgba(255, 255, 255, 0.55);
border-radius:30px;
padding:0 15px;
margin-bottom:15px;
display:flex;
align-items:center;
box-shadow: 0 5px 15px rgba(0, 0, 0, .08);

}

.input-box input{

width:100%;
border:none;
outline:none;
background:transparent;
font-size:15px;

}

.register-btn{

width:100%;
height:55px;
border:none;
border-radius:18px;
background:linear-gradient(90deg,#7b5cff,#c07dff);
color:#fff;
font-size:18px;
cursor:pointer;
margin-top:10px;

}

.register-btn:hover{

opacity:.9;

}

.message{

padding:10px;
margin-bottom:15px;
border-radius:10px;
text-align:center;
font-weight:600;

}

.success{

background:#d4edda;
color:#155724;

}

.error{

background:#f8d7da;
color:#721c24;

}

.login-text{

margin-top:18px;
text-align:center;

}

.login-text a{

color:#7b5cff;
font-weight:600;

}

/* ===== brand title (Smart Digital Menu Display) ===== */
.brand-title{ text-align:center; margin:0 auto 6px; position:relative; z-index:5; animation:brandIn .9s ease both; }
.brand-title .bt-logo{ width:58px; height:58px; border-radius:17px; display:block; margin:0 auto 6px; box-shadow:0 10px 26px rgba(0,230,184,.35), 0 0 0 3px rgba(255,255,255,.55); }
.brand-title h2{ font-family:'Pacifico','Brush Script MT',cursive; font-weight:400; font-size:2.05rem; line-height:1.15; letter-spacing:.5px;
  background:linear-gradient(90deg,#6a4cff 0%,#d63fd0 38%,#ff5f8f 66%,#ff9a3c 100%); -webkit-background-clip:text; background-clip:text; color:transparent;
  filter:drop-shadow(0 2px 0 rgba(255,255,255,.85)) drop-shadow(0 6px 14px rgba(110,70,200,.35)); }
.brand-title h2 b{ display:block; font-family:'Poppins','Segoe UI',Arial,sans-serif; font-weight:700; font-size:.78rem; letter-spacing:.42em; text-transform:uppercase; margin-top:4px;
  background:linear-gradient(90deg,#00b894,#2e86ff); -webkit-background-clip:text; background-clip:text; color:transparent; filter:none; }
.brand-title p{ margin-top:6px; font-size:.72rem; letter-spacing:.3em; text-transform:uppercase; font-weight:600; color:#4b3a7a; text-shadow:0 1px 0 rgba(255,255,255,.7); }
@keyframes brandIn{ from{opacity:0; transform:translateY(-14px);} to{opacity:1; transform:none;} }
@media (max-width:460px){ .brand-title h2{ font-size:1.65rem; } .brand-title .bt-logo{ width:50px; height:50px; } }

</style>

<link rel="stylesheet" href="../assets/css/v3.css">
</head>

<body>

<div class="main-container">

<div class="brand-title">
    <img class="bt-logo" src="../assets/images/logo.svg" alt="Smart Digital Menu Display logo">
    <h2>Smart Menu<b>Display</b></h2>
    <p>Scan &bull; Order &bull; Enjoy</p>
</div>

<div class="stage">

<div class="girl-wrap">

<img src="../assets/images/mini-me.png" alt="" class="girl-image">

</div>

<div class="login-card">

<h1>Create Account</h1>

<p class="subtitle">Register to get started</p>

<?php if ($message != ""): ?>
<div class="message error"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">

<div class="input-box">
<input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" placeholder="Full Name" required maxlength="60" autocomplete="name">
</div>

<div class="input-box">
<input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="Email Address" required maxlength="100" autocomplete="email">
</div>

<div class="input-box">
<input type="text" name="mobile" value="<?= htmlspecialchars($_POST['mobile'] ?? '') ?>" placeholder="Mobile Number (10 digits)" required inputmode="numeric" maxlength="14" autocomplete="tel">
</div>

<div class="input-box">
<input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" placeholder="Username" required maxlength="30" autocomplete="username">
</div>

<div class="input-box">
<input type="password" name="password" placeholder="Password (letters + numbers)" required minlength="6" maxlength="72" autocomplete="new-password" data-strength>
</div>

<div class="input-box">
<input type="password" name="confirm" placeholder="Confirm Password" required>
</div>

<div class="input-box">
<input type="text" name="referral" value="<?= htmlspecialchars(strtoupper($_POST['referral'] ?? ($_GET['ref'] ?? ''))) ?>" placeholder="Referral code (optional)" maxlength="12" autocomplete="off">
</div>

<button type="submit" name="register" class="register-btn">
Register
</button>

<p class="login-text">
Already have an account?
<a href="login.php">Login</a>
</p>

</form>

</div>

</div>

</div>

<script src="../assets/js/v3.js" defer></script>
</body>
</html>