from pathlib import Path

import numpy as np
from matplotlib import ticker as tk
from matplotlib.figure import Figure

from .features import Features
from .spectrogram import stamp


def peaks(f: Features) -> dict:
    return {"min": np.round(f.env_min, 4).tolist(), "max": np.round(f.env_max, 4).tolist(), "rms": np.round(f.env_rms, 5).tolist(),
            "duration": f.duration, "sample_rate": f.sr, "channels": f.channels, "peak": round(f.peak, 5)}


def image(f: Features, clipping: dict, silence: dict, dst: Path) -> None:
    fig = Figure(figsize=(14, 3.4), dpi=110, layout="constrained")
    ax = fig.subplots()
    t = np.linspace(0, f.duration, len(f.env_max))
    ax.fill_between(t, f.env_min, f.env_max, color="#1f6f78", lw=0)
    ax.fill_between(t, -f.env_rms, f.env_rms, color="#63b3b0", lw=0)
    for r in silence["regions"]:
        ax.axvspan(r["start"], r["end"], color="#9aa3ad", alpha=0.25, lw=0)
    for r in clipping["regions"]:
        ax.axvline(r["start"], color="#d1495b", lw=0.8, alpha=0.8)
    ax.xaxis.set_major_formatter(tk.FuncFormatter(stamp))
    ax.set(xlim=(0, max(f.duration, 1e-3)), ylim=(-1.02, 1.02), xlabel="Waktu (HH:MM:SS)", ylabel="Amplitudo",
           title="Bentuk gelombang (abu-abu: hening, merah: clipping)")
    fig.savefig(dst)
