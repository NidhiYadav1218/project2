<?php
require_once __DIR__ . '/_init.php'; admin_require();
$hist = $pdo->query("SELECT * FROM service_requests WHERE status = 'done' ORDER BY done_at DESC LIMIT 25")->fetchAll();
$labels = ['waiter' => ['🙋', 'Call waiter'], 'bill' => ['🧾', 'Wants the bill'], 'water' => ['💧', 'Water'], 'cleaning' => ['🧽', 'Clean table'], 'other' => ['💬', 'Other']];
admin_header($pdo, 'Service requests', 'requests', 'Diners ask for the waiter, the bill, water or cleaning from their table QR page. This board refreshes by itself.');
?>
<div id="req-board" class="req-board"><p class="muted">Loading…</p></div>
<div class="section-title" style="font-size:1.1rem">Recently handled</div>
<div class="card glass"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Table</th><th>Request</th><th>Asked</th><th>Handled by</th></tr></thead><tbody>
<?php foreach ($hist as $h): [$ic, $lb] = $labels[$h['type']] ?? ['💬', $h['type']]; ?>
<tr><td><b>Table <?= (int) $h['table_no'] ?></b></td><td><?= $ic ?> <?= e($lb) ?><div class="sub"><?= e($h['note'] ?? '') ?></div></td><td class="sub"><?= date('d M, h:i A', strtotime($h['created_at'])) ?></td><td class="sub"><?= e($h['done_by'] ?? '') ?> · <?= $h['done_at'] ? date('h:i A', strtotime($h['done_at'])) : '' ?></td></tr>
<?php endforeach; if (!$hist): ?><tr><td colspan="4" class="muted center" style="padding:22px">Nothing handled yet.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_footer('<script>
const L = ' . json_encode($labels) . ', seen = new Set(); let first = true;
function beep(){try{var c=new (window.AudioContext||window.webkitAudioContext)(),o=c.createOscillator(),g=c.createGain();o.connect(g);g.connect(c.destination);o.type="triangle";o.frequency.value=660;g.gain.setValueAtTime(.2,c.currentTime);g.gain.exponentialRampToValueAtTime(.001,c.currentTime+.6);o.start();o.stop(c.currentTime+.6);}catch(e){}}
async function load(){
  const d = await (await fetch("api.php?a=requests",{cache:"no-store"})).json(); if(!d.ok) return;
  let fresh = false; d.open.forEach(r => { if(!seen.has(r.id)){ seen.add(r.id); if(!first) fresh = true; } }); if (fresh) beep(); first = false;
  const esc = s => String(s).replace(/[&<>"\']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;","\'":"&#39;"}[c]));
  document.getElementById("req-board").innerHTML = d.open.length ? d.open.map(r => { const [ic,lb] = L[r.type]||["💬",r.type]; return `<div class="card glass req-card ${r.age>=5?"late":""}"><div class="req-ic">${ic}</div><div style="flex:1"><b>Table ${r.table_no}</b> — ${esc(lb)}${r.note?`<div class="sub">${esc(r.note)}</div>`:""}<div class="sub">${r.age} min ago</div></div><button class="btn btn-primary btn-sm" onclick="done(${r.id})">✔ Done</button></div>`; }).join("") : `<div class="card glass center" style="padding:34px"><div style="font-size:2.4rem">✅</div><p class="muted">No open requests. All tables are happy.</p></div>`;
}
async function done(id){ await adminPost("api.php?a=request_done",{id}); load(); }
load(); setInterval(load, 6000);
</script>'); ?>
