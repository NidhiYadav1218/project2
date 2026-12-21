<?php
/**
 * api/media_api.php
 * Returns the ordered image list for a menu item OR a combo, for the
 * 3D/360 viewer. Empty array is a perfectly normal response — it just
 * means no photos have been uploaded yet, and the viewer falls back
 * to the animated 3D icon automatically.
 *
 * Usage: media_api.php?type=item&id=5
 *        media_api.php?type=combo&id=2
 */
require_once "../config/database.php";
header('Content-Type: application/json');

$type = $_GET['type'] ?? 'item';

/* BATCH MODE: ?type=item&ids=1,2,3 -> {map:{1:[...],2:[...]}}  (one request for a whole page of cards instead of one per card) */
if (isset($_GET['ids']) && $type !== 'combo') {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $_GET['ids'])))));
    $ids = array_slice($ids, 0, 300); $map = [];
    if ($ids) {
        try {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("SELECT menu_item_id, image_path FROM menu_item_media WHERE menu_item_id IN ($in) ORDER BY menu_item_id, sort_order ASC");
            $st->execute($ids);
            foreach ($st->fetchAll() as $r) $map[(int) $r['menu_item_id']][] = (preg_match('#^(https?:)?//|^\.\./|^/#', $r['image_path'])) ? $r['image_path'] : '../' . ltrim($r['image_path'], '/');
        } catch (PDOException $e) { $map = []; }
    }
    header('Cache-Control: public, max-age=300');
    echo json_encode(['success' => true, 'map' => (object) $map]); exit;
}
$id = (int) ($_GET['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => true, 'images' => []]);
    exit;
}

if ($type === 'combo') {
    $stmt = $pdo->prepare("SELECT image_path FROM combo_media WHERE combo_id = ? ORDER BY sort_order ASC");
} else {
    $stmt = $pdo->prepare("SELECT image_path FROM menu_item_media WHERE menu_item_id = ? ORDER BY sort_order ASC");
}

try {
    $stmt->execute([$id]);
    $images = array_map(function ($p) {
        // stored as 'assets/uploads/...'; pages live one folder deep (customer/), so prefix '../'
        return (preg_match('#^(https?:)?//|^\.\./|^/#', $p)) ? $p : '../' . ltrim($p, '/');
    }, array_column($stmt->fetchAll(), 'image_path'));
} catch (PDOException $e) {
    // menu_item_media / combo_media tables don't exist yet (migration.sql
    // not run) — degrade gracefully instead of breaking the viewer.
    $images = [];
}

echo json_encode(['success' => true, 'images' => $images]);
