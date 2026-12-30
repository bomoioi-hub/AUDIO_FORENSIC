import { Modal } from 'bootstrap';
import WaveSurfer from 'wavesurfer.js';
import Hover from 'wavesurfer.js/dist/plugins/hover.esm.js';
import Regions from 'wavesurfer.js/dist/plugins/regions.esm.js';
import Timeline from 'wavesurfer.js/dist/plugins/timeline.esm.js';
import { $, $$, api, el, parseStamp, read, stamp } from './lib';

const D = read('exam-data'), css = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
const colors = () => ({ waveColor: css('--series-1'), progressColor: css('--accent-strong'), cursorColor: css('--amber') });
const clock = $('#clock'), regions = Regions.create();
let ws = null, sel = null, loop = false, zoom = 0;

if ($('#wave') && D.audio) {
    ws = WaveSurfer.create({ container: '#wave', url: D.audio, peaks: D.peaks ? [D.peaks.max, D.peaks.min] : undefined, duration: D.peaks ? D.duration : undefined, height: 88, cursorWidth: 2, dragToSeek: false, ...colors(),
        plugins: [regions, Timeline.create({ height: 18, formatTimeCallback: s => stamp(s).slice(0, 8), style: { color: css('--muted'), fontSize: '11px' } }), Hover.create({ formatTimeCallback: stamp, lineColor: css('--amber'), labelBackground: '#10202a', labelColor: '#fff' })] });
    ws.setVolume(.9);
    ws.on('timeupdate', t => { clock.textContent = stamp(t); follow(t); });
    ws.on('play', () => icon('pause-fill', 'Jeda'));
    ws.on('pause', () => icon('play-fill', 'Putar'));
    ws.on('finish', () => loop && !sel && ws.play());
    ws.on('error', e => { $('#player-error').hidden = false; $('#player-error').textContent = 'Audio tidak dapat diputar pada peramban ini. ' + (e?.message ?? ''); });
    document.addEventListener('themechange', () => ws.setOptions(colors()));
    regions.enableDragSelection({ color: 'rgba(200,122,46,.22)' });
    regions.on('region-created', r => { if (r.id.startsWith('mark')) return; sel?.remove(); sel = r; ranges(); });
    regions.on('region-updated', r => r === sel && ranges());
    regions.on('region-out', r => { if (loop && r === sel && ws.isPlaying()) ws.setTime(r.start); });
    regions.on('region-clicked', (r, e) => { e.stopPropagation(); ws.setTime(r.start); });
    marks();
    $('#play').onclick = () => ws.playPause();
    $('#stop').onclick = () => { ws.pause(); ws.setTime(0); };
    $$('[data-skip]').forEach(b => b.onclick = () => ws.setTime(Math.min(D.duration, Math.max(0, ws.getCurrentTime() + +b.dataset.skip))));
    $('#volume').oninput = e => ws.setVolume(+e.target.value);
    $('#speed').onchange = e => ws.setPlaybackRate(+e.target.value, true);
    $('#zoom').oninput = e => { zoom = +e.target.value; ws.zoom(zoom); };
    $('#loop').onclick = e => { loop = !loop; e.currentTarget.setAttribute('aria-pressed', loop); e.currentTarget.classList.toggle('active', loop); if (loop && sel) { ws.setTime(sel.start); ws.play(); } };
    $('#clear').onclick = () => { sel?.remove(); sel = null; ranges(); };
    document.addEventListener('keydown', e => {
        if (e.target.closest('input, textarea, select, button, a, [contenteditable], .modal')) return;
        if (e.code === 'Space') { e.preventDefault(); ws.playPause(); }
        if (e.code === 'ArrowLeft') ws.setTime(Math.max(0, ws.getCurrentTime() - 2));
        if (e.code === 'ArrowRight') ws.setTime(ws.getCurrentTime() + 2);
    });
}
function icon(i, label) { $('#play i').className = 'bi bi-' + i; $('#play').ariaLabel = label; }
function marks() {
    const put = (id, start, content, color) => regions.addRegion({ id: 'mark-' + id, start, content, color, drag: false, resize: false });
    (D.bookmarks ?? []).forEach(b => put('b' + b.id, b.time, '', css('--amber')));
}
export function seek(t, play = false) { if (!ws) return; ws.setTime(t); if (play) ws.play(); }
document.addEventListener('click', e => { const b = e.target.closest('[data-at]'); if (b) seek(+b.dataset.at, true); });

/** Rentang terpilih mengisi semua formulir yang membutuhkan waktu mulai dan selesai. */
function ranges() {
    $('#selection').textContent = sel ? `${stamp(sel.start)} sampai ${stamp(sel.end)}` : 'belum ada';
    $$('[data-range=start]').forEach(i => i.value = sel ? stamp(sel.start) : '');
    $$('[data-range=end]').forEach(i => i.value = sel ? stamp(sel.end) : '');
}
// Masukan waktu HH:MM:SS.mmm diubah menjadi detik sebelum dikirim.
$$('form').filter(f => $('[data-range]', f)).forEach(f => f.addEventListener('submit', e => {
    for (const i of $$('[data-range]', f)) {
        const t = parseStamp(i.value);
        i.setCustomValidity(t == null ? 'Gunakan format HH:MM:SS.mmm' : '');
        if (!i.reportValidity()) return e.preventDefault();
        $(`input[type=hidden][name=${i.dataset.name}]`, f).value = t;
    }
}));

// Transkripsi
const segs = D.segments ?? [], rows = new Map($$('.seg').map(n => [+n.dataset.id, n]));
let current = null;
const find = t => { let a = 0, b = segs.length - 1, hit = null; while (a <= b) { const m = (a + b) >> 1; if (segs[m].s <= t) { hit = segs[m]; a = m + 1; } else b = m - 1; } return hit && t < hit.e ? hit : null; };
function follow(t) {
    const h = find(t);
    if (h?.id === current) return;
    rows.get(current)?.classList.remove('on');
    current = h?.id ?? null;
    const n = rows.get(current);
    if (!n) return;
    n.classList.add('on');
    const box = n.closest('.scroll');
    if ($('#follow')?.checked && box?.offsetParent) box.scrollTo({ top: n.offsetTop - box.offsetTop - box.clientHeight / 3 });
}
const spk = id => D.speakers?.[id] ?? { label: 'Tanpa label', color: '#8a979e' };
const who = id => { const s = spk(id), n = el('span', { class: 'who' }, el('i'), s.label); n.style.setProperty('--c', s.color); return n; };
const at = t => el('button', { type: 'button', class: 'at', 'data-at': t }, stamp(t));

function highlight(p, text, q) {
    if (!q) return void (p.textContent = text);
    const low = text.toLowerCase(), out = [];
    let i = 0;
    for (let k; (k = low.indexOf(q, i)) >= 0; i = k + q.length) out.push(text.slice(i, k), el('mark', {}, text.slice(k, k + q.length)));
    p.replaceChildren(...out, text.slice(i));
}
const F = $('#transcript-filter');
function filter() {
    const q = F.elements.q.value.trim().toLowerCase(), who_ = F.elements.speaker.value, a = parseStamp(F.elements.from.value || '0') ?? 0, b = F.elements.to.value ? parseStamp(F.elements.to.value) ?? Infinity : Infinity, view = F.elements.view.value;
    const list = segs.filter(s => (!q || s.t.toLowerCase().includes(q)) && (!who_ || String(s.p ?? '') === who_) && s.e > a && s.s < b), ids = new Set(list.map(s => s.id));
    $('#transcript-count').textContent = `${list.length} dari ${segs.length} segmen`;
    $('#by-segment').hidden = view !== 'segmen';
    const alt = $('#by-other');
    alt.hidden = view === 'segmen';
    if (view === 'segmen') segs.forEach(s => { const n = rows.get(s.id); n.hidden = !ids.has(s.id); n.style.display = n.hidden ? 'none' : ''; highlight($('p', n), s.t, q); });
    if (view === 'pembicara') {
        const g = Map.groupBy ? Map.groupBy(list.filter(s => s.k !== 'no_speech'), s => s.p) : list.reduce((m, s) => m.set(s.p, [...(m.get(s.p) ?? []), s]), new Map());
        alt.replaceChildren(...[...g].flatMap(([p, l]) => [el('h3', { class: 'mt-3' }, who(p)), ...l.map(s => { const x = el('p', { class: 'mb-1' }); highlight(x, s.t, q); return el('div', { class: 'd-flex gap-3' }, at(s.s), x); })]));
    }
    if (view === 'detik') seconds(alt, list, a, Math.min(b, D.duration));
}
/** Satu baris per detik. Kata ditempatkan pada detik kata itu mulai diucapkan. */
function seconds(box, list, a, b) {
    const from = Math.floor(a), to = Math.min(Math.ceil(b), from + 600), by = new Map();
    const push = (t, p, w) => { const k = Math.floor(t); by.has(k) || by.set(k, []); const l = by.get(k), last = l.at(-1); last?.p === p ? last.w += w : l.push({ p, w }); };
    list.forEach(s => (D.words?.[s.id] && !s.x ? D.words[s.id].forEach(([t, w]) => push(t, s.p, w)) : push(s.s, s.p, s.t + ' ')));
    const out = [];
    for (let t = from; t < to; t++) {
        const s = segs.find(x => x.s < t + 1 && x.e > t), parts = by.get(t);
        out.push(el('div', { class: 'd-flex gap-3 border-top py-1' }, at(t), el('div', {}, ...(parts ? parts.map(x => el('div', {}, who(x.p), ' ', x.w.trim())) : [el('span', { class: 'muted' }, s && s.k !== 'no_speech' ? '(ucapan berlanjut)' : '[tidak ada percakapan]')]))));
    }
    if (to < b) out.push(el('p', { class: 'note mt-2' }, `Ditampilkan 600 detik pertama dari rentang. Isi kolom waktu mulai, misalnya ${stamp(to).slice(0, 8)}, untuk melihat kelanjutannya.`));
    box.replaceChildren(...out);
}
if (F) { F.addEventListener('input', filter); F.addEventListener('submit', e => e.preventDefault()); filter(); }

const ed = $('#segment-modal');
if (ed) {
    const form = $('form', ed);
    let row = null;
    document.addEventListener('click', async e => {
        const b = e.target.closest('[data-edit]');
        if (!b) return;
        row = segs.find(s => s.id === +b.dataset.edit);
        form.elements.text.value = row.t;
        form.elements.speaker_id.value = row.p ?? '';
        form.elements.reason.value = '';
        $('.text-danger', form).textContent = '';
        $('#segment-time').textContent = `${stamp(row.s)} sampai ${stamp(row.e)}`;
        const h = $('#segment-history');
        h.textContent = 'Memuat riwayat';
        Modal.getOrCreateInstance(ed).show();
        try {
            const d = await api(`${D.routes.segment}/${row.id}/riwayat`);
            const low = d.words.filter(w => w.probability < .5).map(w => w.word.trim());
            h.replaceChildren(...[el('p', { class: 'mb-1' }, el('strong', {}, 'Keluaran model: '), d.raw ?? '-'), low.length ? el('p', { class: 'mb-1' }, el('strong', {}, 'Kata dengan probabilitas model di bawah 0,5: '), low.join(', ')) : null,
                ...d.revisions.map(v => el('p', { class: 'mb-1' }, `${v.at}, ${v.user} mengubah ${v.field} dari "${v.old ?? '-'}" menjadi "${v.new ?? '-'}"${v.reason ? `. Alasan: ${v.reason}` : ''}`))].filter(Boolean));
        } catch (x) { h.textContent = x.message; }
    });
    $$('[data-insert]', form).forEach(b => b.onclick = () => form.elements.text.value = b.dataset.insert);
    $('[data-listen]', form).onclick = () => seek(row.s, true);
    form.addEventListener('submit', async e => {
        e.preventDefault();
        try {
            const d = await api(`${D.routes.segment}/${row.id}`, { method: 'PUT', body: { text: form.elements.text.value, speaker_id: form.elements.speaker_id.value || null, reason: form.elements.reason.value || null } });
            Object.assign(row, { t: d.text, p: d.speaker?.id ?? null, k: d.kind, x: d.is_edited });
            const n = rows.get(row.id);
            n.className = `seg ${d.kind}`;
            $('.who', n).replaceWith(who(row.p));
            $('[data-edited]', n).hidden = !d.is_edited;
            filter();
            $('#validated')?.replaceChildren(el('span', { class: 'tag t-warning' }, 'Perlu divalidasi ulang'));
            if ($('#validate-form')) $('#validate-form').hidden = false;
            Modal.getInstance(ed).hide();
        } catch (x) { $('.text-danger', form).textContent = x.message; }
    });
}

// Penanda
const bm = $('#bookmark-form');
bm?.addEventListener('submit', async e => {
    e.preventDefault();
    try {
        const b = await api(D.routes.bookmark, { method: 'POST', body: { time: ws?.getCurrentTime() ?? 0, label: bm.elements.label.value } });
        $('#bookmarks').append(bookmark(b));
        regions.addRegion({ id: 'mark-b' + b.id, start: b.time, color: css('--amber'), drag: false, resize: false });
        bm.reset();
        bm.nextElementSibling.textContent = '';
    } catch (x) { bm.nextElementSibling.textContent = x.message; }
});
function bookmark(b) {
    const li = el('li', { class: 'd-flex gap-3 align-items-center border-top py-2' }, at(b.time), el('span', { class: 'flex-grow-1' }, b.label));
    if (b.own !== false) li.append(el('button', { type: 'button', class: 'btn btn-sm btn-quiet', ariaLabel: 'Hapus penanda', onclick: async () => { await api(`${D.routes.bookmark}/${b.id}`, { method: 'DELETE' }); li.remove(); regions.getRegions().find(r => r.id === 'mark-b' + b.id)?.remove(); } }, 'Hapus'));
    return li;
}
$('#bookmarks')?.append(...(D.bookmarks ?? []).map(bookmark));

// Rantai filter: hanya filter yang dicentang yang dikirim.
$$('[data-filter]').forEach(c => { const f = c.closest('.filter-row').querySelector('fieldset'), sync = () => f.disabled = !c.checked; c.addEventListener('change', sync); sync(); });

// Perbandingan A/B memindahkan posisi putar antara audio asli dan hasil pemrosesan.
$$('[data-ab]').forEach(box => {
    const [a, b] = $$('audio', box);
    $('button[data-swap]', box).onclick = () => { const from = b.paused ? a : b, to = from === a ? b : a, t = from.currentTime; ws?.pause(); from.pause(); to.currentTime = t; to.play(); $('[data-now]', box).textContent = to === a ? 'ORIGINAL AUDIO' : 'PROCESSED AUDIO'; };
});

// Asisten
const as = $('#assistant');
if (as) {
    const out = $('#assistant-out');
    as.addEventListener('submit', async e => {
        e.preventDefault();
        out.replaceChildren(el('p', { class: 'muted' }, 'Menyusun'));
        try {
            const d = await api(D.routes.assistant, { method: 'POST', body: { task: as.elements.task.value, query: as.elements.query.value || null } });
            out.replaceChildren(...[el('p', {}, el('span', { class: 'derived' }, 'AI-GENERATED DRAFT'), ' ', el('span', { class: 'derived' }, 'MEMERLUKAN VALIDASI PEMERIKSA')), d.validated ? null : el('p', { class: 'small muted' }, 'Transkripsi yang dirujuk belum divalidasi pemeriksa.'),
                ...d.items.map(i => el('div', { class: 'border-top py-2' }, i.heading ? el('strong', { class: 'd-block' }, i.heading) : null, el('span', {}, i.text), ' ', ...i.refs.slice(0, 12).flatMap(r => [at(r.start), ' ']), i.refs.length > 12 ? el('span', { class: 'small muted' }, `dan ${i.refs.length - 12} rujukan lain`) : null)), d.note ? el('p', { class: 'muted' }, d.note) : null].filter(Boolean));
        } catch (x) { out.replaceChildren(el('p', { class: 'text-danger' }, x.message)); }
    });
    as.elements.task.addEventListener('change', () => as.elements.query.closest('[data-q]').hidden = as.elements.task.value !== 'kata_kunci');
}
