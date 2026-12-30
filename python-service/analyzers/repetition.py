"""Deteksi bagian berulang dengan sidik audio 32-bit (gagasan Haitsma & Kalker, ISMIR 2002)."""
from pathlib import Path

import numpy as np
import soundfile as sf

N_FFT, HOP, BANDS = 4096, 256, 33


def fingerprint(path: Path) -> tuple[np.ndarray, np.ndarray, float]:
    """Masukan WAV mono 16 kHz. Mengembalikan sidik per frame, energi dB, dan durasi hop."""
    hashes, energy, prev = [], [], None
    win = np.hanning(N_FFT).astype(np.float32)
    with sf.SoundFile(str(path)) as f:
        sr, total = f.samplerate, f.frames
        fr = np.fft.rfftfreq(N_FFT, 1 / sr)
        idx = np.searchsorted(fr, np.geomspace(300, 3000, BANDS + 1))
        idx = np.maximum(idx, idx[0] + np.arange(BANDS + 1))
        pos, block = 0, HOP * 2000
        while pos + N_FFT <= total:
            f.seek(pos)
            x = f.read(min(block + N_FFT - HOP, total - pos), dtype="float32")
            frames = np.lib.stride_tricks.sliding_window_view(x, N_FFT)[::HOP]
            p = np.abs(np.fft.rfft(frames * win, axis=1)) ** 2
            e = np.log(np.add.reduceat(p, idx, axis=1)[:, :BANDS] + 1e-9)
            energy.append(10 * np.log10((frames ** 2).mean(axis=1) + 1e-10))
            d = e[:, :-1] - e[:, 1:]
            d0 = np.vstack([d[:1] if prev is None else prev, d[:-1]])
            hashes.append(np.packbits(d - d0 > 0, axis=1).view(">u4").ravel().astype(np.uint32))
            prev = d[-1:]
            pos += block
    if not hashes:
        return np.array([], np.uint32), np.array([]), HOP / 16000
    return np.concatenate(hashes), np.concatenate(energy), HOP / sr


def find(path: Path, min_s: float = 1.5, max_ber: float = 0.2, min_gap_s: float = 2.0) -> list[dict]:
    h, e, dt = fingerprint(path)
    win, gap = int(min_s / dt), int(min_gap_s / dt)
    if len(h) < win + gap:
        return []
    active = e > max(-60.0, min(np.percentile(e, 20) + 3, np.percentile(e, 95) - 20))  # abaikan jeda
    pos = np.flatnonzero(active)
    pos = pos[np.argsort(h[pos], kind="stable")]
    votes: dict[int, int] = {}
    if not len(pos):
        return []
    bounds = np.flatnonzero(np.diff(h[pos].astype(np.int64), prepend=-1))
    ends = np.append(bounds[1:], len(pos))
    same = np.flatnonzero(ends - bounds > 1)
    for g in same:
        a, b = bounds[g], ends[g]
        if b - a > 40:  # pola terlalu umum, tidak informatif
            continue
        p = pos[a:b]
        for i in range(len(p)):
            for lag in (p[i + 1:] - p[i]):
                if lag >= gap:
                    votes[int(lag)] = votes.get(int(lag), 0) + 1
    out: list[dict] = []
    for lag, v in sorted(votes.items(), key=lambda kv: -kv[1])[:50]:
        if v < 5:
            break
        x = h[:-lag] ^ h[lag:]
        ber = np.unpackbits(x.astype(">u4").view(np.uint8)).reshape(-1, 32).mean(axis=1)
        m = np.convolve(np.where(active[:-lag] | active[lag:], ber, 0.5), np.ones(win) / win, "valid")
        ok = np.flatnonzero(m <= max_ber)
        if not len(ok):
            continue
        for grp in np.split(ok, np.flatnonzero(np.diff(ok) > win) + 1):
            a, b = grp[0], grp[-1] + win
            good = np.flatnonzero(ber[a:b] <= max_ber)  # rapatkan tepi ke frame yang benar-benar cocok
            a, b = a + good[0], a + good[-1] + 1
            s1, e1 = a * dt, b * dt + N_FFT / 16000 / 2
            item = {"first_start": round(s1, 3), "first_end": round(e1, 3), "second_start": round(s1 + lag * dt, 3), "second_end": round(e1 + lag * dt, 3),
                    "bit_error_rate": round(float(m[grp].min()), 4), "matching_hashes": v}
            if not any(abs(o["second_start"] - o["first_start"] - lag * dt) < 0.1 and o["first_start"] < e1 and s1 < o["first_end"] for o in out):
                out.append(item)
    return sorted(out, key=lambda o: o["first_start"])[:100]
