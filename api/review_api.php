<?php
/** api/review_api.php — dish reviews. list (public) | save (login + must have ordered the dish). */
require_once "../config/database.php";
header('Content-Type: application/json');
function out(bool $ok, string $m, array $x = []) { echo json_encode(['success' => $ok, 'message' => $m] + $x); exit; }
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $b['action'] ?? ($_GET['action'] ?? 'list');
$item = (int) ($b['item_id'] ?? ($_GET['item_id'] ?? 0));
if (!$item) out(false, 'Dish not found');

if ($action === 'list') {
    $st = $pdo->prepare("SELECT r.rating, r.comment, r.created_at, c.name FROM item_reviews r JOIN customers c ON c.id = r.customer_id WHERE r.menu_item_id = ? AND r.status = 'visible' ORDER BY r.id DESC LIMIT 30");
    $st->execute([$item]);
    $rows = array_map(function ($r) {   // show "Rahul S." not the full name
        $p = preg_split('/\s+/', trim($r['name'])); $n = $p[0] . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : '');
        return ['name' => $n, 'rating' => (int) $r['rating'], 'comment' => $r['comment'], 'date' => date('d M Y', strtotime($r['created_at']))];
    }, $st->fetchAll());
    $sm = $pdo->prepare("SELECT ROUND(AVG(rating),1) a, COUNT(*) n FROM item_reviews WHERE menu_item_id = ? AND status = 'visible'"); $sm->execute([$item]); $s = $sm->fetch();
    $dist = $pdo->prepare("SELECT rating, COUNT(*) n FROM item_reviews WHERE menu_item_id = ? AND status = 'visible' GROUP BY rating"); $dist->execute([$item]);
    out(true, '', ['reviews' => $rows, 'avg' => $s['a'] !== null ? (float) $s['a'] : null, 'count' => (int) $s['n'], 'dist' => $dist->fetchAll(PDO::FETCH_KEY_PAIR)]);
}
if ($action === 'save') {
    if (empty($_SESSION['customer_id'])) out(false, 'Please log in to write a review.', ['login' => true]);
    $cid = (int) $_SESSION['customer_id'];
    $rating = (int) ($b['rating'] ?? 0); if ($rating < 1 || $rating > 5) out(false, 'Please choose 1 to 5 stars.');
    $comment = mb_substr(trim(strip_tags((string) ($b['comment'] ?? ''))), 0, 300);
    if (!rate_allow($pdo, 'review', 30, 3600)) out(false, 'Too many reviews in a short time. Please try later.');
    $own = $pdo->prepare("SELECT 1 FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.menu_item_id = ? AND o.customer_id = ? AND o.status <> 'cancelled' LIMIT 1");
    $own->execute([$item, $cid]);
    if (!$own->fetchColumn()) out(false, 'Order this dish first, then you can review it.');
    $pdo->prepare("INSERT INTO item_reviews (menu_item_id, customer_id, rating, comment) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), status = 'visible', created_at = NOW()")
        ->execute([$item, $cid, $rating, $comment !== '' ? $comment : null]);
    log_activity($pdo, 'review', 'Rated dish #' . $item . ' with ' . $rating . ' star(s)');
    out(true, 'Thanks for your review!');
}
out(false, 'Unknown action');
