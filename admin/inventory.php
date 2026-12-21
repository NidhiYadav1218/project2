<?php
require_once __DIR__ . '/_init.php'; admin_require();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'restock_low') {
    csrf_check(); $to = max(1, min(9999, (int) ($_POST['to'] ?? 50)));
    $n = $pdo->prepare("UPDATE menu_items m JOIN categories c ON c.id = m.category_id SET m.stock_qty = ?, m.stock_status = 'in_stock' WHERE c.status = 'active' AND m.stock_qty <= m.low_stock_alert");
    $n->execute([$to]); admin_log($pdo, 'restock_all', "to $to"); flash('ok', $n->rowCount() . ' dish(es) restocked to ' . $to . '.'); header('Location: inventory.php'); exit;
}
$f = $_GET['f'] ?? ''; $q = trim($_GET['q'] ?? ''); $where = ["c.status='active'"]; $p = [];
if ($f === 'low') $where[] = "m.stock_qty <= m.low_stock_alert AND m.stock_qty > 0"; elseif ($f === 'out') $where[] = "m.stock_qty <= 0";
if ($q !== '') { $where[] = "m.name LIKE ?"; $p[] = "%$q%"; }
$W = implode(' AND ', $where);
$c = $pdo->prepare("SELECT COUNT(*) FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE $W"); $c->execute($p); [$off, $per, $pager] = paginate((int) $c->fetchColumn(), 25);
$st = $pdo->prepare("SELECT m.id, m.name, m.stock_qty, m.low_stock_alert, m.stock_status, c.name cat FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE $W ORDER BY (m.stock_qty <= m.low_stock_alert) DESC, m.stock_qty ASC, m.name LIMIT $per OFFSET $off"); $st->execute($p); $rows = $st->fetchAll();
$s = $pdo->query("SELECT SUM(m.stock_qty <= 0) o, SUM(m.stock_qty > 0 AND m.stock_qty <= m.low_stock_alert) l, SUM(m.stock_qty > m.low_stock_alert) g FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE c.status='active'")->fetch();
admin_header($pdo, 'Inventory', 'inventory', 'Stock drops automatically when customers order and returns when an order is cancelled.');
?>
<div class="kpi-grid"><div class="card glass kpi"><div class="ic">✅</div><div><small>Healthy stock</small><strong><?= (int) $s['g'] ?></strong></div></div>
<div class="card glass kpi"><div class="ic">⚠️</div><div><small>Low stock</small><strong><?= (int) $s['l'] ?></strong></div></div>
<div class="card glass kpi"><div class="ic">⛔</div><div><small>Sold out</small><strong><?= (int) $s['o'] ?></strong></div></div></div>
<form class="toolbar" method="get"><input class="glass-input grow" name="q" value="<?= e($q) ?>" placeholder="Search dish…"><select class="glass-input" name="f"><option value="">All</option><option value="low" <?= $f === 'low' ? 'selected' : '' ?>>Low stock</option><option value="out" <?= $f === 'out' ? 'selected' : '' ?>>Sold out</option></select><button class="btn btn-primary btn-sm">Filter</button>
<span style="flex:1"></span></form>
<form method="post" class="toolbar" data-confirm="Restock every low / sold-out dish?"><?= csrf_field() ?><input type="hidden" name="act" value="restock_low"><span class="muted">Bulk:</span><input class="glass-input" type="number" name="to" value="50" style="width:90px;min-width:0"><button class="btn btn-outline btn-sm">Restock all low &amp; sold-out items to this quantity</button></form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Dish</th><th>Cuisine</th><th>In stock</th><th>Alert at</th><th>Quick add</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $m): ?><tr id="r<?= $m['id'] ?>"><td><b><?= e($m['name']) ?></b></td><td><?= e($m['cat']) ?></td>
<td><input class="glass-input qty" type="number" min="0" value="<?= (int) $m['stock_qty'] ?>" style="width:100px"></td><td><input class="glass-input alert" type="number" min="0" value="<?= (int) $m['low_stock_alert'] ?>" style="width:90px"></td>
<td><div class="actions" style="justify-content:flex-start"><button class="btn btn-outline btn-sm" onclick="add(<?= $m['id'] ?>,10)">+10</button><button class="btn btn-outline btn-sm" onclick="add(<?= $m['id'] ?>,50)">+50</button></div></td>
<td><div class="actions"><span class="st-badge" id="b<?= $m['id'] ?>" style="--c:<?= $m['stock_qty'] <= 0 ? '#ef4444' : ($m['stock_qty'] <= $m['low_stock_alert'] ? '#f59e0b' : '#22c55e') ?>"><?= $m['stock_qty'] <= 0 ? 'Sold out' : ($m['stock_qty'] <= $m['low_stock_alert'] ? 'Low' : 'OK') ?></span><button class="btn btn-primary btn-sm" onclick="save(<?= $m['id'] ?>)">Save</button></div></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted center">Nothing here.</td></tr><?php endif; ?></tbody></table></div></div><?= $pager ?>
<?php admin_footer('<script>
async function save(id){const r=document.getElementById("r"+id),q=Number(r.querySelector(".qty").value),a=Number(r.querySelector(".alert").value);const d=await adminPost("api.php?a=stock",{id:id,qty:q,alert:a});
 if(!d.ok){alert(d.msg);return;}const b=document.getElementById("b"+id),st=q<=0?["Sold out","#ef4444"]:q<=a?["Low","#f59e0b"]:["OK","#22c55e"];b.textContent=st[0];b.style.setProperty("--c",st[1]);}
function add(id,n){const r=document.getElementById("r"+id),i=r.querySelector(".qty");i.value=Number(i.value)+n;save(id);}
</script>'); ?>
