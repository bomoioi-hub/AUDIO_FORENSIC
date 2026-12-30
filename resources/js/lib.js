export const $ = (s, r = document) => r.querySelector(s);
export const $$ = (s, r = document) => [...r.querySelectorAll(s)];
export const csrf = () => $('meta[name=csrf-token]').content;
export const read = id => { const n = document.getElementById(id); return n ? JSON.parse(n.textContent) : null; };

/** HH:MM:SS.mmm, sama dengan Format::time di server. */
export function stamp(s) {
    const ms = Math.round(Math.max(0, s || 0) * 1000), p = (v, n = 2) => String(v).padStart(n, '0');
    return `${p(Math.floor(ms / 3600000))}:${p(Math.floor(ms / 60000) % 60)}:${p(Math.floor(ms / 1000) % 60)}.${p(ms % 1000, 3)}`;
}
export function parseStamp(v) {
    const p = String(v).trim().replace(',', '.').split(':').map(Number);
    return p.some(Number.isNaN) || !p.length ? null : p.reduce((a, b) => a * 60 + b, 0);
}
export function el(tag, attrs = {}, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) k === 'class' ? n.className = v : k in n && k !== 'list' ? n[k] = v : n.setAttribute(k, v);
    n.append(...kids.filter(k => k != null));
    return n;
}
export async function api(url, { method = 'GET', body, signal } = {}) {
    const form = body instanceof FormData;
    const r = await fetch(url, { method, signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(body && !form ? { 'Content-Type': 'application/json' } : {}) }, body: form ? body : body ? JSON.stringify(body) : undefined });
    const data = r.status === 204 ? null : await r.json().catch(() => null);
    if (!r.ok) {
        const fallback = { 419: 'Sesi telah berakhir. Muat ulang halaman.', 413: 'Ukuran kiriman melebihi batas server.', 429: 'Terlalu banyak permintaan. Tunggu sebentar.' }[r.status] ?? `Permintaan gagal (${r.status}).`;
        const e = new Error(r.status === 419 || r.status === 413 ? fallback : Object.values(data?.errors ?? {})[0]?.[0] ?? data?.message ?? fallback);
        e.status = r.status;
        throw e;
    }
    return data;
}
