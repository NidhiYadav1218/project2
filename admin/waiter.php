<?php
/**
 * admin/waiter.php — the WAITER DESK. Made for a phone or tablet carried on the floor.
 * Shows what needs a waiter right now: food ready to serve, guests calling, bills to collect, tables to seat or clean.
 * Refreshes by itself every 4 seconds and beeps for new work.
 */
require_once __DIR__ . '/_init.php'; admin_require();
admin_header($pdo, 'Waiter desk', 'waiter', 'Your floor at a glance — serve food, answer guests, take payments and manage tables.');
?>
<style>
.wd-chips{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}.wd-chip{padding:8px 14px;border-radius:999px;border:1.5px solid var(--card-border);font-weight:700;font-size:.9rem}
.wd-chip.hot{border-color:#f59e0b;background:rgba(245,158,11,.15)}
.wd-sec{margin:20px 0 8px;font-size:1.08rem;font-weight:700;display:flex;gap:8px;align-items:center}.wd-sec small{font-weight:500;color:var(--text-dim)}
.wd-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:12px}
.wd-card{border:1.5px solid var(--card-border);border-radius:16px;padding:14px;background:rgba(255,255,255,.04)}
.wd-card.urgent{border-color:#ef4444;box-shadow:0 0 0 3px rgba(239,68,68,.15)}.wd-card.new{animation:wdflash 1.2s ease 3}
@keyframes wdflash{50%{background:rgba(34,197,94,.22)}}
.wd-top{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px}.wd-tb{font-size:1.15rem;font-weight:800}.wd-sub{color:var(--text-dim);font-size:.82rem}
.wd-it{margin:6px 0 10px;font-size:.9rem;line-height:1.4}.wd-btns{display:flex;gap:8px;flex-wrap:wrap}.wd-btns .btn{flex:1;min-width:84px;padding:11px 10px}
.wd-t{border-radius:16px;padding:12px;border:2px solid var(--card-border);text-align:center}.wd-t.free{border-color:#22c55e55}.wd-t.busy{border-color:#f59e0b;background:rgba(245,158,11,.1)}.wd-t.reserved{border-color:#a855f7;background:rgba(168,85,247,.1)}.wd-t.cleaning{border-color:#3b82f6;background:rgba(59,130,246,.1)}
.wd-t.alert{box-shadow:0 0 0 3px rgba(239,68,68,.35)}.wd-t b{font-size:1.05rem}.wd-pin{font-size:1.1rem;font-weight:800;letter-spacing:3px}
.wd-empty{color:var(--text-dim);padding:10px 2px}.wd-toast{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);background:#111;color:#fff;padding:12px 18px;border-radius:12px;z-index:9999;display:none;max-width:90%}
</style>
<div class="wd-chips" id="wd-chips"></div>
<div class="wd-sec">🍽️ Ready to serve <small>— the kitchen finished these</small></div><div class="wd-grid" id="wd-ready"></div>
<div class="wd-sec">🛎️ Guests are calling</div><div class="wd-grid" id="wd-req"></div>
<div class="wd-sec">💳 Collect payment <small>— served, not yet paid</small></div><div class="wd-grid" id="wd-pay"></div>
<div class="wd-sec">🆕 New orders <small>— confirm to send to the kitchen</small></div><div class="wd-grid" id="wd-new"></div>
<div class="wd-sec">👨‍🍳 In the kitchen</div><div class="wd-grid" id="wd-kit"></div>
<div class="wd-sec">🪑 Tables</div><div class="wd-grid" id="wd-tables" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr))"></div>
<div class="wd-sec">📅 Bookings today</div><div class="wd-grid" id="wd-res"></div>
<div class="wd-toast" id="wd-toast"></div>
<?php admin_footer(<<<'JS'
<script>
const $ = id => document.getElementById(id);
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const RL = {waiter:['🙋','Wants a waiter'],bill:['🧾','Wants the bill'],water:['💧','Needs water'],cleaning:['🧽','Clean the table'],other:['💬','Needs help']};
let seen = null, sound = true;
function beep(){ if(!sound) return; try{ const c=new (window.AudioContext||window.webkitAudioContext)(), o=c.createOscillator(), g=c.createGain(); o.connect(g); g.connect(c.destination); o.frequency.value=880; g.gain.setValueAtTime(.2,c.currentTime); g.gain.exponentialRampToValueAtTime(.001,c.currentTime+.5); o.start(); o.stop(c.currentTime+.5);}catch(e){} }
function toast(m){ const t=$('wd-toast'); t.textContent=m; t.style.display='block'; clearTimeout(toast.t); toast.t=setTimeout(()=>t.style.display='none',2800); }
async function call(a, body){ const r = await fetch('waiter_api.php?a='+a, {method:body?'POST':'GET', headers:{'Content-Type':'application/json','X-CSRF-Token':window.CSRF}, body: body?JSON.stringify(body):undefined, cache:'no-store'}); const d = await r.json().catch(()=>({ok:false,msg:'Network problem'})); return d; }
async function act(a, body, confirmMsg){ if(confirmMsg && !confirm(confirmMsg)) return; const d = await call(a, body); toast(d.msg||''); if(!d.ok && d.needs_force && confirm(d.msg+'\n\nFree it anyway?')){ body.force=1; const d2=await call(a,body); toast(d2.msg||''); } load(); }
window.act = act;
const payTxt = p => ({paid:'✅ Paid',verifying:'⏳ Verifying',failed:'❌ Failed',unpaid:'💵 Not paid',refunded:'↩️ Refunded'})[p]||p;
const where = o => o.order_type==='dine_in' ? '🪑 Table '+o.table_no : '🛍️ Takeaway';
function card(o, btns, cls){ return `<div class="wd-card ${cls||''}" data-k="${o.order_code}"><div class="wd-top"><span class="wd-tb">${where(o)}</span><span class="wd-sub">${o.waiting} min</span></div><div class="wd-sub">${esc(o.order_code)} · ₹${Math.round(o.total_amount)} · ${payTxt(o.payment_status)}</div><div class="wd-it">${esc(o.items)}${o.customer_note?'<br>📝 '+esc(o.customer_note):''}</div><div class="wd-btns">${btns}</div></div>`; }
function render(d){
  const ready = d.orders.filter(o=>o.status==='ready'), fresh = d.orders.filter(o=>o.status==='placed'), kit = d.orders.filter(o=>['confirmed','preparing'].includes(o.status));
  const pay = d.orders.filter(o=>['ready','served'].includes(o.status) && o.payment_status!=='paid');
  $('wd-chips').innerHTML = `<span class="wd-chip ${ready.length?'hot':''}">🍽️ ${ready.length} ready</span><span class="wd-chip ${d.requests.length?'hot':''}">🛎️ ${d.requests.length} calling</span><span class="wd-chip ${pay.length?'hot':''}">💳 ${pay.length} to collect</span><span class="wd-chip ${fresh.length?'hot':''}">🆕 ${fresh.length} new</span><span class="wd-chip">👤 ${esc(d.me)} · ${esc(d.at)}</span><label class="wd-chip" style="cursor:pointer"><input type="checkbox" ${sound?'checked':''} onchange="sound=this.checked"> 🔔 sound</label>`;
  $('wd-ready').innerHTML = ready.map(o=>card(o, `<button class="btn btn-primary" onclick="act('serve',{id:${o.id}})">✔ Mark served</button>`, o.waiting>=5?'urgent':'')).join('') || '<div class="wd-empty">Nothing waiting. 👍</div>';
  $('wd-req').innerHTML = d.requests.map(r=>{ const [ic,lb]=RL[r.type]||['💬',r.type]; return `<div class="wd-card ${r.mins>=3?'urgent':''}" data-k="rq${r.id}"><div class="wd-top"><span class="wd-tb">${ic} Table ${r.table_no}</span><span class="wd-sub">${r.mins} min</span></div><div class="wd-it">${lb}${r.note?' — '+esc(r.note):''}</div><div class="wd-btns"><button class="btn btn-primary" onclick="act('request_done',{id:${r.id}})">✔ Done</button></div></div>`; }).join('') || '<div class="wd-empty">No calls right now.</div>';
  $('wd-pay').innerHTML = pay.map(o=>card(o, o.payment_status==='verifying'?'<span class="wd-sub">UPI sent — the cashier will verify it in Billing.</span>':`<button class="btn btn-primary" onclick="act('collect',{id:${o.id},method:'cash'},'Collect ₹${Math.round(o.total_amount)} in CASH from ${o.order_type==='dine_in'?'Table '+o.table_no:'this guest'}?')">💵 Cash</button><button class="btn btn-outline" onclick="act('collect',{id:${o.id},method:'upi'},'Guest paid ₹${Math.round(o.total_amount)} by UPI at the table?')">📱 UPI</button><button class="btn btn-outline" onclick="act('collect',{id:${o.id},method:'card'},'Card machine payment of ₹${Math.round(o.total_amount)} done?')">💳 Card</button>`)).join('') || '<div class="wd-empty">No bills waiting.</div>';
  $('wd-new').innerHTML = fresh.map(o=>card(o, `<button class="btn btn-primary" onclick="act('confirm',{id:${o.id}})">✔ Confirm</button>`)).join('') || '<div class="wd-empty">No new orders.</div>';
  $('wd-kit').innerHTML = kit.map(o=>card(o, `<span class="wd-sub">${o.status==='preparing'?'👨‍🍳 Preparing':'⏳ Confirmed'}</span>`)).join('') || '<div class="wd-empty">Kitchen is clear.</div>';
  $('wd-tables').innerHTML = d.tables.map(t=>{ const st=t.state; let info='', b='';
    if(st==='busy'){ info=`<div class="wd-sub">${t.orders} order${t.orders==1?'':'s'} · ₹${Math.round(t.amount)}${t.unpaid?' · 💳 unpaid':''}</div>${t.pin?`<div class="wd-sub">PIN <span class="wd-pin">${t.pin}</span></div>`:''}`; b=`<button class="btn btn-outline btn-sm" onclick="act('table_clean',{table_no:${t.table_no}})">🧽 Clean</button> <button class="btn btn-outline btn-sm" onclick="act('table_free',{table_no:${t.table_no}})">Free</button>`; }
    else if(st==='cleaning'){ info='<div class="wd-sub">🧽 Being cleaned</div>'; b=`<button class="btn btn-primary btn-sm" onclick="act('table_open',{table_no:${t.table_no}})">✔ Ready</button>`; }
    else if(st==='reserved'){ info='<div class="wd-sub">📅 Reserved soon</div>'; }
    else { info='<div class="wd-sub">Free</div>'; b=`<button class="btn btn-primary btn-sm" onclick="act('table_seat',{table_no:${t.table_no}})">Seat guests</button>`; }
    return `<div class="wd-t ${st} ${t.ready?'alert':''}"><b>${esc(t.label)}</b><div class="wd-sub">${t.seats} seats</div>${info}<div style="margin-top:8px">${b}</div></div>`; }).join('');
  $('wd-res').innerHTML = d.reservations.map(r=>`<div class="wd-card"><div class="wd-top"><span class="wd-tb">${esc(r.at)}</span><span class="wd-sub">${r.status}</span></div><div class="wd-it">${esc(r.name)} · ${r.party_size} guest${r.party_size>1?'s':''}${r.table_no?' · Table '+r.table_no:' · no table yet'}</div><div class="wd-btns"><button class="btn btn-primary" onclick="act('seat_reservation',{id:${r.id}})">Seat them</button></div></div>`).join('') || '<div class="wd-empty">No more bookings today.</div>';
  const keys = new Set([...ready.map(o=>o.order_code), ...d.requests.map(r=>'rq'+r.id), ...fresh.map(o=>o.order_code)]);
  if(seen){ let n=false; keys.forEach(k=>{ if(!seen.has(k)){ n=true; document.querySelectorAll('[data-k="'+k+'"]').forEach(e=>e.classList.add('new')); } }); if(n) beep(); }
  seen = keys;
}
async function load(){ const d = await call('state'); if(d.ok) render(d); else if(d.msg) toast(d.msg); }
load(); setInterval(()=>{ if(!document.hidden) load(); }, 4000);
</script>
JS
); ?>
