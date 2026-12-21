<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
$pageTitle = "Contact";
$basePath = "..";
$activePage = "contact";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="container page-body">
    <div class="section-title" style="margin-top:0;">Contact Us <span class="tag">We'd love to hear from you</span></div>
    <div class="grid grid-2" style="align-items:start;">
        <div class="card">
            <h3 style="margin-bottom:14px;">Get in touch</h3>
            <p style="color:var(--text-dim);line-height:1.9;">
                📍 123,Food Street,Vallabh Vidyanagar,Anand,Gujarat-388120<br>
                📞 +91 XXXXX XXXXX<br>
                ✉️ smartnenu.demo@example.com<br>
                🕒 Monday-Friday:10:00 AM-11:00 PM<br>
                    Saturday-Sunday:10:00 AM-12:00 PM

            </p>
        </div>
        <div class="card" id="feedback">
            <h3 style="margin-bottom:14px;">Send feedback</h3>
            <p style="color:var(--text-dim);font-size:0.85rem;margin-bottom:14px;">This form doesn't send anywhere yet — wire it up to email or a database table when you're ready.</p>
            <div class="field"><label>Name</label><input type="text" placeholder="Your name"></div>
            <div class="field"><label>Message</label><textarea rows="4" placeholder="Tell us what you think..."></textarea></div>
            <button class="btn btn-primary" type="button" onclick="alert('Feedback form is a placeholder — connect it to email or a database when ready.')">Send</button>
        </div>
    </div>
</div>
<?php include "../includes/footer.php"; ?>
