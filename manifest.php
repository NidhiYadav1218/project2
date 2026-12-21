<?php
/** manifest.php — web app manifest so the site can be installed on a phone's home screen. */
require_once __DIR__ . '/config/database.php';
header('Content-Type: application/manifest+json; charset=utf-8');
$rn = setting($pdo, 'restaurant_name', 'Smart Menu');
echo json_encode([
    'name' => $rn, 'short_name' => mb_substr($rn, 0, 12), 'description' => setting($pdo, 'tagline', 'Scan. Order. Enjoy.'),
    'start_url' => 'customer/dashboard.php', 'scope' => './', 'display' => 'standalone', 'orientation' => 'portrait',
    'background_color' => '#12091f', 'theme_color' => '#12091f', 'lang' => 'en-IN',
    'icons' => [
        ['src' => 'assets/images/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'assets/images/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'assets/images/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Menu', 'url' => 'customer/menu.php'],
        ['name' => 'Track order', 'url' => 'customer/track.php'],
        ['name' => 'Book a table', 'url' => 'customer/reserve.php'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
