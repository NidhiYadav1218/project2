<?php
require_once __DIR__ . '/_init.php'; admin_require();
$where = ['1=1']; $p = [];
$status = $_GET['status'] ?? ''; $paystat = $_GET['pay'] ?? ''; $search = trim($_GET['q'] ?? ''); $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? ''; $cust = (int) ($_GET['customer'] ?? 0);
if ($status === 'active') $where[] = "o.status IN ('placed','confirmed','preparing','ready')";
elseif ($status !== '' && isset(order_status_meta()[$status])) { $where[] = "o.status = ?"; $p[] = $status; }
if (in_array($paystat, ['unpaid','verifying','paid','failed','refunded'], true)) { $where[] = "o.payment_status = ?"; $p[] = $paystat; }
if ($search !== '') { $where[] = "(o.order_code LIKE ? OR c.name LIKE ? OR c.mobile LIKE ?)"; array_push($p, "%$search%", "%$search%", "%$search%"); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = "DATE(o.created_at) >= ?"; $p[] = $from; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = "DATE(o.created_at) <= ?"; $p[] = $to; }
if ($cust) { $where[] = "o.customer_id = ?"; $p[] = $cust; }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE $W"); $cnt->execute($p);
[$off, $per, $pager] = paginate((int) $cnt->fetchColumn(), 15);
$st = $pdo->prepare("SELECT o.*, c.name cname, c.mobile FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE $W ORDER BY o.id DESC LIMIT $per OFFSET $off"); $st->execute($p);
$rows = $st->fetchAll();
$next = ['placed' => 'confirmed', 'confirmed' => 'preparing', 'preparing' => 'ready', 'ready' => 'served', 'served' => 'completed'];

admin_header($pdo, 'Orders', 'orders', 'Track every order from placed to completed.', '<a class="btn btn-primary btn-sm" href="kitchen.php">👨‍🍳 Kitchen display</a>');
?>
<form class="toolbar" method="get">
    <input class="glass-input grow" name="q" value="<?= e($search) ?>" placeholder="Search order code, customer, mobile…">
    <select class="glass-input" name="status"><option value="">All statuses</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>🔥 Active only</option>
        <?php foreach (order_status_meta() as $k => $m): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($m[0]) ?></option><?php endforeach; ?></select>
    <select class="glass-input" name="pay"><option value="">Any payment</option><?php foreach (['unpaid','verifying','paid','failed','refunded'] as $x): ?><option value="<?= $x ?>" <?= $paystat === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select>
    <input class="glass-input" type="date" name="from" value="<?= e($from) ?>"><input class="glass-input" type="date" name="to" value="<?= e($to) ?>">
    <button class="btn btn-primary btn-sm">Filter</button><a class="btn btn-outline btn-sm" href="orders.php">Reset</a>
</form>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Customer</th><th>Where</th><th>Total</th><th>Status</th><th>Payment</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $o): ?>
<tr>
    <td><a href="order-view.php?id=<?= $o['id'] ?>" style="color:var(--purple-3);font-weight:600"><?= e($o['order_code']) ?></a><div class="sub"><?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></div></td>
    <td><?= e($o['cname'] ?: 'Guest') ?><div class="sub"><?= e($o['mobile'] ?? '') ?></div></td>
    <td><?= $o['order_type'] === 'dine_in' ? '🪑 Table ' . (int) $o['table_no'] : '🛍️ Takeaway' ?></td>
    <td><b><?= money($o['total_amount']) ?></b></td>
    <td><?= status_badge($o['status']) ?></td>
    <td><?= pay_badge($o['payment_status']) ?><div class="sub"><?= strtoupper(e($o['payment_method'])) ?></div></td>
    <td><div class="actions">
        <?php if (isset($next[$o['status']])): ?><button class="btn btn-primary btn-sm" onclick="setStatus(<?= $o['id'] ?>,'<?= $next[$o['status']] ?>')">→ <?= e(status_label($next[$o['status']])) ?></button><?php endif; ?>
        <a class="btn btn-outline btn-sm" href="order-view.php?id=<?= $o['id'] ?>">View</a> <a class="btn btn-outline btn-sm" target="_blank" href="kot.php?id=<?= $o['id'] ?>#print" title="Print kitchen ticket">🖨</a>
    </div></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted center" style="padding:30px;">No orders match these filters.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?= $pager ?>
<?php admin_footer('<script>async function setStatus(id,s){const d=await adminPost("api.php?a=status",{id:id,status:s});if(d.ok)location.reload();else alert(d.msg);}</script>'); ?>
