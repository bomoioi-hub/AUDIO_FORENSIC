"""Membuat public/img/hero.png dari rekaman contoh yang disunting."""
import subprocess
from pathlib import Path

import numpy as np
from matplotlib.figure import Figure
from matplotlib.colors import LinearSegmentedColormap
from scipy import signal

root = Path(__file__).parent
sr = 16000
raw = subprocess.run(["ffmpeg", "-v", "error", "-i", str(root / "rapat-disunting.wav"), "-ac", "1", "-ar", str(sr), "-f", "f32le", "-"], capture_output=True, check=True).stdout
x = np.frombuffer(raw, np.float32)
_, t, s = signal.stft(x, sr, nperseg=1024, noverlap=768)
db = 20 * np.log10(np.abs(s[:512]) + 1e-6)
fig = Figure(figsize=(18, 4.2), dpi=100, facecolor="#071015")
a, b = fig.add_axes([0, .66, 1, .34]), fig.add_axes([0, 0, 1, .64])
n = 1800
e = np.abs(x[:len(x) // n * n]).reshape(n, -1).max(1)
a.fill_between(np.linspace(0, len(x) / sr, n), -e, e, color="#3fb3ad", lw=0)
a.set(xlim=(0, len(x) / sr), ylim=(-1.05, 1.05), facecolor="#071015")
b.imshow(db, origin="lower", aspect="auto", extent=(0, len(x) / sr, 0, 8), vmin=np.percentile(db, 25), vmax=db.max() - 4,
         cmap=LinearSegmentedColormap.from_list("f", ["#071015", "#0f3d43", "#1d8a88", "#e0a35c", "#fff4e0"]))
for v in (11.6, 16.5):
    a.axvline(v, color="#e0a35c", lw=1.2)
    b.axvline(v, color="#e0a35c", lw=1.2)
a.axis("off")
b.axis("off")
fig.savefig(root.parent / "public/img/hero.png", facecolor=fig.get_facecolor())
