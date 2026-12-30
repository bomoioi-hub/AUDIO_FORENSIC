import { Modal, Dropdown, Tab, Collapse } from 'bootstrap';
import { $, $$, api, el } from './lib';

export { Modal, Dropdown, Tab, Collapse };

$$('[data-theme-toggle]').forEach(b => b.addEventListener('click', () => {
    const t = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.bsTheme = t;
    try { localStorage.setItem('theme', t); } catch { /* penyimpanan dinonaktifkan */ }
    document.dispatchEvent(new CustomEvent('themechange'));
}));
$('[data-side-toggle]')?.addEventListener('click', () => $('.side').classList.toggle('open'));
document.addEventListener('click', e => { if (!e.target.closest('.side, [data-side-toggle]')) $('.side')?.classList.remove('open'); });

// Formulir berisiko meminta konfirmasi lewat dialog, bukan window.confirm.
document.addEventListener('submit', e => {
    const f = e.target, msg = f.dataset.confirm;
    if (msg && !f.dataset.ok) {
        e.preventDefault();
        const m = $('#confirm');
        $('[data-text]', m).textContent = msg;
        $('[data-yes]', m).onclick = () => { f.dataset.ok = 1; Modal.getOrCreateInstance(m).hide(); f.requestSubmit(e.submitter); };
        Modal.getOrCreateInstance(m).show();
        return;
    }
    if (!e.defaultPrevented && !f.dataset.ajax && f.method === 'post') setTimeout(() => $$('button[type=submit], button:not([type])', f).forEach(b => b.disabled = true));
});
addEventListener('pageshow', e => { if (e.persisted) location.reload(); });

$$('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    const t = b.innerHTML;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Tersalin'; } catch { b.textContent = 'Salin manual'; }
    setTimeout(() => b.innerHTML = t, 1600);
}));
$$('[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form.requestSubmit()));

// Tab aktif disimpan pada alamat agar dapat ditautkan dan bertahan setelah formulir dikirim.
const openTab = () => { const b = location.hash && $(`[data-bs-target="${CSS.escape(location.hash.slice(1)).replace(/^/, '#')}"]`); if (b) Tab.getOrCreateInstance(b).show(); };
$$('[data-bs-toggle=tab]').forEach(b => b.addEventListener('shown.bs.tab', () => { history.replaceState(null, '', b.dataset.bsTarget); sessionStorage.setItem('tab:' + location.pathname, b.dataset.bsTarget); }));
if (!location.hash && $('[data-bs-toggle=tab]')) { const t = sessionStorage.getItem('tab:' + location.pathname); if (t) history.replaceState(null, '', t); }
openTab();
addEventListener('hashchange', openTab);

const bell = $('[data-bell]');
if (bell) {
    const tick = async () => {
        if (document.hidden) return;
        try {
            const d = await api(bell.dataset.bell);
            $('[data-count]', bell).textContent = d.count || '';
            const box = $('[data-latest]', bell);
            box.replaceChildren(...(d.latest.length ? d.latest.map(n => el('a', { class: 'dropdown-item text-wrap py-2', href: n.url }, el('div', { class: 'fw-semibold' }, n.title), el('div', { class: 'small muted' }, n.body))) : [el('div', { class: 'px-3 py-2 muted' }, 'Tidak ada notifikasi baru')]));
        } catch { /* dicoba lagi pada putaran berikutnya */ }
    };
    tick();
    setInterval(tick, 45000);
}

const tables = $$('table[data-dt]');
if (tables.length) {
    const { default: DataTable } = await import('datatables.net-bs5');
    tables.forEach(t => new DataTable(t, { pageLength: 25, order: [], columnDefs: [{ targets: 'nosort', orderable: false }], language: { search: 'Cari', lengthMenu: '_MENU_ baris', info: '_START_ sampai _END_ dari _TOTAL_', infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_)', emptyTable: 'Belum ada data', zeroRecords: 'Tidak ada yang cocok' } }));
}

// Pekerjaan yang masih berjalan dipantau; halaman dimuat ulang ketika selesai.
$$('[data-job]').forEach(box => {
    let wait = 2500;
    const poll = async () => {
        try {
            const j = await api(box.dataset.job);
            $('[data-job-text]', box).textContent = `${j.label}: ${j.stage ?? j.status_label}${j.progress == null ? '' : ' ' + Math.round(j.progress * 100) + ' persen'}`;
            if (!['queued', 'running'].includes(j.status)) { if (j.error) { $('[data-job-text]', box).textContent = `${j.label} gagal: ${j.error}`; return; } location.reload(); return; }
        } catch { wait = 10000; }
        setTimeout(poll, wait);
    };
    poll();
});
