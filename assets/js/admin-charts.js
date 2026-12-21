/* SMChart — thin wrappers around Chart.js with the glass/purple theme */
window.SMChart = (function () {
    const PAL = ['#a855f7', '#e879f9', '#6366f1', '#06b6d4', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];
    const txt = () => getComputedStyle(document.documentElement).getPropertyValue('--text-dim').trim() || '#a89fc4';
    const grid = () => document.documentElement.getAttribute('data-theme') === 'light' ? 'rgba(0,0,0,.07)' : 'rgba(255,255,255,.07)';
    function base() { Chart.defaults.color = txt(); Chart.defaults.font.family = "'Poppins', sans-serif"; }
    function axes(extra) { return Object.assign({ x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: grid() } } }, extra || {}); }
    return {
        line(id, labels, data, label, prefix) {
            base(); const c = document.getElementById(id).getContext('2d'); const g = c.createLinearGradient(0, 0, 0, 260); g.addColorStop(0, 'rgba(168,85,247,.55)'); g.addColorStop(1, 'rgba(168,85,247,0)');
            return new Chart(c, { type: 'line', data: { labels, datasets: [{ label, data, borderColor: '#c084fc', backgroundColor: g, fill: true, tension: .38, pointRadius: 3, pointBackgroundColor: '#e879f9' }] },
                options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: x => (prefix || '') + x.formattedValue } } }, scales: axes() } });
        },
        bar(id, labels, data, label, prefix) {
            base(); return new Chart(document.getElementById(id), { type: 'bar', data: { labels, datasets: [{ label, data, backgroundColor: 'rgba(168,85,247,.75)', borderRadius: 8 }] },
                options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: x => (prefix || '') + x.formattedValue } } }, scales: axes() } });
        },
        hbar(id, labels, data, label) {
            base(); return new Chart(document.getElementById(id), { type: 'bar', data: { labels, datasets: [{ label, data, backgroundColor: PAL, borderRadius: 8 }] },
                options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, grid: { color: grid() } }, y: { grid: { display: false } } } } });
        },
        donut(id, labels, data) {
            base(); return new Chart(document.getElementById(id), { type: 'doughnut', data: { labels, datasets: [{ data, backgroundColor: PAL, borderWidth: 0, hoverOffset: 8 }] },
                options: { maintainAspectRatio: false, cutout: '66%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } } } } });
        }
    };
})();
