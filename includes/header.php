<?php
$pageTitle = $pageTitle ?? 'Smart Menu';
$basePath  = $basePath ?? '.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>window.SM_USER_ID = <?= (int)($_SESSION['customer_id'] ?? 0) ?>;</script>
<script>(function(){try{var t=localStorage.getItem("smartmenu_theme");if(t==="light")document.documentElement.setAttribute("data-theme","light");}catch(e){}})();</script>
<meta name="theme-color" content="#12091f">
<link rel="manifest" href="<?= $basePath ?>/manifest.php">
<link rel="icon" type="image/svg+xml" href="<?= $basePath ?>/assets/images/favicon.svg">
<link rel="icon" type="image/png" href="<?= $basePath ?>/assets/images/favicon.png">
<link rel="apple-touch-icon" href="<?= $basePath ?>/assets/images/icon-192.png">
<title><?= htmlspecialchars($pageTitle) ?> | <?= isset($pdo) ? htmlspecialchars(setting($pdo, 'restaurant_name', 'Smart Menu')) : 'Smart Menu' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/style.css">
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/v2.css">
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/v3.css">
</head>
<body>