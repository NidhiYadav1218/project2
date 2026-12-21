<?php
require_once __DIR__ . '/../config/database.php';
admin_log($pdo, 'logout');
unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
header('Location: login.php'); exit;
