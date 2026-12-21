<?php
/**
 * admin/activity.php — everything customers (and guests) do on the website, live.
 * Filters: who, what, order code, date. Click a customer's name to see only their journey.
 * "Live" mode checks for new lines every 5 seconds without reloading the page.
 */
require_once __DIR__ . '/_init.php'; admin_require();
ensure_v4_schema($pdo);

$q = trim($_GET['q'] ?? ''); $act = trim($_GET['action'] ?? ''); $cust = trim($_GET['customer'] ?? '');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : ''; $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
$hideViews = isset($_GET['noviews']);
$w = ['1=1']; $p = [];
if ($q !== '') { $w[] = "(a.detail LIKE ? OR a.customer_name LIKE ? OR a.ref_code LIKE ? OR a.page LIKE ?)"; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
if ($act !== '') { $w[] = "a.action = ?"; $p[] = $act; }
if ($cust === 'guest') $w[] = "a.customer_id IS NULL"; elseif ($cust !== '' && ctype_digit($cust)) { $w[] = "a.customer_id = ?"; $p[] = (int) $cust; }
if ($from) { $w[] = "a.created_at >= ?"; $p[] = $from . ' 00:00:00'; }
if ($to)   { $w[] = "a.created_at <= ?"; $p[] = $to . ' 23:59:59'; }
if ($hideViews) $w[] = "a.action <> 'page_view'";
$where = implode(' AND ', $w);

function act_row(array $r): string {
    [$lab, $ic, $col] = activity_meta($r['action']);
    $who = $r['customer_id'] ? '<a href="?customer=' . (int) $r['customer_id'] . '"><b>' . e($r['customer_name'] ?: 'Customer #' . $r['customer_id']) . '</b></a>' : '<span class="muted">Guest' . ($r['session_key'] ? ' <small>#' . e(substr($r['session_key'], 0, 5)) . '</small>' : '') . '</span>';
    $ref = $r['ref_code'] ? '<a href="orders.php?q=' . urlencode($r['ref_code']) . '"><code>' . e($r['ref_code']) . '</code></a>' : '';
    return '<tr data-id="' . (int) $r['id'] . '"><td class="sub">' . date('d M, h:i:s A', strtotime($r['created_at'])) . '</td><td>' . $who . '</td>'
        . '<td><span class="st-badge" style="--c:' . $col . '">' . $ic . ' ' . e($lab) . '</span></td><td class="sub">' . e($r['detail'] ?? '') . ' ' . $ref . '</td>'
        . '<td class="sub">' . e($r['device'] ?? '') . '</td></tr>';
}

// live feed (JSON) — rows newer than ?after=ID, same filters
if (isset($_GET['feed'])) {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    $after = (int) ($_GET['after'] ?? 0);
    $st = $pdo->prepare("SELECT a.* FROM customer_activity a WHERE $where AND a.id > ? ORDER BY a.id ASC LIMIT 100"); $st->execute(array_merge($p, [$after]));
    $rows = $st->fetchAll(); $html = ''; foreach ($rows as $r) $html .= act_row($r);
    echo json_encode(['success' => true, 'html' => $html, 'last' => $rows ? (int) end($rows)['id'] : $after, 'count' => count($rows)]); exit;
}

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="customer-activity-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Time', 'Customer', 'Customer ID', 'Action', 'Detail', 'Order code', 'Page', 'Device', 'IP']);
    $e = $pdo->prepare("SELECT a.created_at, COALESCE(a.customer_name,'Guest'), a.customer_id, a.action, a.detail, a.ref_code, a.page, a.device, a.ip FROM customer_activity a WHERE $where ORDER BY a.id DESC LIMIT 10000"); $e->execute($p);
    foreach ($e->fetchAll(PDO::FETCH_NUM) as $r) fputcsv($o, $r); exit;
}

$one = fn($sql) => (int) $pdo->query($sql)->fetchColumn();
$k = [
    'online'  => $one("SELECT COUNT(DISTINCT session_key) FROM customer_activity WHERE created_at > NOW() - INTERVAL 15 MINUTE"),
    'logins'  => $one("SELECT COUNT(*) FROM customer_activity WHERE action='login' AND DATE(created_at)=CURDATE()"),
    'regs'    => $one("SELECT COUNT(*) FROM customer_activity WHERE action='register' AND DATE(created_at)=CURDATE()"),
    'orders'  => $one("SELECT COUNT(*) FROM customer_activity WHERE action='order_placed' AND DATE(created_at)=CURDATE()"),
    'paid'    => $one("SELECT COUNT(*) FROM customer_activity WHERE action='payment_success' AND DATE(created_at)=CURDATE()"),
    'failed'  => $one("SELECT COUNT(*) FROM customer_activity WHERE action IN ('payment_failed','login_failed') AND DATE(created_at)=CURDATE()"),
];
$c = $pdo->prepare("SELECT COUNT(*) FROM customer_activity a WHERE $where"); $c->execute($p);
[$off, $per, $pager] = paginate((int) $c->fetchColumn(), 40);
$st = $pdo->prepare("SELECT a.* FROM customer_activity a WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET $off"); $st->execute($p); $rows = $st->fetchAll();
$lastId = (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM customer_activity")->fetchColumn();
$actions = $pdo->query("SELECT DISTINCT action FROM customer_activity ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
$who = null; if ($cust !== '' && ctype_digit($cust)) { $s = $pdo->prepare("SELECT id, name, mobile, email, created_at FROM customers WHERE id = ?"); $s->execute([(int) $cust]); $who = $s->fetch(); }
admin_header($pdo, 'Customer activity', 'activity', 'Everything customers do on the website — logins, browsing, cart, orders and payments. Live.');
?>
<div class="grid kpis" style="margin-bottom:16px;">
<?php foreach ([['🟢','Active now (15 min)',$k['online']],['🔓','Logins today',$k['logins']],['🆕','New sign-ups today',$k['regs']],['🧾','Orders placed today',$k['orders']],['✅','Payments done today',$k['paid']],['⚠️','Failed payments / logins',$k['failed']]] as [$ic,$lb,$v]): ?>
<div class="card glass kpi"><div class="ic"><?= $ic ?></div><div><small><?= $lb ?></small><strong><?= $v ?></strong></div></div>
<?php endforeach; ?>
</div>

<?php if ($who): ?><div class="card glass panel" style="margin-bottom:14px"><h3>👤 <?= e($who['name']) ?> <a class="btn btn-outline btn-sm" href="activity.php" style="margin-left:8px">← All customers</a></h3>
<p class="muted"><?= e($who['mobile'] ?? '') ?> · <?= e($who['email'] ?? '') ?> · joined <?= date('d M Y', strtotime($who['created_at'])) ?> · <a href="customers.php?q=<?= urlencode($who['name']) ?>">Customer profile</a></p></div><?php endif; ?>

<form class="toolbar" method="get">
  <input class="glass-input grow" name="q" value="<?= e($q) ?>" placeholder="Search name, order code, dish, page…">
  <select class="glass-input" name="action"><option value="">All actions</option><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $a === $act ? 'selected' : '' ?>><?= e(activity_meta($a)[0]) ?></option><?php endforeach; ?></select>
  <select class="glass-input" name="customer"><option value="">Customers + guests</option><option value="guest" <?= $cust === 'guest' ? 'selected' : '' ?>>Guests only</option><?php if ($who): ?><option value="<?= (int) $who['id'] ?>" selected><?= e($who['name']) ?></option><?php endif; ?></select>
  <input class="glass-input" type="date" name="from" value="<?= e($from) ?>" title="From"><input class="glass-input" type="date" name="to" value="<?= e($to) ?>" title="To">
  <label class="muted" style="display:flex;align-items:center;gap:6px"><input type="checkbox" name="noviews" <?= $hideViews ? 'checked' : '' ?>> hide page views</label>
  <button class="btn btn-primary btn-sm">Filter</button>
  <a class="btn btn-outline btn-sm" href="?export=1&<?= e(http_build_query(['q'=>$q,'action'=>$act,'customer'=>$cust,'from'=>$from,'to'=>$to] + ($hideViews ? ['noviews'=>1] : []))) ?>">⬇ CSV</a>
  <label class="muted" style="display:flex;align-items:center;gap:6px;margin-left:auto"><input type="checkbox" id="live" checked> <span id="live-dot">🔴</span> Live</label>
</form>

<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Time</th><th>Customer</th><th>Action</th><th>Detail</th><th>Device</th></tr></thead><tbody id="act-body">
<?php foreach ($rows as $r) echo act_row($r); if (!$rows): ?><tr id="empty"><td colspan="5" class="muted center" style="padding:26px">No customer activity yet. Open the customer site and click around — it will appear here.</td></tr><?php endif; ?>
</tbody></table></div></div><?= $pager ?>
<?php
$qs = http_build_query(['feed'=>1,'q'=>$q,'action'=>$act,'customer'=>$cust,'from'=>$from,'to'=>$to] + ($hideViews ? ['noviews'=>1] : []));
admin_footer("<script>
var last=$lastId, body=document.getElementById('act-body'), live=document.getElementById('live'), dot=document.getElementById('live-dot');
var onFirstPage = !/[?&]page=([2-9]|\\\\d\\\\d)/.test(location.search);
setInterval(function(){
  if(!live.checked||!onFirstPage||document.hidden){dot.textContent=live.checked?'🔴':'⚪';return;}
  fetch('activity.php?$qs&after='+last,{cache:'no-store'}).then(function(r){return r.json();}).then(function(d){
    if(!d.success||!d.count)return; var e=document.getElementById('empty'); if(e)e.remove();
    var t=document.createElement('tbody'); t.innerHTML=d.html; var rows=[].slice.call(t.children).reverse();
    rows.forEach(function(tr){tr.style.background='rgba(34,197,94,.16)';body.insertBefore(tr,body.firstChild);setTimeout(function(){tr.style.background='';},2500);});
    last=d.last;
  }).catch(function(){});
},5000);
</script>");
