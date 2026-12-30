"""Mengukur transkripsi, diarization, dan petunjuk penyambungan terhadap audio sintetis yang jawabannya diketahui.

Jalankan dari akar proyek dengan Python milik venv layanan:
    python docs/evaluation/evaluate.py
Butuh espeak-ng, ffmpeg, dan model whisper-small. Hasil ditulis ke docs/evaluation/results.json.
Metrik memakai definisi yang sama dengan app/Services/Metrics.php (huruf kecil, tanpa tanda baca, DER tanpa collar).
"""
import json
import os
import re
import subprocess
import sys
import tempfile
from functools import lru_cache
from pathlib import Path
from types import SimpleNamespace

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / "python-service"), str(ROOT / "sample-data")]
os.environ.setdefault("AFAI_INTERNAL_TOKEN", "evaluasi-lokal-tanpa-server-000000")
os.environ.setdefault("AFAI_WORK_ROOT", tempfile.gettempdir())
os.chdir(ROOT / "python-service")

import generate as g  # noqa: E402
import numpy as np  # noqa: E402
import soundfile as sf  # noqa: E402
from analyzers import continuity, features, manipulation, metadata  # noqa: E402
from schemas.requests import AnalyzeOptions, DiarizeRequest, TranscribeRequest  # noqa: E402
from scipy.optimize import linear_sum_assignment  # noqa: E402
from services import diarization, transcription  # noqa: E402

JOB = SimpleNamespace(update=lambda *a, **k: None, progress=0)
REF = {"evidence_uuid": "0" * 8 + "-0000-0000-0000-" + "0" * 12, "file_name": "0" * 36 + ".wav"}
SR = g.SR
g.speak = lru_cache(maxsize=None)(g.speak)

# Nama kondisi => (SNR derau putih dalam dB, argumen ffmpeg untuk kompresi, ekstensi)
CONDITIONS = {
    "bersih": (None, None, None),
    "derau, SNR 20 dB": (20, None, None),
    "derau, SNR 10 dB": (10, None, None),
    "derau, SNR 5 dB": (5, None, None),
    "derau, SNR 0 dB": (0, None, None),
    "MP3 32 kbps": (None, ["-c:a", "libmp3lame", "-b:a", "32k"], "mp3"),
    "Opus 8 kbps": (None, ["-c:a", "libopus", "-b:a", "8k"], "opus"),
    "telepon G.711 8 kHz": (None, ["-ar", "8000", "-c:a", "pcm_alaw"], "wav"),
}


def ff(*a):
    subprocess.run(["ffmpeg", "-v", "error", "-y", *map(str, a)], check=True)


def norm(s: str) -> str:
    return " ".join(re.sub(r"[^\w\s]|_", " ", s.lower()).split())


def distance(a, b) -> int:
    prev = list(range(len(b) + 1))
    for i, x in enumerate(a, 1):
        cur = [i]
        for j, y in enumerate(b, 1):
            cur.append(min(prev[j] + 1, cur[-1] + 1, prev[j - 1] + (x != y)))
        prev = cur
    return prev[-1]


def der_counts(ref, hyp, dur):
    n = int(dur * 100) + 1

    def grid(segs):
        ks = sorted({s["speaker"] for s in segs})
        m = np.zeros((max(1, len(ks)), n), bool)
        for s in segs:
            m[ks.index(s["speaker"]), round(s["start"] * 100):round(s["end"] * 100)] = True
        return m
    r, h = grid(ref), grid(hyp)
    co = r.astype(int) @ h.T.astype(int)
    ok = co[linear_sum_assignment(-co)].sum()
    a, b = r.sum(0), h.sum(0)
    return np.array([np.clip(a - b, 0, None).sum(), np.clip(b - a, 0, None).sum(), np.minimum(a, b).sum() - ok, a.sum()], float), len(h)


def speech_eval(tmp: Path) -> list[dict]:
    talks = {}
    rng = np.random.default_rng(7)
    for name, lines in g.TALKS.items():
        talks[name] = g.talk(lines, rng)
    out = []
    for cond, (snr, codec, ext) in CONDITIONS.items():
        w = c = nw = nc = 0
        der, secs, dur, found, texts = np.zeros(4), 0.0, 0.0, [], {}
        for name, (x, seg) in talks.items():
            if snr is not None:
                speech = np.concatenate([x[int(s["start"] * SR):int(s["end"] * SR)] for s in seg])
                x = x + rng.standard_normal(len(x)) * np.sqrt(np.mean(speech**2) / 10 ** (snr / 10))
                x = x / max(1, np.abs(x).max())
            src, low = tmp / "s.wav", tmp / "low.wav"
            sf.write(src, np.clip(x, -1, 1), SR, subtype="PCM_16")
            if codec:
                ff("-i", src, *codec, tmp / f"c.{ext}")
                src = tmp / f"c.{ext}"
            ff("-i", src, "-ar", 16000, "-ac", 1, "-c:a", "pcm_s16le", low)
            t = transcription.run(JOB, low, TranscribeRequest(**REF, model="small", device="cpu", language="id"))
            hyp, ref = norm(" ".join(s["text"] for s in t["segments"])), norm(" ".join(s["text"] for s in seg))
            w, nw = w + distance(ref.split(), hyp.split()), nw + len(ref.split())
            c, nc = c + distance(ref, hyp), nc + len(ref)
            secs, dur = secs + t["processing_seconds"], dur + t["duration"]
            d, k = der_counts(seg, diarization.run(JOB, low, DiarizeRequest(**REF))["segments"], t["duration"])
            der += d
            found.append(k)
            texts[name] = {"acuan": ref, "keluaran": hyp}
        out.append({"kondisi": cond, "wer": w / nw, "cer": c / nc, "kata_acuan": nw, "der": der[:3].sum() / der[3], "der_terlewat": der[0] / der[3],
                    "der_salah_alarm": der[1] / der[3], "der_tertukar": der[2] / der[3], "pembicara_terdeteksi": found, "real_time_factor": secs / dur, "teks": texts})
        print(f"{cond:24} WER {out[-1]['wer']:.3f} CER {out[-1]['cer']:.3f} DER {out[-1]['der']:.3f} pembicara {found} RTF {out[-1]['real_time_factor']:.2f}", flush=True)
    return out


def edit(kind: str, x, seg, rng):
    """Suntingan dilakukan di tengah jeda, tempat penyunting yang teliti akan memotong."""
    mid = [int((a["end"] + b["start"]) / 2 * SR) for a, b in zip(seg, seg[1:])]
    i = int(rng.integers(len(mid) - 1))
    if kind == "utuh":
        return x
    if kind == "sisipan dari latar berbeda":
        s = g.speak(g.A, "Rapat dibatalkan sampai pemberitahuan berikutnya.")
        s = np.concatenate([np.zeros(int(0.4 * SR)), s, np.zeros(int(0.4 * SR))])
        return np.concatenate([x[:mid[i]], s + g.noise(len(s), rng, 0.2, 0.009), x[mid[i]:]])
    if kind == "penghapusan pada latar sama":
        return np.concatenate([x[:mid[i]], x[mid[i + 1]:]])
    return np.concatenate([x[:mid[i]], np.zeros(int(0.3 * SR)), x[mid[i]:]])  # jeda nol digital


def splice_eval(tmp: Path, n: int = 25) -> list[dict]:
    rng, o, rows = np.random.default_rng(11), AnalyzeOptions(), []
    lines = [x for t in g.TALKS.values() for x in t]
    for ext, codec in (("WAV", None), ("MP3 64 kbps", ["-c:a", "libmp3lame", "-b:a", "64k"])):
        for kind in ("utuh", "sisipan dari latar berbeda", "penghapusan pada latar sama", "jeda nol digital"):
            hit = 0
            for _ in range(n):
                x, seg = g.talk([lines[i] for i in rng.permutation(len(lines))[:4]], rng)
                src, wav = tmp / "m.wav", tmp / "m2.wav"
                sf.write(src, np.clip(edit(kind, x, seg, rng), -1, 1), SR, subtype="PCM_16")
                if codec:
                    ff("-i", src, *codec, tmp / "m.mp3")
                    ff("-i", tmp / "m.mp3", "-c:a", "pcm_s16le", wav)
                f = features.compute(wav if codec else src, clip_level=o.clip_level, clip_min_run=o.clip_min_run)
                hit += bool(manipulation.splice(f, continuity.analyze(f, o.background_change_db)["cues"]))
            rows.append({"format": ext, "jenis": kind, "ditandai": hit, "jumlah": n})
            print(f"{ext:12} {kind:30} ditandai {hit}/{n}", flush=True)
    return rows


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as d:
        res = {"versi": metadata.library_versions(), "model": "faster-whisper small, CPU int8, bahasa id", "suntingan": splice_eval(Path(d)), "ucapan": speech_eval(Path(d))}
    (ROOT / "docs/evaluation/results.json").write_text(json.dumps(res, ensure_ascii=False, indent=2), encoding="utf-8")
