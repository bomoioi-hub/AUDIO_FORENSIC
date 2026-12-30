"""Pemeriksaan kontinuitas: empat petunjuk independen, dihitung di sepanjang rekaman."""
import numpy as np

from .common import finding
from .features import Features, runs

LIMIT = ("Perubahan dapat terjadi secara wajar, misalnya mikrofon berpindah, pintu tertutup, atau kontrol gain otomatis. "
         "Penyuntingan yang halus atau kompresi ulang dapat menghilangkan jejak ini, sehingga tidak adanya temuan bukan bukti keaslian.")


def _pick(score: np.ndarray, thr: float, gap: int) -> list[int]:
    """Puncak lokal di atas ambang, minimal berjarak `gap`."""
    order, chosen = np.argsort(score)[::-1], []
    for i in order:
        if score[i] < thr or len(chosen) >= 300:
            break
        if all(abs(i - j) >= gap for j in chosen):
            chosen.append(int(i))
    return sorted(chosen)


def pauses(f: Features, min_frames: int = 12) -> list[tuple[int, int]]:
    """Jeda dengan energi stabil: rentang yang memperlihatkan latar ruangan tanpa suara orang."""
    r, keep = f.rms_db, f.rms_db > -95
    if keep.sum() < 50:
        return []
    out = []
    ceiling = np.percentile(r[keep], 90) - 12
    pad = np.pad(r, (7, 7), mode="edge")
    for i in range(0, len(r), 50000):
        v = np.sort(np.lib.stride_tricks.sliding_window_view(pad[i:i + 50000 + 14], 15), axis=1)
        out.append(v[:, -2] - v[:, 1] < 4)
    stable = np.concatenate(out)[: len(r)] & keep & (r < ceiling)
    return [(int(a), int(b)) for a, b in runs(stable) if b - a >= min_frames]


def background_change(f: Features, min_db: float) -> list[dict]:
    """Bandingkan profil spektral dua jeda yang berurutan. Ruangan yang sama menghasilkan jarak kecil."""
    segs, out = pauses(f), []
    b = np.maximum(f.bands, -100)
    # Frame FFT lebih panjang dari hop, jadi beberapa frame terakhir sebuah jeda sudah memuat suara sesudahnya.
    tail = int(np.ceil(f.n_fft / f.hop)) - 1
    prof = [b[s:max(s + 8, e - tail)].mean(axis=0) for s, e in segs]
    for (s1, s2), p, q in zip(zip(segs, segs[1:]), prof, prof[1:]):
        dist = float(np.abs(p - q).mean())
        if dist >= min_db:
            a, e = s1[1] * 0.01, s2[0] * 0.01
            level = float(f.rms_db[s2[0]:s2[1]].mean() - f.rms_db[s1[0]:s1[1]].mean())
            out.append({"time": round((a + e) / 2, 3), "start": round(a, 3), "end": round(e, 3), "kind": "background",
                        "value": {"distance_db": round(dist, 2), "level_change_db": round(level, 2), "gap_s": round(e - a, 3)}})
    return out


def clicks(f: Features, ratio: float = 12.0) -> list[dict]:
    """Lonjakan selisih orde dua yang jauh melebihi sekitarnya, ciri sambungan tanpa crossfade."""
    n, w = len(f.d2), 25
    if n < 2 * w + 1:
        return []
    pad = np.pad(f.d2, w, mode="reflect")
    local = np.empty(n, np.float32)
    view = np.lib.stride_tricks.sliding_window_view(pad, 2 * w + 1)
    for i in range(0, n, 20000):
        local[i:i + 20000] = np.percentile(view[i:i + 20000], 90, axis=1)
    r = f.d2 / (local + 1e-4)
    return [{"time": i * 0.01 + 0.005, "kind": "click", "value": {"ratio_to_local_p90": round(float(r[i]), 1), "second_difference": round(float(f.d2[i]), 4)}}
            for i in _pick(r, ratio, 5)]


def energy_jumps(f: Features, min_db: float = 35.0) -> list[dict]:
    """Perubahan energi antar 30 ms yang berurutan melebihi ambang."""
    if len(f.rms_db) < 8:
        return []
    m = np.convolve(np.maximum(f.rms_db, -96), np.ones(3) / 3, "valid")
    d = np.abs(m[4:] - m[:-4])
    return [{"time": (i + 3.5) * 0.01, "kind": "energy", "value": {"change_db": round(float(m[i + 4] - m[i]), 1)}} for i in _pick(d, min_db, 20)]


def zero_edges(f: Features, min_s: float = 0.02) -> list[dict]:
    """Batas blok nol digital di tengah rekaman yang latarnya tidak nol."""
    out = []
    for a, n in f.zero_runs:
        s, e = a / f.sr, (a + n) / f.sr
        if n / f.sr >= min_s and s > 0.05 and e < f.duration - 0.05:
            out += [{"time": s, "kind": "zero", "value": {"zero_duration_s": round(e - s, 4)}}, {"time": e, "kind": "zero", "value": {"zero_duration_s": round(e - s, 4)}}]
    return out[:300]


KINDS = {
    "background": ("Perubahan karakter latar", "Jarak rata-rata profil spektral (32 pita) antara dua jeda berurutan yang energinya stabil"),
    "click": ("Diskontinuitas bentuk gelombang", "Rasio selisih orde dua sampel terhadap persentil 90 lokal (±250 ms)"),
    "energy": ("Perubahan energi mendadak", "Selisih RMS 30 ms berjarak 40 ms"),
    "zero": ("Batas nol digital", "Deret sampel bernilai tepat nol di dalam rekaman"),
}


def analyze(f: Features, background_db: float) -> dict:
    params = {"background_min_db": background_db, "pause_stability_db": 4, "click_ratio": 12, "energy_jump_db": 35, "zero_min_s": 0.02}
    cues = sorted(background_change(f, background_db) + clicks(f) + energy_jumps(f) + zero_edges(f), key=lambda c: c["time"])
    found = [finding("continuity_" + c["kind"], KINDS[c["kind"]][0], c.get("start", max(0, c["time"] - 0.05)), c.get("end", min(f.duration, c["time"] + 0.05)),
                     KINDS[c["kind"]][1], params, c["value"], LIMIT) for c in cues]
    return {"method": "Gabungan empat petunjuk: " + "; ".join(v[1] for v in KINDS.values()), "parameters": params, "limitations": LIMIT,
            "cues": cues, "counts": {k: sum(c["kind"] == k for c in cues) for k in KINDS}, "pauses_used": len(pauses(f)), "findings": found}
