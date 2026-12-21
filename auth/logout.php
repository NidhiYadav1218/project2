<?php
require_once "../config/database.php";

if (!empty($_SESSION['customer_id'])) log_activity($pdo, 'logout', 'Logged out');
session_unset();
session_destroy();

header("Location: ../customer/dashboard.php");
exit;
