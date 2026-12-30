import { BarController, BarElement, CategoryScale, Chart, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';
import { $$, read } from './lib';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip, Legend);
const data = read('charts'), made = [];
function draw() {
    made.splice(0).forEach(c => c.destroy());
    const css = getComputedStyle(document.documentElement), v = n => css.getPropertyValue(n).trim();
    Chart.defaults.font.family = 'IBM Plex Sans, sans-serif';
    Chart.defaults.color = v('--muted');
    $$('canvas[data-chart]').forEach(c => {
        const k = c.dataset.chart, d = data[k], line = k === 'monthly', unit = c.dataset.unit ?? '';
        const value = { beginAtZero: true, grid: { color: v('--line') }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 6 } }, cat = { grid: { display: false }, border: { color: v('--line') }, ticks: { callback(i) { const s = String(this.getLabelForValue(i)); return s.length > 24 ? s.slice(0, 23) + '…' : s; } } };
        const mk = (label, key, col) => ({ label, data: d[key], borderColor: v(col), backgroundColor: v(col), borderWidth: 2, pointRadius: 4, pointHoverRadius: 6, pointBorderColor: v('--surface'), pointBorderWidth: 2 });
        made.push(new Chart(c, {
            type: line ? 'line' : 'bar',
            data: { labels: d.labels, datasets: line ? [mk('Registrasi', 'registrasi', '--series-1'), mk('Laporan terbit', 'laporan', '--series-2')] : [{ data: d.values, backgroundColor: v('--series-1'), maxBarThickness: 20, borderRadius: { topRight: 4, bottomRight: 4 } }] },
            options: { indexAxis: line ? 'x' : 'y', maintainAspectRatio: false, animation: false, interaction: { mode: 'index', axis: line ? 'x' : 'y', intersect: false }, scales: line ? { x: cat, y: value } : { x: value, y: cat },
                plugins: { legend: { display: line, align: 'start', labels: { usePointStyle: true, boxHeight: 6 } }, tooltip: { callbacks: { label: t => `${line ? t.dataset.label + ': ' : ''}${t.parsed[line ? 'y' : 'x'].toLocaleString('id-ID')} ${unit}` } } } },
        }));
    });
}
draw();
document.addEventListener('themechange', draw);
