/**
 * assets/js/product-viewer.js
 * Reusable 3D / 360° viewer for dishes and combos.
 *
 *   0 images -> animated 3D icon (drag to rotate)
 *   1 image  -> photo with 3D tilt + zoom
 *   2+ images-> true 360° frame-sequence spin: drag / swipe / arrow keys,
 *               auto-rotate play/pause, zoom, fullscreen.
 * Add photos later (no code change) via customer/manage-images.php
 */
function initProductViewer(container, { images = [], iconKey = 'plate', size = 220 } = {}) {
    container.innerHTML = '';
    container.classList.add('viewer-stage');
    container.style.touchAction = 'pan-y';
    const big = container.clientHeight >= 260 || container.id === 'product-viewer';
    if (images.length >= 2) return initFrameSequenceViewer(container, images, big);
    if (images.length === 1) return initSinglePhotoTilt(container, images[0], big);
    return initIconSpinner(container, iconKey, size);
}

/* ---------- controls bar (only on big viewers) ---------- */
function addViewerControls(container, api) {
    const bar = document.createElement('div');
    bar.className = 'viewer-controls';
    const btns = [];
    if (api.play) btns.push(['▶', 'Auto-rotate', 'play']);
    if (api.prev) btns.push(['⟲', 'Rotate left', 'prev'], ['⟳', 'Rotate right', 'next']);
    btns.push(['＋', 'Zoom in', 'zin'], ['－', 'Zoom out', 'zout'], ['⛶', 'Fullscreen', 'full']);
    btns.forEach(([t, title, act]) => {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = t; b.title = title; b.dataset.act = act;
        b.addEventListener('pointerdown', e => e.stopPropagation());
        b.addEventListener('click', e => {
            e.preventDefault(); e.stopPropagation();
            if (act === 'play') { const on = api.play(); b.textContent = on ? '⏸' : '▶'; }
            else if (act === 'prev') api.prev();
            else if (act === 'next') api.next();
            else if (act === 'zin') api.zoom(0.25);
            else if (act === 'zout') api.zoom(-0.25);
            else if (act === 'full') {
                if (document.fullscreenElement) document.exitFullscreen();
                else container.requestFullscreen && container.requestFullscreen();
            }
        });
        bar.appendChild(b);
    });
    container.appendChild(bar);
}

/* ---------- 0 images: spin the 3D icon ---------- */
function initIconSpinner(container, iconKey, size) {
    const wrap = document.createElement('div');
    wrap.className = 'viewer-icon-wrap';
    wrap.innerHTML = foodIconSVG(iconKey, size);
    container.appendChild(wrap);

    let rotY = 0, idleTimer = null, dragging = false, lastX = 0;
    const apply = () => { wrap.style.transform = `rotateY(${rotY}deg) rotateX(6deg)`; };
    const startIdle = () => { stopIdle(); idleTimer = setInterval(() => { rotY += 0.4; apply(); }, 30); };
    const stopIdle = () => { if (idleTimer) clearInterval(idleTimer); idleTimer = null; };

    container.addEventListener('pointerdown', e => { dragging = true; lastX = e.clientX; stopIdle(); container.classList.add('grabbing'); });
    window.addEventListener('pointermove', e => { if (!dragging) return; rotY += (e.clientX - lastX) * 0.6; lastX = e.clientX; apply(); });
    window.addEventListener('pointerup', () => { if (!dragging) return; dragging = false; container.classList.remove('grabbing'); startIdle(); });
    apply(); startIdle();
    return { destroy: stopIdle };
}

/* ---------- 1 image: 3D tilt + zoom ---------- */
function initSinglePhotoTilt(container, src, big) {
    const img = document.createElement('img');
    img.src = src; img.className = 'viewer-photo'; img.draggable = false;
    container.appendChild(img);
    let zoom = 1, rx = 0, ry = 0;
    const apply = () => { img.style.transform = `rotateY(${ry}deg) rotateX(${rx}deg) scale(${zoom})`; };
    container.addEventListener('pointermove', e => {
        const r = container.getBoundingClientRect();
        ry = ((e.clientX - r.left) / r.width - 0.5) * 18;
        rx = -((e.clientY - r.top) / r.height - 0.5) * 18;
        apply();
    });
    container.addEventListener('pointerleave', () => { rx = ry = 0; apply(); });
    if (big) addViewerControls(container, { zoom: d => { zoom = Math.min(3, Math.max(1, zoom + d)); apply(); } });
    return { destroy() {} };
}

/* ---------- 2+ images: true 360° frame spin ---------- */
function initFrameSequenceViewer(container, images, big) {
    const img = document.createElement('img');
    img.src = images[0]; img.className = 'viewer-photo viewer-360-frame'; img.draggable = false;
    container.appendChild(img);
    const hint = document.createElement('div');
    hint.className = 'viewer-360-hint'; hint.textContent = '↔ drag to rotate · 360°';
    container.appendChild(hint);

    const total = images.length;
    let dragging = false, lastX = 0, frame = 0, zoom = 1, timer = null, acc = 0;
    images.forEach(src => { const i = new Image(); i.src = src; });   // preload

    const setFrame = f => { frame = ((f % total) + total) % total; img.src = images[frame]; };
    const applyZoom = () => { img.style.transform = `scale(${zoom})`; };
    const step = Math.max(4, Math.round(360 / total / 2));   // px of drag per frame

    container.addEventListener('pointerdown', e => {
        dragging = true; lastX = e.clientX; acc = 0; stopPlay();
        container.classList.add('grabbing'); hint.style.opacity = '0';
    });
    window.addEventListener('pointermove', e => {
        if (!dragging) return;
        acc += e.clientX - lastX; lastX = e.clientX;
        while (Math.abs(acc) >= step) { setFrame(frame + (acc > 0 ? -1 : 1)); acc -= Math.sign(acc) * step; }
    });
    window.addEventListener('pointerup', () => { dragging = false; container.classList.remove('grabbing'); });

    function startPlay() { stopPlay(); timer = setInterval(() => setFrame(frame + 1), 90); return true; }
    function stopPlay() { if (timer) clearInterval(timer); timer = null; return false; }
    const api = {
        play: () => timer ? stopPlay() : startPlay(),
        prev: () => { stopPlay(); setFrame(frame - 1); },
        next: () => { stopPlay(); setFrame(frame + 1); },
        zoom: d => { zoom = Math.min(3, Math.max(1, zoom + d)); applyZoom(); }
    };
    if (big) {
        addViewerControls(container, api);
        container.tabIndex = 0;
        container.addEventListener('keydown', e => {
            if (e.key === 'ArrowLeft') api.prev();
            if (e.key === 'ArrowRight') api.next();
        });
        startPlay();   // gentle auto-rotate on the details page until the user grabs it
    }
    return { destroy: stopPlay };
}

/* ---------- Batch init for grid cards ----------
   ONE request loads the photos for every card on the page (was: one request per card = ~194 on the menu). */
async function initAllMiniViewers(root = document) {
    const stages = [...root.querySelectorAll('.viewer-stage[data-item-id]:not([data-viewer-ready])')];
    if (!stages.length) return;
    stages.forEach(s => s.setAttribute('data-viewer-ready', '1'));
    const ids = [...new Set(stages.map(s => s.dataset.itemId))];
    let map = {};
    try {
        for (let i = 0; i < ids.length; i += 200) {
            const res = await fetch('../api/media_api.php?type=item&ids=' + ids.slice(i, i + 200).join(','));
            Object.assign(map, (await res.json()).map || {});
        }
    } catch (e) { /* fall back to icons */ }
    stages.forEach(stage => initProductViewer(stage, { images: map[stage.dataset.itemId] || [], iconKey: stage.dataset.iconKey || 'plate', size: 78 }));
}
document.addEventListener('DOMContentLoaded', () => initAllMiniViewers());
