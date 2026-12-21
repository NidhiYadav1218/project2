/* SMQR.render(element, text, pixelSize) — draws a QR code as inline SVG (uses assets/vendor/qrcode.js, works offline) */
window.SMQR = {
    render: function (el, text, size) {
        size = size || 180;
        try {
            var qr = qrcode(0, 'M'); qr.addData(text); qr.make();
            var n = qr.getModuleCount(), cell = Math.max(1, Math.floor(size / (n + 4)));
            el.innerHTML = qr.createSvgTag({ cellSize: cell, margin: cell * 2, scalable: true });
            var svg = el.querySelector('svg'); if (svg) { svg.setAttribute('width', size); svg.setAttribute('height', size); svg.style.borderRadius = '12px'; svg.style.background = '#fff'; }
        } catch (e) { el.textContent = 'QR error'; }
    }
};
