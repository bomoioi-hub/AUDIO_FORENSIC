"""Peningkatan keterdengaran pada salinan kerja. Hasilnya audio turunan, bukan barang bukti."""
from pathlib import Path

import numpy as np
import soundfile as sf
from scipy import signal

from analyzers import metadata
from app import ffmpeg, storage

from .extraction import describe


def _sos(kind: str, freq, sr: int, order: int = 4):
    nyq = sr / 2
    f = np.clip(np.atleast_1d(freq).astype(float), 5, nyq * 0.98)
    return signal.butter(order, f if len(f) > 1 else f[0], kind, fs=sr, output="sos")


def peaking(freq: float, gain_db: float, q: float, sr: int) -> np.ndarray:
    a, w = 10 ** (gain_db / 40), 2 * np.pi * min(freq, sr * 0.49) / sr
    al = np.sin(w) / (2 * q)
    b = np.array([1 + al * a, -2 * np.cos(w), 1 - al * a])
    c = np.array([1 + al / a, -2 * np.cos(w), 1 - al / a])
    return np.concatenate([b / c[0], c / c[0]])[None, :]


def denoise(x: np.ndarray, sr: int, strength: float) -> np.ndarray:
    """Pengurangan spektral: profil noise = persentil 10 tiap bin, gain dibatasi agar tidak membuat bagian hening total."""
    n = 1 << int(np.log2(sr * 0.032) + 0.5)
    _, _, z = signal.stft(x, sr, nperseg=n, noverlap=n * 3 // 4)
    p = np.abs(z) ** 2
    # Daya noise Gauss per bin berdistribusi eksponensial: persentil 10 = 0,105 x rata-rata.
    prof = np.percentile(p[:, :: max(1, p.shape[1] // 5000)], 10, axis=1, keepdims=True) / 0.105
    floor = 10 ** (-(6 + 18 * strength) / 20)
    g = np.sqrt(np.maximum(1 - (1 + 2 * strength) * prof / (p + 1e-14), floor ** 2))
    g = signal.convolve2d(g, np.ones((3, 5)) / 15, mode="same", boundary="symm") if g.size < 4e7 else g
    _, y = signal.istft(z * g, sr, nperseg=n, noverlap=n * 3 // 4)
    return np.pad(y, (0, max(0, len(x) - len(y))))[: len(x)].astype(np.float32)


def apply(x: np.ndarray, sr: int, f) -> tuple[np.ndarray, dict]:
    """Mengembalikan sinyal dan parameter yang benar-benar dipakai, termasuk nilai bawaan."""
    t = f.type
    if t == "high_pass":
        return signal.sosfiltfilt(_sos("highpass", f.frequency, sr), x).astype(np.float32), {"frequency": f.frequency, "order": 4}
    if t == "low_pass":
        return signal.sosfiltfilt(_sos("lowpass", f.frequency, sr), x).astype(np.float32), {"frequency": f.frequency, "order": 4}
    if t == "band_pass":
        return signal.sosfiltfilt(_sos("bandpass", (f.frequency, f.frequency_high), sr), x).astype(np.float32), {"frequency": f.frequency, "frequency_high": f.frequency_high, "order": 4}
    if t == "equalizer":
        q = f.q or 1.0
        return signal.sosfilt(peaking(f.frequency, f.gain_db, q, sr), x).astype(np.float32), {"frequency": f.frequency, "gain_db": f.gain_db, "q": q}
    if t == "hum_removal":
        base, q, y = f.frequency or 50.0, f.q or 30.0, x
        for h in range(1, 9):
            if base * h < sr * 0.45:
                b, a = signal.iirnotch(base * h, q * h, sr)
                y = signal.filtfilt(b, a, y)
        return y.astype(np.float32), {"frequency": base, "harmonics": 8, "q": q}
    if t == "noise_reduction":
        s = 0.5 if f.strength is None else f.strength
        return denoise(x, sr, s), {"strength": s, "noise_percentile": 10}
    if t == "voice_enhancement":
        s = 0.5 if f.strength is None else f.strength
        y = signal.sosfiltfilt(_sos("bandpass", (90, min(7600, sr * 0.48)), sr), x).astype(np.float32)
        y = signal.sosfilt(peaking(2500, 3, 0.8, sr), denoise(y, sr, s)).astype(np.float32)
        return y, {"chain": ["band_pass 90-7600 Hz", "noise_reduction", "equalizer 2500 Hz +3 dB"], "strength": s}
    if t == "volume":
        return x * 10 ** (f.gain_db / 20), {"gain_db": f.gain_db}
    target = -1.0 if f.target_db is None else f.target_db  # normalize
    peak = float(np.abs(x).max(initial=0))
    return (x * (10 ** (target / 20) / peak) if peak > 1e-6 else x), {"target_db": target, "measured_peak": round(peak, 5)}


def run(job, src: Path, filters) -> dict:
    uuid = src.parent.name
    tmp = storage.output_file(uuid, job.id, "tmpsrc.wav")
    dst = storage.output_file(uuid, job.id, "enhanced.wav")
    try:
        ffmpeg.decode_wav(src, tmp)
        source = describe(src) if src.suffix == ".wav" else {"file": src.name}
        x, sr = sf.read(str(tmp), dtype="float32", always_2d=True)
        applied = []
        for i, f in enumerate(filters):
            job.update(0.1 + 0.8 * i / len(filters), f"Menerapkan {f.type}")
            if f.type == "normalize":  # satu faktor untuk semua kanal agar keseimbangan stereo tetap
                flat, used = apply(x.reshape(-1), sr, f)
                x = flat.reshape(x.shape)
            else:
                cols = [apply(x[:, c], sr, f) for c in range(x.shape[1])]
                x, used = np.stack([c[0] for c in cols], axis=1), cols[0][1]
            applied.append({"type": f.type, **used})
        clipped = int((np.abs(x) > 1).sum())
        sf.write(str(dst), np.clip(x, -1, 1), sr, subtype="PCM_16")
        return {"output": describe(dst), "source": source, "filters": applied, "clipped_samples": clipped, "versions": metadata.library_versions()}
    finally:
        tmp.unlink(missing_ok=True)
