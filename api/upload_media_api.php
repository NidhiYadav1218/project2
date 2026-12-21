<?php
/**
 * api/upload_media_api.php — upload photos for a dish or combo (login required).
 * POST multipart: type=item|combo, id=<int>, images[]=files   (files are used in filename order for 360°)
 * POST: action=clear, type, id  -> remove all photos of that dish/combo
 */
require_once "../config/database.php";
header('Content-Type: application/json');

if (empty($_SESSION['customer_id'])) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Login required']); exit; }

$type = ($_POST['type'] ?? 'item') === 'combo' ? 'combo' : 'item';
$id = (int) ($_POST['id'] ?? 0);
if (!$id) { echo json_encode(['success'=>false,'message'=>'Choose an item first']); exit; }

$table = $type === 'combo' ? 'combo_media' : 'menu_item_media';
$col   = $type === 'combo' ? 'combo_id' : 'menu_item_id';
$dir   = $type === 'combo' ? 'combos' : 'menu';
$root  = dirname(__DIR__) . "/assets/uploads/$dir/";

if (($_POST['action'] ?? '') === 'clear') {
    $pdo->prepare("DELETE FROM $table WHERE $col = ?")->execute([$id]);
    echo json_encode(['success'=>true,'message'=>'All photos removed']); exit;
}

if (empty($_FILES['images'])) { echo json_encode(['success'=>false,'message'=>'No files received']); exit; }
if (!is_dir($root)) mkdir($root, 0775, true);

$allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
$names = $_FILES['images']['name']; $tmp = $_FILES['images']['tmp_name']; $err = $_FILES['images']['error']; $size = $_FILES['images']['size'];

// keep filename order (frame-00, frame-01, ...) so the 360° spin runs in the right sequence
$order = array_keys($names);
usort($order, fn($a, $b) => strnatcasecmp($names[$a], $names[$b]));

$start = (int) $pdo->query("SELECT COALESCE(MAX(sort_order)+1,0) FROM $table WHERE $col = $id")->fetchColumn();
$ins = $pdo->prepare("INSERT INTO $table ($col, image_path, sort_order) VALUES (?,?,?)");
$saved = 0; $skipped = [];
$finfo = new finfo(FILEINFO_MIME_TYPE);

foreach ($order as $i) {
    if ($err[$i] !== UPLOAD_ERR_OK || $size[$i] > 8 * 1024 * 1024) { $skipped[] = $names[$i]; continue; }
    $mime = $finfo->file($tmp[$i]);
    if (!isset($allowed[$mime])) { $skipped[] = $names[$i]; continue; }
    $file = "{$type}{$id}-" . str_pad($start + $saved, 3, '0', STR_PAD_LEFT) . '-' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    if (move_uploaded_file($tmp[$i], $root . $file)) {
        $ins->execute([$id, "assets/uploads/$dir/$file", $start + $saved]);
        $saved++;
    } else { $skipped[] = $names[$i]; }
}
echo json_encode(['success'=>$saved>0,'saved'=>$saved,'skipped'=>$skipped,
    'message'=>$saved ? "$saved photo(s) uploaded" . ($saved > 1 ? ' — 360° spin is now active' : '') : 'Nothing uploaded (JPG/PNG/WEBP up to 8 MB)']);
