import { $, $$, api, el } from './lib';

const form = $('#registration'), panels = $$('[data-step]', form), marks = $$('.steps li');
const cfg = form.dataset, files = new Map();
let step = 0, seq = 0;
$('.nojs-only', form)?.remove();

const field = n => form.elements[n];
const okName = v => /^[^<>{}]{3,150}$/.test(v) && /\p{L}{2,}/u.test(v), okInst = v => /^[^<>{}]{2,200}$/.test(v) && /\p{L}/u.test(v);
const valid = [
    () => okName(field('full_name').value.trim()) && okInst(field('institution').value.trim()) && !!field('examination_type').value,
    () => files.size > 0 && [...files.values()].every(f => f.id),
    () => $$('[data-consent]', form).every(c => c.checked),
];
const allValid = () => valid.every(f => f());

function show(n) {
    step = n;
    panels.forEach((p, i) => p.hidden = i !== n);
    marks.forEach((m, i) => { i === n ? m.setAttribute('aria-current', 'step') : m.removeAttribute('aria-current'); m.classList.toggle('done', i < n); });
    if (n === 3) summary();
    refresh();
    $('h2', panels[n]).focus({ preventScroll: true });
}
function refresh() {
    $$('[data-next]', form).forEach(b => b.disabled = !valid[+b.dataset.next]());
    $('#submit').disabled = !allValid();
}
function summary() {
    const rows = [['Nama lengkap', field('full_name').value], ['Asal institusi', field('institution').value], ['Jenis pemeriksaan', field('examination_type').selectedOptions[0].text], ['Judul', field('title').value], ['Tujuan', field('purpose').value],
        ['Berkas', [...files.values()].map(f => `${f.name} (${f.info.size}, ${f.info.duration})`).join('; ')]];
    $('#summary').replaceChildren(...rows.filter(r => r[1].trim()).flatMap(([k, v]) => [el('dt', {}, k), el('dd', {}, v)]));
}

async function upload(file) {
    const key = ++seq, f = { name: file.name };
    const text = el('span', { class: 'small muted' }, 'Menyiapkan'), bar = el('div', { class: 'progress-bar' }), track = el('div', { class: 'progress my-2', role: 'progressbar', ariaLabel: `Unggahan ${file.name}` }, bar), detail = el('div', { class: 'small' });
    const drop = el('button', { type: 'button', class: 'btn btn-sm btn-quiet' }, 'Hapus');
    const card = el('div', { class: 'filecard' }, el('div', { class: 'd-flex justify-content-between gap-2 align-items-start' }, el('div', {}, el('strong', { class: 'text-break' }, file.name), el('div', {}, text)), drop), track, detail);
    $('#files').append(card);
    const abort = new AbortController();
    drop.onclick = () => { abort.abort(); files.delete(key); card.remove(); if (f.uid) api(`${cfg.upload}/${f.uid}`, { method: 'DELETE' }).catch(() => {}); refresh(); };
    const fail = m => { track.remove(); text.textContent = 'Tidak dapat dipakai'; detail.replaceChildren(el('span', { class: 'text-danger' }, m)); };
    const ext = file.name.split('.').pop().toLowerCase();
    if (!cfg.formats.split(',').includes(ext)) return fail(`Format .${ext} tidak didukung.`);
    if (file.size > cfg.maxMb * 1048576) return fail(`Ukuran melebihi batas ${cfg.maxMb} MB.`);
    if (!file.size) return fail('Berkas kosong.');
    files.set(key, f);
    refresh();
    try {
        const s = await api(cfg.upload, { method: 'POST', body: { name: file.name, size: file.size }, signal: abort.signal });
        f.uid = s.id;
        for (let i = 0; i < s.chunks; i++) {
            const d = new FormData();
            d.append('index', i);
            d.append('chunk', file.slice(i * s.chunk_size, (i + 1) * s.chunk_size), 'chunk');
            for (let t = 0; ; t++) {
                try { await api(`${cfg.upload}/${s.id}/potongan`, { method: 'POST', body: d, signal: abort.signal }); break; } catch (e) {
                    if (abort.signal.aborted || t >= 3 || (e.status && e.status < 500 && e.status !== 429)) throw e;
                    text.textContent = 'Koneksi terputus, mencoba lagi';
                    await new Promise(r => setTimeout(r, 1500 * 2 ** t));
                }
            }
            const pct = Math.round((i + 1) / s.chunks * 100);
            bar.style.width = pct + '%';
            text.textContent = `Mengunggah ${pct} persen`;
        }
        text.textContent = 'Memvalidasi isi audio';
        f.info = await api(`${cfg.upload}/${s.id}/selesai`, { method: 'POST', signal: abort.signal });
        f.id = f.info.id;
        track.remove();
        text.textContent = 'Unggahan selesai, audio valid';
        detail.textContent = `${f.info.size}, ${f.info.format}, durasi ${f.info.duration}`;
    } catch (e) {
        if (abort.signal.aborted) return;
        files.delete(key);
        fail(e.message);
    }
    refresh();
}

const input = $('#audio'), zone = $('.drop');
function add(list) {
    const room = cfg.maxFiles - files.size;
    if (list.length > room) $('#upload-error').textContent = `Maksimum ${cfg.maxFiles} berkas per registrasi.`; else $('#upload-error').textContent = '';
    [...list].slice(0, Math.max(0, room)).forEach(upload);
}
input.addEventListener('change', () => { add(input.files); input.value = ''; });
input.removeAttribute('name');
['dragenter', 'dragover'].forEach(t => zone.addEventListener(t, e => { e.preventDefault(); zone.classList.add('over'); }));
['dragleave', 'drop'].forEach(t => zone.addEventListener(t, e => { e.preventDefault(); zone.classList.remove('over'); }));
zone.addEventListener('drop', e => add(e.dataTransfer.files));

$$('[data-next]', form).forEach(b => b.addEventListener('click', () => valid[+b.dataset.next]() && show(+b.dataset.next + 1)));
$$('[data-back]', form).forEach(b => b.addEventListener('click', () => show(+b.dataset.back)));
form.addEventListener('input', refresh);
form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input') && step < 3) { e.preventDefault(); $('[data-next]', panels[step])?.click(); } });
form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!allValid()) return;
    const btn = $('#submit'), err = $('#submit-error');
    btn.disabled = true;
    btn.textContent = 'Menghitung hash dan menyimpan';
    err.hidden = true;
    const d = new FormData(form);
    [...files.values()].forEach(f => d.append('uploads[]', f.id));
    try { location.assign((await api(form.action, { method: 'POST', body: d })).redirect); } catch (x) {
        err.textContent = x.message;
        err.hidden = false;
        btn.textContent = 'MULAI PROSES FORENSIK';
        refresh();
    }
});
addEventListener('beforeunload', e => { if ([...files.values()].some(f => !f.id)) e.preventDefault(); });
show(0);
