<?php
require_once __DIR__ . '/_init.php'; admin_require();
$q = trim($_GET['q'] ?? ''); $act = trim($_GET['action'] ?? '');
$w = ['1=1']; $p = [];
if ($q !== '') { $w[] = "(l.detail LIKE ? OR a.username LIKE ? OR l.action LIKE ?)"; array_push($p, "%$q%", "%$q%", "%$q%"); }
if ($act !== '') { $w[] = "l.action = ?"; $p[] = $act; }
$where = implode(' AND ', $w);
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="activity-log-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Time', 'User', 'Action', 'Detail']);
    $e = $pdo->prepare("SELECT l.created_at, a.username, l.action, l.detail FROM admin_log l LEFT JOIN admin a ON a.id = l.admin_id WHERE $where ORDER BY l.id DESC LIMIT 5000"); $e->execute($p);
    foreach ($e->fetchAll(PDO::FETCH_NUM) as $r) fputcsv($o, $r); exit;
}
$c = $pdo->prepare("SELECT COUNT(*) FROM admin_log l LEFT JOIN admin a ON a.id = l.admin_id WHERE $where"); $c->execute($p);
[$off, $per, $pager] = paginate((int) $c->fetchColumn(), 30);
$st = $pdo->prepare("SELECT l.*, a.username FROM admin_log l LEFT JOIN admin a ON a.id = l.admin_id WHERE $where ORDER BY l.id DESC LIMIT $per OFFSET $off"); $st->execute($p); $rows = $st->fetchAll();
$actions = $pdo->query("SELECT DISTINCT action FROM admin_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
admin_header($pdo, 'Activity log', 'audit', 'Who did what and when: logins, status changes, settings, price edits, printing and more.');
?>
<form class="toolbar" method="get"><input class="glass-input grow" name="q" value="<?= e($q) ?>" placeholder="Search user, action or detail…">
<select class="glass-input" name="action"><option value="">All actions</option><?php foreach ($actions as $a): ?><option <?= $a === $act ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
<button class="btn btn-primary btn-sm">Filter</button> <a class="btn btn-outline btn-sm" href="?export=1&q=<?= urlencode($q) ?>&action=<?= urlencode($act) ?>">⬇ CSV</a></form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="sub"><?= date('d M Y, h:i:s A', strtotime($r['created_at'])) ?></td><td><?= e($r['username'] ?? 'system') ?></td><td><span class="st-badge" style="--c:#8b5cf6"><?= e($r['action']) ?></span></td><td class="sub"><?= e($r['detail'] ?? '') ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted center" style="padding:26px">Nothing found.</td></tr><?php endif; ?></tbody></table></div></div><?= $pager ?>
<?php admin_footer(); ?>
