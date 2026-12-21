<?php
/**
 * index.php — STARTING PAGE of the site (open http://localhost/person1/).
 * Flow: splash (this page) -> customer/dashboard.php (home).
 * The splash is shown EVERY time this page is opened.
 * Login / register are opened later, only when needed.
 */
require_once "config/database.php";

$_SESSION['splash_seen'] = 1;   // after this, customer pages can be browsed normally
include "splash.php";
exit;
