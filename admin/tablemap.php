<?php
require_once __DIR__ . '/_init.php'; admin_require();
admin_header($pdo, 'Table map', 'tablemap', 'Live view of the floor: which tables are free, eating, reserved, or waiting for service.');
?>
<div class="map-legend"><span><i class="lg free"></i> Free</span><span><i class="lg occupied"></i> Occupied</span><span><i class="lg reserved"></i> Reserved soon</span><span>🛎️ Needs service</span><span>💳 Unpaid</span></div>
<div id="tmap" class="tmap"><p class="muted">Loading…</p></div>
<?php admin_footer('<script>
const RL = {waiter:"Waiter",bill:"Bill",water:"Water",cleaning:"Clean",other:"Help"};
async function load(){
  const d = await (await fetch("api.php?a=tablemap",{cache:"no-store"})).json(); if(!d.ok) return;
  const esc = s => String(s).replace(/[&<>"\']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;","\'":"&#39;"}[c]));
  document.getElementById("tmap").innerHTML = d.tables.map(t => `<div class="tcell ${t.state} ${t.requests?"alert":""}">
    <div class="tn">${esc(t.label)}</div><small>${t.seats} seats</small>
    ${t.state==="occupied"?`<div class="tinfo"><b>₹${Math.round(t.amount)}</b> · ${t.orders} order${t.orders>1?"s":""}<br><small>${t.mins} min · ${esc(t.statuses.split(",").join(" / "))}</small>${t.unpaid?"<br>💳 unpaid":""}</div>`:""}
    ${t.state==="reserved"?`<div class="tinfo"><small>📅 ${esc(t.reserved_for)}<br>${esc((t.reserved_at||"").slice(0,5))}</small></div>`:""}
    ${t.requests?`<div class="treq">🛎️ ${t.requests.split(",").map(x=>RL[x]||x).join(", ")}</div>`:""}
  </div>`).join("") || "<p class=muted>No tables yet. Add them in Tables &amp; QR.</p>";
}
load(); setInterval(load, 7000);
</script>'); ?>
