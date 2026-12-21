<?php
require_once "../config/database.php";
require_once "../includes/_ensure_username.php";

// remember where to return after login (only same-site paths)
if (!empty($_GET['next'])) {
    $n = $_GET['next'];
    if ($n[0] === '/' && substr($n, 0, 2) !== '//' && strpos($n, '://') === false && strpos($n, '\\') === false) {
        $_SESSION['next_url'] = $n;
    }
}
function after_login_target() {
    $t = $_SESSION['next_url'] ?? '../customer/dashboard.php';
    unset($_SESSION['next_url']);
    return $t;
}
if (!empty($_SESSION['customer_id'])) {
    header("Location: " . after_login_target());
    exit;
}

$notice = !empty($_GET['registered']) ? "Registration successful! Please log in." : "";

// AJAX login (the mini login page posts JSON to this same file)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data       = json_decode(file_get_contents('php://input'), true) ?: [];
    $identifier = trim($data['username'] ?? '');
    $password   = trim($data['password'] ?? '');

    header('Content-Type: application/json');

    if ($identifier === '' || $password === '') {
        echo json_encode(['success' => false, 'message' => 'Please enter both your email/mobile/username and password.']);
        exit;
    }

    if ($lock = login_locked($pdo, $identifier)) { echo json_encode(['success' => false, 'message' => $lock]); exit; }
    $stmt = $pdo->prepare("
        SELECT id, name, password FROM customers
        WHERE email = :id OR mobile = :id OR username = :id LIMIT 1
    ");
    $stmt->execute(['id' => $identifier]);
    $customer = $stmt->fetch();

    if (!$customer || !password_verify($password, $customer['password'])) {
        login_failed($pdo, $identifier);
        echo json_encode(['success' => false, 'message' => 'Invalid email/mobile/username or password.']);
        exit;
    }

    login_succeeded($pdo, $identifier, $customer);
    echo json_encode([
        'success'  => true,
        'message'  => 'Login successful! Welcome back, ' . $customer['name'],
        'redirect' => after_login_target()
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" ng-app="loginApp">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | Smart Menu</title>
<link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg"><link rel="icon" type="image/png" href="../assets/images/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Poppins:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<script src="../assets/vendor/angular.min.js"></script>
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, Helvetica, sans-serif;
}

body {
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    background: url("../assets/images/mini-bg.jpeg") center center / cover no-repeat;
    padding: 60px 20px;
}
.stage {
    position: relative;
    width: 320px;
    max-width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
}

/* Girl sits in normal flow, above the card, with a fixed negative-margin overlap */
.girl-wrap {
    position: relative;
    width: 90%;
    margin-bottom: -150px;
    z-index: 3;
    animation: floatGirl 3s infinite ease-in-out;
}

.girl-image {
    width: 100%;
    display: block;
    filter: drop-shadow(0 15px 20px rgba(0, 0, 0, .2));
}

@keyframes floatGirl {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-10px); }
}

/* Transparent glass card */
.login-card {
    width: 660px;          
    max-width: 100vw;
    background: rgba(255, 255, 255, 0.18);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: 34px;
    padding: 90px 24px 24px;
    position: relative;
    box-shadow: 0 25px 60px rgba(0, 0, 0, .2);
    z-index: 1;
}

/* Floating icons, anchored to the girl wrap */
.floating {
    position: absolute;
    height: 50px;
    width: 50px;
    background: white;
    border-radius: 18px;
    display: flex;
    justify-content: center;
    align-items: center;
    color: #8d79ff;
    font-size: 18px;
    box-shadow: 0 10px 25px rgba(0, 0, 0, .18);
    animation: floatIcon 4s infinite ease-in-out;
    z-index: 4;
}

@keyframes floatIcon {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-8px); }
}

.profile-icon {
    top: 20%;
    left: 8%;
    background: linear-gradient(135deg, #b9a4ff, #8d79ff);
    color: white;
    border-radius: 18px 18px 18px 4px;
}

.lock-icon {
    top: 0%;
    right: 8%;
    animation-delay: .5s;
}

.check-icon {
    top: 48%;
    right: 0%;
    border-radius: 50%;
    background: #ffcfa8;
    color: white;
    animation-delay: 1s;
}

.heading {
    text-align: center;
}

.heading h1 {
    font-size: 32px;
    color: #222;
}

.heading p {
    color: #444;
    margin-top: 8px;
    margin-bottom: 26px;
}

.input-box {
    height: 54px;
    border-radius: 30px;
    background: rgba(255, 255, 255, 0.55);
    display: flex;
    align-items: center;
    padding: 0 20px;
    margin-bottom: 16px;
    box-shadow: 0 5px 15px rgba(0, 0, 0, .08);
    transition: box-shadow .2s ease;
}

.input-box:focus-within {
    box-shadow: 0 0 0 3px rgba(141, 121, 255, .35), 0 5px 15px rgba(0, 0, 0, .08);
}

.input-box i {
    color: #8d79ff;
    font-size: 16px;
}

.input-box input {
    flex: 1;
    border: none;
    outline: none;
    background: transparent;
    margin-left: 13px;
    font-size: 15px;
    color: #222;
}

.input-box input::placeholder {
    color: #555;
}

.eye {
    cursor: pointer;
}

.forgot {
    display: block;
    text-align: right;
    margin-bottom: 22px;
    text-decoration: none;
    color: #6f5fe0;
    font-size: 13px;
    font-weight: 600;
}

.login-btn {
    width: 100%;
    height: 54px;
    border: none;
    border-radius: 30px;
    background: linear-gradient(90deg, #ff8ab6, #8b7cff);
    color: white;
    font-size: 17px;
    font-weight: bold;
    cursor: pointer;
    transition: transform .2s ease, box-shadow .2s ease;
}

.login-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 25px rgba(139, 124, 255, .4);
}

.login-btn:focus-visible,
a:focus-visible {
    outline: 3px solid #6f63ff;
    outline-offset: 2px;
}

.signup {
    text-align: center;
    margin-top: 24px;
    color: #333;
    font-size: 13px;
}

.signup a {
    text-decoration: none;
    color: #5a4ae0;
    font-weight: bold;
}

@media (max-width: 460px) {
    .stage {
        width: 300px;
    }
    .login-card {
        padding: 70px 20px 22px;
        border-radius: 30px;
    }
    .heading h1 {
        font-size: 26px;
    }
    .girl-wrap {
        margin-bottom: -85px;
    }
}

.form-message {
    text-align: center;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 14px;
    min-height: 16px;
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

.form-message.error { color: #d33; }
.form-message.success { color: #1a8a4a; }
</style>
<link rel="stylesheet" href="../assets/css/v3.css">
</head>

<body ng-controller="LoginController">

<div class="stage">

    <div class="brand-title">
    <img class="bt-logo" src="../assets/images/logo.svg" alt="Smart Digital Menu Display logo">
    <h2>Smart Menu<b>Display</b></h2>
    <p>Scan &bull; Order &bull; Enjoy</p>
</div>

    <div class="girl-wrap">
        <img src="../assets/images/mini-girl.png" class="girl-image" alt="Girl illustration">

        <div class="floating profile-icon">
            <i class="fa-solid fa-user"></i>
        </div>

        <div class="floating lock-icon">
            <i class="fa-solid fa-lock"></i>
        </div>

        <div class="floating check-icon">
            <i class="fa-solid fa-check"></i>
        </div>
    </div>

    <div class="login-card">

        <div class="heading">
            <h1>Welcome Back!</h1>
            <p>Login to continue</p>
        </div>

        <div class="form-message" ng-class="messageType">{{ message }}</div>

        <form ng-submit="login()">

            <div class="input-box">
                <i class="fa-solid fa-user"></i>
                <input type="text" placeholder="Email, Mobile or Username" ng-model="username">
            </div>

            <div class="input-box">
                <i class="fa-solid fa-lock"></i>
                <input type="{{passwordType}}" placeholder="Password" ng-model="password">
                <i class="fa-solid" ng-class="passwordType == 'password' ? 'fa-eye' : 'fa-eye-slash'"
                   ng-click="showPassword()"></i>
            </div>

            <a href="forgot-password.php" class="forgot">Forgot Password?</a>

            <button type="submit" class="login-btn">Login</button>

        </form>

        <p class="signup">
            Don't have an account?
            <a href="register.php">Register</a>
        </p>

    </div>

</div>

<script>
var app = angular.module("loginApp", []);

app.controller("LoginController", function ($scope, $http) {

    $scope.passwordType = "password";
    $scope.message = <?= json_encode($notice) ?>;
    $scope.messageType = <?= $notice !== "" ? "'success'" : "''" ?>;

    $scope.showPassword = function () {
        $scope.passwordType = $scope.passwordType === "password" ? "text" : "password";
    };

    $scope.login = function () {
        $scope.message = "";

        if (!$scope.username || !$scope.password) {
            $scope.message = "Please enter username and password";
            $scope.messageType = "error";
            return;
        }

        // Posts back to this same file (login.php), which handles
        // the login check in the PHP block at the top of the page.
        $http.post("login.php", {
            username: $scope.username,
            password: $scope.password
        }).then(function (response) {
            if (response.data.success) {
                $scope.message = response.data.message;
                $scope.messageType = "success";
                window.location.href = response.data.redirect || "../customer/dashboard.php";
            } else {
                $scope.message = response.data.message;
                $scope.messageType = "error";
            }
        }, function () {
            $scope.message = "Server error. Please try again.";
            $scope.messageType = "error";
        });
    };

});
</script>
<script src="../assets/js/v3.js" defer></script>
</body>
</html>
