<?php
require_once __DIR__ . '/_init.php'; admin_require();
admin_header($pdo, 'Kitchen display', 'kitchen', 'Live board — updates by itself every 5 seconds. New orders ring a bell.', '<button class="btn btn-outline btn-sm" onclick="document.documentElement.requestFullscreen&&document.documentElement.requestFullscreen()">⛶ Full screen</button>');
?>
<div class="kds">
    <div class="kds-col"><h3>🆕 New <span class="count" id="n-new">0</span></h3><div id="col-new"></div></div>
    <div class="kds-col"><h3>🔥 Preparing <span class="count" id="n-prep">0</span></h3><div id="col-prep"></div></div>
    <div class="kds-col"><h3>🔔 Ready to serve <span class="count" id="n-ready">0</span></h3><div id="col-ready"></div></div>
</div>
<?php admin_footer('<script>
const esc = s => String(s).replace(/[&<>"\']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","\'":"&#39;"}[c]));
const NEXT = { placed:["confirmed","Accept order"], confirmed:["preparing","Start cooking"], preparing:["ready","Mark ready"], ready:["served","Mark served"] };
let lastSeen = Number(sessionStorage.getItem("kds_last") || 0);
function card(o) {
    const late = o.age > o.eta_minutes, n = NEXT[o.status];
    const col = {placed:"#a855f7",confirmed:"#3b82f6",preparing:"#f59e0b",ready:"#10b981"}[o.status];
    return `<div class="card glass kt" style="--c:${col}"><div class="hd"><span class="tb">${o.order_type === "dine_in" ? "🪑 Table " + o.table_no : "🛍️ Takeaway"}</span><span class="${late ? "late" : "muted"}">${o.age} min${late ? " ⚠ late" : ""}</span></div><div style="margin:4px 0"><span class="st-badge" style="--c:${({paid:"#22c55e",verifying:"#3b82f6",failed:"#ef4444",refunded:"#a855f7"})[o.payment_status] || "#f59e0b"}">${({paid:"✅ Paid",verifying:"⏳ Verifying",failed:"❌ Pay failed",refunded:"↩️ Refunded"})[o.payment_status] || "💵 Not paid"}</span></div>
        <div class="muted" style="font-size:.78rem">${esc(o.order_code)} · ETA ${o.eta_minutes} min</div>
        <ul>${o.items.map(i => `<li><b>${i.quantity}×</b>${esc(i.item_name)}</li>`).join("")}</ul>
        ${o.customer_note ? `<div class="note">📝 ${esc(o.customer_note)}</div>` : ""}
        <a class="kot-link" target="_blank" href="kot.php?id=${o.id}#print" title="Print kitchen ticket">🖨 KOT</a> <button class="btn btn-primary go" onclick="go(${o.id},\'${n[0]}\')">${n[1]} →</button></div>`;
}
async function go(id, s) { const d = await adminPost("api.php?a=status", { id, status: s }); if (!d.ok) alert(d.msg); load(); }
function beep() { try { const c = new (window.AudioContext||window.webkitAudioContext)(), o = c.createOscillator(), g = c.createGain(); o.connect(g); g.connect(c.destination); o.frequency.value = 660; g.gain.setValueAtTime(.25, c.currentTime); g.gain.exponentialRampToValueAtTime(.001, c.currentTime + .8); o.start(); o.stop(c.currentTime + .8); } catch (e) {} }
async function load() {
    try {
        const d = await (await fetch("api.php?a=kitchen", { cache: "no-store" })).json(); if (!d.ok) return;
        const g = { new: [], prep: [], ready: [] };
        d.orders.forEach(o => (o.status === "placed" || o.status === "confirmed" ? g.new : o.status === "preparing" ? g.prep : g.ready).push(o));
        for (const k in g) { document.getElementById("col-" + k).innerHTML = g[k].map(card).join("") || "<p class=\"muted\">Nothing here.</p>"; document.getElementById("n-" + k).textContent = g[k].length; }
        if (lastSeen && d.latest > lastSeen) beep();
        lastSeen = d.latest; sessionStorage.setItem("kds_last", lastSeen); sessionStorage.setItem("adm_last_order", lastSeen);
    } catch (e) {}
}
load(); setInterval(load, 5000);
</script>'); ?>
