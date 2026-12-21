<?php
require_once __DIR__ . '/_init.php'; admin_require();
$q = trim($_GET['q'] ?? ''); $p = []; $w = '1=1';
if ($q !== '') { $w = "(c.name LIKE ? OR c.mobile LIKE ? OR c.email LIKE ?)"; $p = ["%$q%", "%$q%", "%$q%"]; }
$c = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE $w"); $c->execute($p); [$off, $per, $pager] = paginate((int) $c->fetchColumn(), 20);
$st = $pdo->prepare("SELECT c.*, COUNT(o.id) orders, COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN o.total_amount END),0) spent, MAX(o.created_at) last_order FROM customers c LEFT JOIN orders o ON o.customer_id = c.id WHERE $w GROUP BY c.id ORDER BY spent DESC, c.id DESC LIMIT $per OFFSET $off"); $st->execute($p); $rows = $st->fetchAll();
admin_header($pdo, 'Customers', 'customers', 'Registered guests, their spending and loyalty points.');
?>
<form class="toolbar" method="get"><input class="glass-input grow" name="q" value="<?= e($q) ?>" placeholder="Search name, mobile or email…"><button class="btn btn-primary btn-sm">Search</button></form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Contact</th><th>Orders</th><th>Total spent</th><th>Loyalty</th><th>Last order</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['name']) ?></b><div class="sub">Joined <?= date('d M Y', strtotime($r['created_at'])) ?></div></td><td><?= e($r['mobile']) ?><div class="sub"><?= e($r['email']) ?></div></td><td><?= (int) $r['orders'] ?></td><td><b><?= money($r['spent']) ?></b></td>
<td><span class="st-badge" style="--c:#f59e0b">⭐ <?= (int) $r['loyalty_points'] ?></span></td><td class="sub"><?= $r['last_order'] ? date('d M Y', strtotime($r['last_order'])) : '—' ?></td>
<td><a class="btn btn-outline btn-sm" href="orders.php?customer=<?= $r['id'] ?>">Orders</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted center" style="padding:26px">No customers found.</td></tr><?php endif; ?></tbody></table></div></div><?= $pager ?>
<?php admin_footer(); ?>
