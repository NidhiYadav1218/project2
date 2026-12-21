<?php
require_once __DIR__ . '/_init.php'; admin_require();
$tab = in_array($_GET['tab'] ?? '', ['today', 'upcoming', 'past', 'all'], true) ? $_GET['tab'] : 'upcoming';
$where = ['today' => "res_date = CURDATE()", 'upcoming' => "res_date >= CURDATE()", 'past' => "res_date < CURDATE()", 'all' => "1=1"][$tab];
$rows = $pdo->query("SELECT * FROM reservations WHERE $where ORDER BY res_date " . ($tab === 'past' ? 'DESC' : 'ASC') . ", res_time ASC LIMIT 200")->fetchAll();
$tables = $pdo->query("SELECT table_no, label, seats FROM restaurant_tables ORDER BY table_no")->fetchAll();
$cnt = fn($w) => (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE $w")->fetchColumn();
$col = ['pending' => '#f59e0b', 'confirmed' => '#22c55e', 'declined' => '#ef4444', 'seated' => '#06b6d4', 'cancelled' => '#9ca3af', 'no_show' => '#9ca3af'];
admin_header($pdo, 'Reservations', 'reservations', 'Confirm table requests, give each booking a table, and mark guests as seated.');
?>
<div class="toolbar">
  <?php foreach (['today' => 'Today (' . $cnt("res_date = CURDATE() AND status IN ('pending','confirmed')") . ')', 'upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $k => $lb): ?>
  <a class="btn <?= $tab === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?tab=<?= $k ?>"><?= e($lb) ?></a><?php endforeach; ?>
</div>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>When</th><th>Guest</th><th>Party</th><th>Table</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><b><?= date('D d M', strtotime($r['res_date'])) ?></b><div class="sub"><?= date('g:i A', strtotime($r['res_time'])) ?></div></td>
<td><b><?= e($r['name']) ?></b><div class="sub"><a href="tel:<?= e($r['mobile']) ?>"><?= e($r['mobile']) ?></a><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></div></td>
<td><?= (int) $r['party_size'] ?></td>
<td><?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?><select class="glass-input" id="tb<?= $r['id'] ?>" style="min-width:110px"><option value="">—</option><?php foreach ($tables as $t): ?><option value="<?= $t['table_no'] ?>" <?= (int) $r['table_no'] === (int) $t['table_no'] ? 'selected' : '' ?> <?= $t['seats'] < $r['party_size'] ? 'disabled' : '' ?>><?= e($t['label']) ?> (<?= $t['seats'] ?>)</option><?php endforeach; ?></select><?php else: ?><?= $r['table_no'] ? 'Table ' . (int) $r['table_no'] : '—' ?><?php endif; ?></td>
<td><span class="st-badge" style="--c:<?= $col[$r['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $r['status']))) ?></span></td>
<td style="white-space:nowrap">
<?php if ($r['status'] === 'pending'): ?><button class="btn btn-primary btn-sm" onclick="setR(<?= $r['id'] ?>,'confirmed')">Confirm</button> <button class="btn btn-danger btn-sm" onclick="setR(<?= $r['id'] ?>,'declined')">Decline</button><?php endif; ?>
<?php if ($r['status'] === 'confirmed'): ?><button class="btn btn-primary btn-sm" onclick="setR(<?= $r['id'] ?>,'seated')">Seated</button> <button class="btn btn-outline btn-sm" onclick="setR(<?= $r['id'] ?>,'no_show')">No-show</button> <button class="btn btn-danger btn-sm" onclick="setR(<?= $r['id'] ?>,'cancelled')">Cancel</button><?php endif; ?>
</td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted center" style="padding:26px">No bookings here.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_footer('<script>async function setR(id,status){const t=document.getElementById("tb"+id);const d=await adminPost("api.php?a=reservation_set",{id,status,table_no:t?t.value:0});if(!d.ok){alert(d.msg);return;}location.reload();}</script>'); ?>
