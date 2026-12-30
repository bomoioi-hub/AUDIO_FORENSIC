from pathlib import Path

import librosa
import matplotlib
import numpy as np
import soundfile as sf

matplotlib.use("Agg")
import matplotlib.ticker as tk  # noqa: E402
from matplotlib.figure import Figure  # noqa: E402

from app import storage  # noqa: E402

COLUMNS = 1600


def stamp(t: float, _=None) -> str:
    t = max(0, t)
    return f"{int(t // 3600):02d}:{int(t % 3600 // 60):02d}:{t % 60:04.1f}"


def stft_columns(path: Path, start: float, end: float, n_fft: int, progress=lambda p: None) -> tuple[np.ndarray, int]:
    """Daya STFT dengan jumlah kolom tetap. Setiap kolom adalah rata-rata beberapa frame yang tersebar di rentangnya."""
    with sf.SoundFile(str(path)) as f:
        sr = f.samplerate
        a, b = int(start * sr), min(f.frames, int(end * sr))
        cols = int(max(1, min(COLUMNS, (b - a) // (n_fft // 8) or 1)))
        width = (b - a) / cols
        reps = int(np.clip(np.ceil(width / n_fft), 1, 4))
        win = np.hanning(n_fft)
        out = np.zeros((n_fft // 2 + 1, cols), np.float32)
        for c in range(cols):
            for r in range(reps):
                f.seek(min(max(0, f.frames - 1), int(a + (c + r / reps) * width)))
                x = f.read(n_fft, dtype="float32", always_2d=True).mean(axis=1)
                out[:, c] += np.abs(np.fft.rfft(np.pad(x, (0, n_fft - len(x))) * win)) ** 2 / reps
            if c % 100 == 0:
                progress(c / cols)
    return out / (win.sum() / 2) ** 2, sr


def image(data: np.ndarray, extent, ylabel: str, title: str, dst: Path, mel: bool = False, fmax: float = 0) -> None:
    top = float(np.percentile(data, 99.8))
    fig = Figure(figsize=(14, 4.6), dpi=110, layout="constrained")
    ax = fig.subplots()
    im = ax.imshow(data, origin="lower", aspect="auto", extent=extent, cmap="magma", vmin=max(-110, top - 85), vmax=top, interpolation="nearest")
    ax.xaxis.set_major_formatter(tk.FuncFormatter(stamp))
    ax.set(xlabel="Waktu (HH:MM:SS)", ylabel=ylabel, title=title)
    if mel:
        hz = [h for h in (125, 250, 500, 1000, 2000, 4000, 8000, 16000) if h < fmax]
        ax.set_yticks(librosa.hz_to_mel(np.array(hz)), [str(h) for h in hz])
    fig.colorbar(im, ax=ax, label="dB relatif skala penuh", pad=0.01)
    fig.savefig(dst)


def make(job, src: Path, o, suffix: str = "") -> dict:
    uuid = src.parent.name
    info = sf.info(str(src))
    start, end = o.start or 0.0, min(o.end or info.duration, info.duration)
    nyq = info.samplerate / 2
    fmin, fmax = min(o.fmin, nyq * 0.95), min(o.fmax or nyq, nyq)
    if fmax <= fmin:
        fmax = nyq
    p, sr = stft_columns(src, start, end, o.n_fft, lambda x: job.update())
    freqs = np.fft.rfftfreq(o.n_fft, 1 / sr)
    sel = (freqs >= fmin) & (freqs <= fmax)
    db = 10 * np.log10(p[sel] + 1e-14)
    lin = storage.output_file(uuid, job.id, f"spectrogram{suffix}.png")
    image(db, (start, end, fmin / 1000, fmax / 1000), "Frekuensi (kHz)", f"Spektrogram STFT, n_fft={o.n_fft}, {fmin:.0f}-{fmax:.0f} Hz", lin)
    n_mels = min(128, max(32, o.n_fft // 16))
    mel = 10 * np.log10(librosa.filters.mel(sr=sr, n_fft=o.n_fft, n_mels=n_mels, fmin=fmin, fmax=fmax, norm=None) @ p + 1e-14)
    melf = storage.output_file(uuid, job.id, f"mel{suffix}.png")
    image(mel, (start, end, librosa.hz_to_mel(fmin), librosa.hz_to_mel(fmax)), "Frekuensi (Hz, skala mel)", f"Mel spectrogram, {n_mels} pita", melf, True, fmax)
    avg = p[sel].mean(axis=1)
    f_sel = freqs[sel]
    idx = np.unique(np.linspace(0, len(f_sel) - 1, 400).astype(int))
    bands = [(20, 250, "Rendah"), (250, 2000, "Menengah"), (2000, 6000, "Menengah atas"), (6000, 20000, "Tinggi")]
    total = float(p[(freqs >= 20)].mean(axis=1).sum()) or 1.0
    return {"files": {"spectrogram": lin.name, "mel": melf.name}, "start": round(start, 3), "end": round(end, 3),
            "parameters": {"n_fft": o.n_fft, "window": "hann", "fmin": fmin, "fmax": fmax, "columns": int(p.shape[1]), "n_mels": n_mels},
            "spectrum": {"freq": [round(float(v), 1) for v in f_sel[idx]], "db": [round(float(10 * np.log10(v + 1e-14)), 2) for v in avg[idx]]},
            "distribution": [{"label": n, "from": a, "to": b, "percentage": round(100 * float(p[(freqs >= a) & (freqs < b)].mean(axis=1).sum()) / total, 2)}
                             for a, b, n in bands if a < nyq]}


def render(job, src: Path, options) -> dict:
    return {"spectrogram": make(job, src, options)}
