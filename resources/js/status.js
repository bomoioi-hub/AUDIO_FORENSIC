import { $, api, el, read } from './lib';

const root = $('#progress'), icons = { completed: 'check-circle-fill', running: 'arrow-repeat', failed: 'x-circle-fill', skipped: 'dash-circle', pending: 'circle' }, words = { completed: 'Selesai', running: 'Berjalan', failed: 'Gagal', skipped: 'Tidak diminta', pending: 'Menunggu' };
const span = s => s == null ? '-' : s < 60 ? `${s} detik` : s < 3600 ? `${Math.floor(s / 60)} menit ${s % 60} detik` : `${Math.floor(s / 3600)} jam ${Math.floor(s % 3600 / 60)} menit`;
const tag = (t, l) => el('span', { class: `tag t-${t}` }, l);
let released = null;

function draw(d) {
    $('#case-status').replaceChildren(tag(d.tone, d.status_label));
    if (released === false && d.released) return location.reload();
    released = d.released;
    root.replaceChildren(...d.evidences.map(e => {
        const j = e.job, box = el('section', { class: 'panel' }, el('div', { class: 'panel-head' }, el('div', {}, el('h2', { class: 'mono mb-1' }, e.number), el('div', { class: 'muted text-break' }, `${e.name}, ${e.duration}`)), j ? tag(j.tone, j.label) : null));
        if (!j) { box.append(el('p', { class: 'mb-0 mt-2' }, 'Berkas telah diterima. Pemrosesan akan dimulai oleh petugas.')); return box; }
        if (j.progress != null) {
            const p = Math.round(j.progress * 100);
            box.append(el('div', { class: 'progress mt-3 mb-1', role: 'progressbar', ariaValueNow: p, ariaValueMin: 0, ariaValueMax: 100, ariaLabel: 'Kemajuan keseluruhan' }, el('div', { class: 'progress-bar', style: `width:${p}%` })), el('div', { class: 'small muted' }, `${p} persen tahap otomatis selesai`));
        }
        box.append(el('p', { class: 'small muted mt-2' }, `Mulai ${j.started}. Waktu proses ${span(j.elapsed)}.${j.stage_eta ? ` Tahap ini diperkirakan selesai dalam ${span(j.stage_eta)}.` : ''}${j.waiting ? ' Layanan AI belum menjawab, sistem akan mencoba lagi.' : ''}`));
        if (j.error) box.append(el('div', { class: 'note warn mb-2' }, j.error));
        box.append(el('ul', { class: 'stages' }, ...j.stages.map(s => el('li', { class: s.status }, el('i', { class: `bi bi-${icons[s.status]}`, ariaHidden: true }), el('span', {}, s.label), el('span', { class: 'small tabular' }, s.status === 'running' && s.progress != null ? `${Math.round(s.progress * 100)} persen` : words[s.status])))));
        return box;
    }));
}
draw(read('status-data'));
async function loop(wait = 4000) {
    if (!document.hidden) try { const d = await api(root.dataset.url); draw(d); wait = d.evidences.some(e => ['queued', 'running'].includes(e.job?.status)) ? 4000 : 30000; } catch { wait = 20000; }
    setTimeout(loop, wait, wait);
}
setTimeout(loop, 3000);
