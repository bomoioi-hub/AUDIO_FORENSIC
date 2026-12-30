"""Satu kali baca berkas secara bertahap, menghasilkan fitur per frame 10 ms.

Rekaman panjang tidak pernah dimuat utuh ke memori: seluruh analisis lain bekerja pada fitur ini.
"""
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np
import soundfile as sf

HOP_S = 0.01
N_BANDS = 32
EPS = 1e-10


@dataclass
class Features:
    sr: int
    channels: int
    duration: float
    n_fft: int
    hop: int
    rms_db: np.ndarray
    bands: np.ndarray           # log-energi (dB) per pita, frame x N_BANDS
    d2: np.ndarray              # selisih orde dua maksimum per frame (indikator klik)
    mean_power: np.ndarray      # rata-rata daya per bin FFT
    freqs: np.ndarray
    env_min: np.ndarray
    env_max: np.ndarray
    env_rms: np.ndarray
    peak: float
    clip_runs: list = field(default_factory=list)   # (awal, jumlah sampel, kanal)
    zero_runs: list = field(default_factory=list)   # (awal, jumlah sampel)
    total_samples: int = 0

    @property
    def times(self) -> np.ndarray:
        return np.arange(len(self.rms_db)) * self.hop / self.sr


def runs(mask: np.ndarray) -> np.ndarray:
    """Rentang [awal, akhir) berisi nilai True berurutan."""
    d = np.diff(np.concatenate(([0], mask.view(np.int8), [0])))
    return np.stack([np.flatnonzero(d == 1), np.flatnonzero(d == -1)], axis=1)


class RunCollector:
    """Menggabungkan rentang yang melintasi batas blok."""

    def __init__(self, min_len: int):
        self.min_len, self.items, self.open = min_len, [], None

    def feed(self, mask: np.ndarray, offset: int) -> None:
        r = runs(mask)
        for a, b in r:
            a, b = int(a) + offset, int(b) + offset
            if self.open and self.open[1] == a:
                a = self.open[0]
            elif self.open:
                self._close()
            self.open = (a, b)
            if b < offset + len(mask):
                self._close()
        if self.open and self.open[1] < offset + len(mask):
            self._close()

    def _close(self) -> None:
        if self.open and self.open[1] - self.open[0] >= self.min_len:
            self.items.append((self.open[0], self.open[1] - self.open[0]))
        self.open = None

    def finish(self) -> list:
        self._close()
        return self.items


def compute(path: Path, *, clip_level: float, clip_min_run: int, progress=lambda p: None, env_points: int = 4000) -> Features:
    info = sf.info(str(path))
    sr, total, ch = info.samplerate, info.frames, info.channels
    hop = max(1, int(sr * HOP_S))
    n_fft = 1 << int(np.ceil(np.log2(sr * 0.04)))
    window = np.hanning(n_fft).astype(np.float32)
    freqs = np.fft.rfftfreq(n_fft, 1 / sr)
    edges = np.geomspace(80, sr / 2, N_BANDS + 1)
    idx = np.clip(np.searchsorted(freqs, edges), 1, len(freqs) - 1)
    idx = np.maximum.accumulate(np.maximum(idx, idx[0] + np.arange(N_BANDS + 1)))
    idx = np.minimum(idx, len(freqs) - 1)
    widths = np.maximum(1, np.diff(idx))

    block = hop * 6000  # 60 detik
    clip = [RunCollector(clip_min_run) for _ in range(ch)]
    zero = RunCollector(max(2, int(sr * 0.01)))
    rms, bands, d2 = [], [], []
    power, count, peak = np.zeros(len(freqs)), 0, 0.0
    env_hop = max(1, int(np.ceil(total / env_points)))
    n_env = int(np.ceil(total / env_hop)) if total else 0
    emin, emax, esq, ecnt = np.full(n_env, np.inf), np.full(n_env, -np.inf), np.zeros(n_env), np.zeros(n_env)

    with sf.SoundFile(str(path)) as f:
        pos = 0
        while pos < total:
            f.seek(pos)
            x = f.read(min(block + n_fft, total - pos), dtype="float32", always_2d=True)
            own = x[:block]
            for c in range(ch):
                clip[c].feed(np.abs(own[:, c]) >= clip_level, pos)
            zero.feed((own == 0).all(axis=1), pos)
            peak = max(peak, float(np.abs(own).max(initial=0)))
            mono = x.mean(axis=1)
            m = mono[: len(own)]

            e = (np.arange(len(m)) + pos) // env_hop
            cuts = np.flatnonzero(np.diff(e, prepend=-1))
            bins = e[cuts]
            emin[bins] = np.minimum(emin[bins], np.minimum.reduceat(m, cuts))
            emax[bins] = np.maximum(emax[bins], np.maximum.reduceat(m, cuts))
            esq[bins] += np.add.reduceat(m.astype(np.float64) ** 2, cuts)
            ecnt[bins] += np.diff(np.append(cuts, len(m)))

            nf = int(np.ceil(len(own) / hop))
            pad = np.pad(mono, (0, max(0, (nf - 1) * hop + n_fft - len(mono))))
            for s in range(0, nf, 1500):
                k = min(1500, nf - s)
                fr = np.lib.stride_tricks.sliding_window_view(pad[s * hop: (s + k - 1) * hop + n_fft], n_fft)[::hop]
                p = np.abs(np.fft.rfft(fr * window, axis=1)) ** 2 / (window ** 2).sum() / n_fft * 2
                power += p.sum(axis=0)
                count += k
                bands.append((10 * np.log10(np.add.reduceat(p, idx[:-1], axis=1) / widths + 1e-14)).astype(np.float32))
            hops = np.pad(m, (0, nf * hop - len(m))).reshape(nf, hop)
            rms.append(10 * np.log10((hops.astype(np.float64) ** 2).mean(axis=1) + EPS))
            dd = np.abs(np.diff(np.pad(m, (1, 1 + nf * hop - len(m)), mode="edge"), n=2))
            d2.append(dd.reshape(nf, hop).max(axis=1))
            pos += block
            progress(min(1.0, pos / total))

    ecnt = np.maximum(ecnt, 1)
    clip_runs = sorted((a, n, c) for c in range(ch) for a, n in clip[c].finish())
    return Features(sr=sr, channels=ch, duration=total / sr, n_fft=n_fft, hop=hop, rms_db=np.concatenate(rms).astype(np.float32),
                    bands=np.concatenate(bands), d2=np.concatenate(d2), mean_power=power / max(1, count), freqs=freqs,
                    env_min=np.where(np.isfinite(emin), emin, 0), env_max=np.where(np.isfinite(emax), emax, 0), env_rms=np.sqrt(esq / ecnt),
                    peak=peak, clip_runs=clip_runs, zero_runs=zero.finish(), total_samples=total)
