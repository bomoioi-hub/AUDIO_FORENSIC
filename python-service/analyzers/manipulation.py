"""Merangkum petunjuk menjadi indikasi. Tidak pernah menyatakan rekaman asli atau palsu."""
import re

import numpy as np

from .common import CATEGORIES, finding
from .features import Features

LOSSLESS = ("pcm", "flac", "alac", "wavpack", "ape")
EDITORS = re.compile(r"audacity|audition|sound ?forge|wavelab|reaper|pro ?tools|garageband|goldwave|ocenaudio|premiere|davinci|capcut|filmora|izotope", re.I)
CONVERTERS = re.compile(r"lavf|lavc|lame|libmp3|ffmpeg|handbrake", re.I)


SPLICE_M = "Latar berubah mendadak di dalam satu jeda (maksimal 0,5 detik), atau perubahan latar yang memuat diskontinuitas bentuk gelombang"
CUT_M = "Blok nol digital di tengah rekaman yang latarnya tidak nol"


def splice(f: Features, cues: list[dict], max_gap: float = 0.5) -> list[dict]:
    out = []
    for c in (c for c in cues if c["kind"] == "background"):
        inside = [d for d in cues if d["kind"] == "click" and c["start"] - 0.05 <= d["time"] <= c["end"] + 0.05]
        if c["value"]["gap_s"] <= max_gap or inside:
            a, b = (c["start"], c["end"]) if not inside else (inside[0]["time"] - 0.05, inside[-1]["time"] + 0.05)
            out.append(finding("splice", "Indikasi penyambungan audio", max(0, a), b, SPLICE_M, {"max_gap_s": max_gap},
                               {**c["value"], "clicks": [d["time"] for d in inside]},
                               "Mesin yang tiba-tiba menyala, mikrofon yang disentuh, atau gain otomatis dapat menimbulkan pola serupa. Dengarkan titik ini."))
    for a, n in f.zero_runs:
        s, e = a / f.sr, (a + n) / f.sr
        if e - s >= 0.02 and s > 0.05 and e < f.duration - 0.05 and len(out) < 300:
            out.append(finding("cut", "Indikasi pemotongan audio", s, e, CUT_M, {"min_duration_s": 0.02}, {"zero_duration_s": round(e - s, 4)},
                               "Fitur penekan hening atau gangguan transmisi pada perangkat juga dapat menghasilkan nol digital."))
    return out


def bandwidth(f: Features) -> dict:
    """Frekuensi tertinggi yang masih berisi energi, dan kecuraman tepinya."""
    db = 10 * np.log10(f.mean_power + 1e-16)
    k = max(1, int(200 / (f.freqs[1] - f.freqs[0])))
    sm = np.convolve(db, np.ones(k) / k, "same")
    nyq = f.sr / 2
    span = max(1, int(1000 / (f.freqs[1] - f.freqs[0])))
    lo, hi = np.searchsorted(f.freqs, 2000), len(sm) - span // 2 - k
    if hi - span <= lo:
        return {"cutoff_hz": None, "drop_db": None, "nyquist_hz": nyq}
    drop = sm[lo:hi - span] - sm[lo + span:hi]
    i = int(np.argmax(drop))
    j = lo + i + span // 2
    above = sm[lo + i + span:hi]
    flat_above = len(above) > 0 and float(np.percentile(above, 95)) <= float(sm[lo + i + span]) + 6
    sharp = drop[i] >= 18 and flat_above and f.freqs[j] < 0.94 * nyq
    return {"cutoff_hz": round(float(f.freqs[j])) if sharp else None, "drop_db": round(float(drop[i]), 1), "nyquist_hz": nyq}


def recompression(bw: dict, meta: dict) -> dict:
    method = "Pencarian tepi pita curam (penurunan minimal 18 dB per 1 kHz) pada spektrum rata-rata, dibandingkan dengan codec dan bitrate"
    params = {"min_drop_db": 18, "span_hz": 1000}
    limit = ("Perangkat perekam, codec telepon, dan pengubahan sample rate juga membatasi pita frekuensi. Metode ini tidak dapat menentukan "
             "berapa kali kompresi terjadi maupun tujuannya.")
    codec, rate, cut = meta.get("codec") or "", meta.get("bit_rate") or 0, bw["cutoff_hz"]
    ev = {**bw, "codec": codec, "bit_rate": rate}
    if cut is None:
        return finding("recompression", "Indikasi kompresi ulang", None, None, method, params, ev, limit, "none")
    if codec.startswith(LOSSLESS):
        return finding("recompression", "Indikasi kompresi ulang", None, None, method, params,
                       {**ev, "reason": "Format lossless tetapi pita frekuensi terpotong curam seperti hasil codec lossy atau upsampling."}, limit)
    if codec == "mp3" and rate >= 256000 and cut < 17500:
        return finding("recompression", "Indikasi kompresi ulang", None, None, method, params,
                       {**ev, "reason": "Bitrate tinggi tetapi batas pita setara encoder bitrate rendah."}, limit)
    return finding("recompression", "Indikasi kompresi ulang", None, None, method, params,
                   {**ev, "reason": "Batas pita masih wajar untuk codec dan bitrate ini, sehingga metode ini tidak dapat membedakan kompresi tunggal dan ganda."}, limit, "inconclusive")


def metadata_consistency(meta: dict) -> list[dict]:
    method = "Pemeriksaan aturan terhadap tag dan struktur kontainer hasil FFprobe"
    limit = "Metadata mudah berubah atau dihapus, termasuk oleh aplikasi pesan. Keberadaan maupun ketiadaannya tidak membuktikan keaslian atau manipulasi."
    out = []

    def add(reason: str, ev: dict, cat: str = "review"):
        out.append(finding("metadata", "Indikasi ketidakkonsistenan metadata", None, None, method, {}, {"reason": reason, **ev}, limit, cat))

    text = " ".join(str(v) for v in [meta.get("encoder"), meta.get("encoder_marker"), *(meta.get("application") or {}).values()] if v)
    if m := EDITORS.search(text):
        add("Metadata menyebut perangkat lunak penyunting audio atau video.", {"software": m.group(0), "value": text[:200]})
    elif m := CONVERTERS.search(text):
        add("Berkas pernah ditulis oleh encoder perangkat lunak, bukan langsung oleh perekam perangkat keras.", {"software": m.group(0), "value": text[:200]}, "inconclusive")
    d, s = meta.get("duration"), meta.get("stream_duration")
    if d and s and abs(d - s) > 0.5:
        add("Durasi kontainer berbeda dari durasi aliran audio.", {"container_s": d, "stream_s": s})
    c, m2 = meta.get("creation_time"), meta.get("modification_time")
    if c and m2 and c != m2:
        add("Waktu pembuatan berbeda dari waktu perubahan.", {"creation_time": c, "modification_time": m2})
    if not out:
        out.append(finding("metadata", "Indikasi ketidakkonsistenan metadata", None, None, method, {}, {}, limit, "none"))
    return out


def summarize(f: Features, meta: dict, continuity: dict, noise: dict, repeats: list[dict]) -> dict:
    found: list[dict] = []

    def none(type_: str, label: str, method: str, limit: str):
        found.append(finding(type_, label, None, None, method, {}, {}, limit, "none"))

    joins = splice(f, continuity["cues"])
    found += joins
    limit = "Penyuntingan yang rapi, crossfade, atau kompresi ulang dapat menghilangkan jejak sambungan."
    for t, label, m in (("cut", "Indikasi pemotongan audio", CUT_M), ("splice", "Indikasi penyambungan audio", SPLICE_M)):
        if not any(j["type"] == t for j in joins):
            none(t, label, m, limit)
    bw = bandwidth(f)
    found.append(recompression(bw, meta))
    nc = [x for x in noise["findings"] if x["type"] == "noise_change"]
    found += [{**x, "label": "Indikasi perubahan noise"} for x in nc]
    if not nc:
        none("noise_change", "Indikasi perubahan noise", noise["method"], noise["limitations"])
    bg = [x for x in continuity["findings"] if x["type"] == "continuity_background"]
    found += [{**x, "type": "spectrum_change", "label": "Indikasi perubahan spektrum"} for x in bg]
    if not bg:
        none("spectrum_change", "Indikasi perubahan spektrum", "Perbandingan profil spektral latar", continuity["limitations"])
    found += metadata_consistency(meta)
    rl = "Musik, nada tunggu, notifikasi, dan bunyi mesin memang berulang. Pengulangan yang diubah kecepatan atau nadanya tidak terdeteksi."
    rm = "Sidik audio 32-bit per 16 ms, pencocokan lag, verifikasi bit error rate"
    for r in repeats:
        found.append(finding("repetition", "Indikasi audio berulang", r["first_start"], r["first_end"], rm, {"min_duration_s": 1.5, "max_bit_error_rate": 0.2}, r, rl))
    if not repeats:
        none("repetition", "Indikasi audio berulang", rm, rl)
    dm = "Belum tersedia: tidak ada model yang tervalidasi pada instalasi ini"
    for t, label in (("synthetic", "Indikasi audio sintetis"), ("deepfake", "Indikasi deepfake audio")):
        found.append(finding(t, label, None, None, dm, {}, {"available": False}, "Pemeriksaan ini tidak dijalankan. Diperlukan metode dan ahli tersendiri.", "expert"))
    return {"categories": CATEGORIES, "bandwidth": bw, "findings": found,
            "disclaimer": "Indikasi adalah penunjuk lokasi pemeriksaan manual, bukan kesimpulan bahwa rekaman asli atau palsu."}
