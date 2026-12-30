from pathlib import Path

import numpy as np
import soundfile as sf
from scipy import signal

from .common import finding
from .features import Features

METHOD = "Persentil energi frame 10 ms (P10 sebagai noise floor, P90 sebagai level sinyal), dihitung global dan per jendela 5 detik"
LIMIT = ("Nilai adalah estimasi tanpa sinyal referensi. Bila percakapan hampir tidak berjeda, noise floor cenderung terlalu tinggi "
         "dan SNR terlalu rendah. Penekan noise pada perangkat perekam juga mengubah hasil.")


def hum(path: Path) -> list[dict]:
    """Cari dengung listrik 50/60 Hz beserta harmoniknya pada maksimum 5 menit pertama."""
    with sf.SoundFile(str(path)) as f:
        x, sr = f.read(min(f.frames, f.samplerate * 300), dtype="float32", always_2d=True).mean(axis=1), f.samplerate
    if len(x) < sr * 4:
        return []
    q = max(1, sr // 2000)
    x = signal.resample_poly(x, 1, q) if q > 1 else x
    sr = sr / q
    fr, p = signal.welch(x, sr, nperseg=min(len(x), int(sr * 4)), average="median")
    db = 10 * np.log10(p + 1e-20)
    out = []
    for base in (50, 60):
        prom = []
        for h in (1, 2, 3, 4):
            near, around = np.abs(fr - base * h) <= 0.6, (np.abs(fr - base * h) > 2) & (np.abs(fr - base * h) <= 9)
            if near.any() and around.any():
                prom.append(float(db[near].max() - np.median(db[around])))
        if sum(v > 12 for v in prom) >= 2:
            out.append({"base_hz": base, "prominence_db": [round(v, 1) for v in prom]})
    return out


def analyze(f: Features, path: Path, change_db: float) -> dict:
    db = f.rms_db[f.rms_db > -95]  # abaikan nol digital
    params = {"floor_percentile": 10, "signal_percentile": 90, "window_s": 5, "change_db": change_db}
    if len(db) < 50:
        return {"method": METHOD, "limitations": LIMIT, "parameters": params, "noise_floor_db": None, "snr_db": None,
                "windows": [], "findings": [], "hum": [], "note": "Sinyal terlalu pendek atau seluruhnya hening untuk dianalisis."}
    p10, p90 = np.percentile(db, [10, 90])
    ratio = 10 ** ((p90 - p10) / 10) - 1
    snr = float(10 * np.log10(ratio)) if ratio > 1e-3 else None

    size = int(5 / (f.hop / f.sr))
    step, windows = f.hop / f.sr, []
    for i in range(0, len(f.rms_db), size):
        w = f.rms_db[i:i + size]
        w = w[w > -95]
        if len(w) >= size // 5:
            windows.append({"start": round(i * step, 3), "end": round(min((i + size) * step, f.duration), 3),
                            "floor_db": round(float(np.percentile(w, 10)), 2), "level_db": round(float(np.percentile(w, 90)), 2)})
    found = []
    for a, b in zip(windows, windows[1:]):
        d = b["floor_db"] - a["floor_db"]
        if abs(d) >= change_db:
            found.append(finding("noise_change", "Perubahan tingkat noise", a["start"], b["end"], METHOD, params,
                                 {"floor_before_db": a["floor_db"], "floor_after_db": b["floor_db"], "difference_db": round(d, 2)}, LIMIT))
    high = [w for w in windows if w["level_db"] - w["floor_db"] < 10]
    for w in high[:200]:
        found.append(finding("high_noise", "Noise tinggi relatif terhadap sinyal", w["start"], w["end"], METHOD, {**params, "max_dynamic_db": 10},
                             {"floor_db": w["floor_db"], "level_db": w["level_db"]}, LIMIT))
    quiet = f.rms_db <= p10 + 3
    profile = f.bands[quiet & (f.rms_db > -95)].mean(axis=0) if quiet.any() else f.bands.mean(axis=0)
    lin = 10 ** (profile / 10)
    flat = float(np.exp(np.log(lin).mean()) / lin.mean())
    return {"method": METHOD, "limitations": LIMIT, "parameters": params, "noise_floor_db": round(float(p10), 2),
            "signal_level_db": round(float(p90), 2), "snr_db": None if snr is None else round(snr, 2), "windows": windows,
            "background_profile_db": [round(float(v), 2) for v in profile], "background_flatness": round(flat, 4),
            "background_note": "Mendekati derau merata" if flat > 0.5 else "Energi latar terkonsentrasi pada pita tertentu",
            "hum": hum(path), "findings": found}
