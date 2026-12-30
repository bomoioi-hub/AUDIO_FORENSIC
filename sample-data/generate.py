"""Membuat audio sintetis untuk demonstrasi, lengkap dengan kebenaran acuannya (ground-truth.json).

Suara berasal dari eSpeak NG, bukan rekaman orang. Butuh espeak-ng dan ffmpeg di PATH.
Jalankan dengan Python dari venv python-service: python sample-data/generate.py
"""
import json
import subprocess
import tempfile
from pathlib import Path

import numpy as np
import soundfile as sf
from scipy import signal

HERE, SR = Path(__file__).resolve().parent, 44100
A, B = ("id+m3", 35), ("id+f2", 72)
TALKS = {
    "rapat-jadwal": [(A, "Selamat pagi, apakah barang sudah diterima di kantor?"), (B, "Sudah diterima tadi pagi. Nanti saya kirimkan kembali dokumennya."),
                     (A, "Baik. Rapat kita pindahkan ke hari Kamis pukul sepuluh pagi."), (B, "Baik, saya akan memberi tahu semua anggota tim tentang perubahan jadwal rapat."),
                     (A, "Terima kasih. Jangan lupa membawa laporan keuangan bulan ini.")],
    "pesanan-barang": [(B, "Halo, saya ingin menanyakan pesanan barang nomor dua belas."), (A, "Pesanan itu sudah dikirim kemarin sore melalui kurir."),
                       (B, "Apakah alamat pengirimannya sudah benar?"), (A, "Alamatnya gudang utama di jalan Merdeka. Barang akan tiba besok pagi.")],
    "wawancara": [(A, "Silakan ceritakan kegiatan penelitian Anda tahun ini."), (B, "Tahun ini kami meneliti pengenalan suara untuk bahasa daerah."),
                  (A, "Apa tantangan terbesarnya?"), (B, "Tantangan terbesar adalah data suara yang masih sangat sedikit.")],
}


def speak(voice, text: str) -> np.ndarray:
    with tempfile.TemporaryDirectory() as d:
        p = Path(d) / "a.wav"
        subprocess.run(["espeak-ng", "-v", voice[0], "-p", str(voice[1]), "-s", "145", "-w", str(p), text], check=True)
        x, sr = sf.read(p)
    x = signal.resample_poly(x, SR, sr)
    act = np.flatnonzero(np.abs(x) > 0.005)
    return 0.45 * x[act[0]:act[-1]] / np.abs(x).max()


def noise(n: int, rng, tilt: float = 0.97, level: float = 0.002) -> np.ndarray:
    x = signal.lfilter([1], [1, -tilt], rng.standard_normal(n))
    return level * x / x.std()


def talk(lines, rng):
    x, truth, t = [np.zeros(int(0.8 * SR))], [], 0.8
    for i, (v, text) in enumerate(lines):
        s = speak(v, text)
        truth.append({"start": round(t, 3), "end": round(t + len(s) / SR, 3), "speaker": "A" if v is A else "B", "text": text})
        pause = np.zeros(int(rng.uniform(0.7, 1.2) * SR))
        x += [s, pause]
        t += (len(s) + len(pause)) / SR
    x = np.concatenate(x)
    return x + noise(len(x), rng), truth


def save(name: str, x: np.ndarray, fmt: str, args: list[str]) -> str:
    out = HERE / f"{name}.{fmt}"
    with tempfile.TemporaryDirectory() as d:
        p = Path(d) / "a.wav"
        sf.write(p, np.clip(x, -1, 1), SR, subtype="PCM_16")
        subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", str(p), *args, str(out)], check=True)
    return out.name


def main() -> None:
    rng, truth = np.random.default_rng(2026), {}
    mp3 = ["-c:a", "libmp3lame", "-b:a", "128k"]
    clean = {}
    for name, lines in TALKS.items():
        x, seg = talk(lines, rng)
        clean[name] = (x, seg)
        truth[save(name, x, "mp3", mp3)] = {"segments": seg, "edits": []}
    x, seg = clean["pesanan-barang"]
    truth[save("pesanan-barang-m4a", x, "m4a", ["-c:a", "aac", "-b:a", "96k"])] = {"segments": seg, "edits": []}
    x, seg = clean["wawancara"]
    truth[save("wawancara-opus", x, "opus", ["-c:a", "libopus", "-b:a", "32k"])] = {"segments": seg, "edits": []}
    # Versi yang sengaja disunting: sisipan dari ruangan lain, nol digital, clipping, dan pengulangan.
    x, seg = clean["rapat-jadwal"]
    a, b = int((seg[1]["end"] + 0.35) * SR), int((seg[2]["end"] + 0.35) * SR)
    other = speak(A, "Rapat dibatalkan sampai pemberitahuan berikutnya.")
    other = np.concatenate([np.zeros(int(0.5 * SR)), other, np.zeros(int(0.6 * SR))])
    other = other + noise(len(other), rng, 0.2, 0.009)
    loud = np.clip(x[b:] * 3.0, -1, 1)
    rep = x[int((seg[0]["start"] - 0.3) * SR):int((seg[0]["end"] + 0.3) * SR)]
    parts = [("asli", x[:a]), ("sisipan ruangan lain", other), ("asli", x[b:b + 6 * SR]), ("nol digital", np.zeros(int(0.4 * SR))), ("pengulangan awal", rep), ("clipping", loud[-4 * SR:])]
    t, edits = 0.0, []
    for n, p in parts:
        edits.append({"part": n, "start": round(t, 3), "end": round(t + len(p) / SR, 3)})
        t += len(p) / SR
    truth[save("rapat-disunting", np.concatenate([p for _, p in parts]), "wav", ["-c:a", "pcm_s16le"])] = {"segments": [], "edits": edits}
    (HERE / "ground-truth.json").write_text(json.dumps(truth, ensure_ascii=False, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
