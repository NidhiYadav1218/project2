<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
$pageTitle = "Policies";
$basePath = "..";
$activePage = "policies";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Policies</div>
    <div class="card" id="privacy" style="margin-bottom:18px;">
        <h3>Privacy Policy</h3>
        <p style="color:var(--text-dim);margin-top:10px;line-height:1.8;">Placeholder text — replace with how you collect, use and store customer data (accounts, orders, favorites).</p>
    </div>
    <div class="card" id="terms" style="margin-bottom:18px;">
        <h3>Terms of Service</h3>
        <p style="color:var(--text-dim);margin-top:10px;line-height:1.8;">Placeholder text — replace with the rules for using this site and placing orders.</p>
    </div>
    <div class="card" id="refund">
        <h3>Refund Policy</h3>
        <p style="color:var(--text-dim);margin-top:10px;line-height:1.8;">Placeholder text — replace with your refund / cancellation rules.</p>
    </div>
</div>
<?php include "../includes/footer.php"; ?>
