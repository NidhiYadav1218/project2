<?php
require_once "../config/database.php";
require_once "../includes/auth_optional.php";
$pageTitle = "About";
$basePath = "..";
$activePage = "about";
include "../includes/header.php";
include "../includes/navbar.php";
?>
<div class="about-hero">
    <div class="about-blob about-blob-1"></div>
    <div class="about-blob about-blob-2"></div>
    <div class="container about-hero-inner">
        <span class="about-kicker">✨ no cap, just good food</span>
        <h1>We put <span class="grad-text">5 cuisines</span><br>on one menu.<br>You're welcome.</h1>
        <p class="about-sub">Indian, Italian, Japanese, Korean, Mexican — all fresh, all made to order, zero judgment if you order from three of them at once.</p>
        <div class="about-stats">
            <div><strong>194+</strong><span>dishes on the menu</span></div>
            <div><strong>5</strong><span>cuisines, one app</span></div>
            <div><strong>100%</strong><span>made to order</span></div>
        </div>
    </div>
</div>

<div class="container page-body">
    <div class="about-grid">
        <div class="about-card">
            <div class="about-emoji">🍜</div>
            <h3>Actually fresh</h3>
            <p>Nothing's sitting under a heat lamp waiting for you. We fire it up when you order it — that's the whole deal.</p>
        </div>
        <div class="about-card">
            <div class="about-emoji">📸</div>
            <h3>See it before you order</h3>
            <p>Real photos, 3D tilt, even 360° spins on some dishes. No more "it looked nothing like the picture."</p>
        </div>
        <div class="about-card">
            <div class="about-emoji">🌍</div>
            <h3>Five vibes, one menu</h3>
            <p>Craving ramen AND tacos? Say less. Switch cuisines without switching apps.</p>
        </div>
        <div class="about-card">
            <div class="about-emoji">⚡</div>
            <h3>Built different</h3>
            <p>Browse everything with zero login. We only ask you to sign in when you're actually ready to order.</p>
        </div>
    </div>

    <div class="about-cta">
        <h2>Okay but what are you waiting for</h2>
        <p>The menu isn't going to eat itself.</p>
        <a href="categories.php" class="btn btn-primary">Browse the menu →</a>
    </div>

    <div class="about-editable">
        <h3>👋 For the owner</h3>
        <p>This section's copy is written to feel fun and shareable — swap in your own story, founding year, or mission whenever you're ready. Everything here is just plain HTML in <code>customer/about.php</code>.</p>
    </div>
</div>
<?php include "../includes/footer.php"; ?>
