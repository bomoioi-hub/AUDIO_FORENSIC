"""Pemisahan pembicara. Utama: sherpa-onnx (segmentasi pyannote 3.0 + embedding WeSpeaker). Cadangan: klaster MFCC."""
import os
import time
from pathlib import Path

import numpy as np
import soundfile as sf

from analyzers import metadata
from app.config import get_settings

SEG, EMB = "diarization-segmentation.onnx", "diarization-embedding.onnx"
SR = 16000
LIMIT = "Label Speaker 1, 2, dan seterusnya hanya mengelompokkan suara yang mirip. Hasil ini tidak membuktikan identitas pemilik suara."


def status() -> dict:
    d = get_settings().models_dir
    ready = (d / SEG).is_file() and (d / EMB).is_file()
    return {"available": True, "engine": "sherpa-onnx" if ready else "mfcc-fallback", "models_ready": ready,
            "models": [{"name": "pyannote segmentation-3.0 (ONNX)", "license": "MIT"}, {"name": "WeSpeaker ResNet34-LM VoxCeleb", "license": "CC-BY-4.0"}],
            "note": None if ready else "Model ONNX belum diunduh. Metode cadangan MFCC dipakai dan ketelitiannya jauh lebih rendah."}


def _threads(mode: str) -> int:
    return 1 if mode == "low_memory" else max(1, (os.cpu_count() or 2) - (0 if mode == "high_performance" else 1))


def with_sherpa(job, x: np.ndarray, req) -> list[dict]:
    import sherpa_onnx as so
    d, n = get_settings().models_dir, _threads(req.mode)
    cfg = so.OfflineSpeakerDiarizationConfig(
        segmentation=so.OfflineSpeakerSegmentationModelConfig(pyannote=so.OfflineSpeakerSegmentationPyannoteModelConfig(model=str(d / SEG)), num_threads=n),
        embedding=so.SpeakerEmbeddingExtractorConfig(model=str(d / EMB), num_threads=n),
        clustering=so.FastClusteringConfig(num_clusters=req.num_speakers or -1, threshold=req.threshold),
        min_duration_on=0.3, min_duration_off=0.5)
    sd = so.OfflineSpeakerDiarization(cfg)

    def progress(done: int, total: int) -> int:
        job.progress = round(0.98 * done / max(1, total), 4)  # pengecualian tidak boleh menembus kode native
        return 0

    out = sd.process(x, callback=progress).sort_by_start_time()
    job.update()
    return [{"start": round(s.start, 3), "end": round(s.end, 3), "speaker": int(s.speaker)} for s in out]


def with_mfcc(job, x: np.ndarray, req) -> list[dict]:
    """Cadangan sederhana: statistik MFCC per jendela 1,5 detik pada bagian bersuara, klaster aglomeratif."""
    import librosa
    from scipy.cluster.hierarchy import fcluster, linkage

    from .transcription import speech_regions
    wins = [(a + i * 0.75, min(b, a + i * 0.75 + 1.5)) for a, b in speech_regions(x, 0) for i in range(max(1, int(np.ceil((b - a - 0.75) / 0.75))))]
    wins = [w for w in wins if w[1] - w[0] >= 0.4][:6000]
    if not wins:
        return []
    feats = []
    for i, (a, b) in enumerate(wins):
        m = librosa.feature.mfcc(y=x[int(a * SR):int(b * SR)], sr=SR, n_mfcc=20, n_fft=512, hop_length=160)[1:]
        feats.append(np.concatenate([m.mean(axis=1), m.std(axis=1)]))
        if i % 50 == 0:
            job.update(0.9 * i / len(wins))
    v = np.array(feats)
    v = (v - v.mean(axis=0)) / (v.std(axis=0) + 1e-6)
    lab = np.ones(len(v), int) if len(v) < 2 else fcluster(linkage(v, "ward"), req.num_speakers or 2, "maxclust")
    out: list[dict] = []
    for (a, b), k in zip(wins, lab):
        if out and out[-1]["speaker"] == int(k) and a - out[-1]["end"] < 0.3:
            out[-1]["end"] = round(b, 3)
        else:
            if out and a < out[-1]["end"]:
                a = out[-1]["end"]
            if b - a > 0.05:
                out.append({"start": round(a, 3), "end": round(b, 3), "speaker": int(k)})
    return out


def relabel(segs: list[dict]) -> list[dict]:
    """Penomoran menurut urutan kemunculan: Speaker 1 adalah suara yang terdengar pertama."""
    order: dict[int, int] = {}
    for s in segs:
        s["speaker"] = order.setdefault(s["speaker"], len(order) + 1)
    return segs


def overlaps(segs: list[dict], min_s: float = 0.1) -> list[dict]:
    out = []
    for i, a in enumerate(segs):
        for b in segs[i + 1:]:
            if b["start"] >= a["end"]:
                break
            e = min(a["end"], b["end"])
            if a["speaker"] != b["speaker"] and e - b["start"] >= min_s:
                out.append({"start": b["start"], "end": round(e, 3), "speakers": sorted({a["speaker"], b["speaker"]})})
    return out


def run(job, src: Path, req) -> dict:
    t0 = time.time()
    job.update(None, "Memisahkan pembicara")
    x, _ = sf.read(str(src), dtype="float32")
    st = status()
    segs = relabel(sorted((with_sherpa if st["models_ready"] else with_mfcc)(job, x, req), key=lambda s: s["start"]))
    dur = len(x) / SR
    speakers = []
    for k in sorted({s["speaker"] for s in segs}):
        mine = [s for s in segs if s["speaker"] == k]
        tot = sum(s["end"] - s["start"] for s in mine)
        speakers.append({"speaker": k, "duration": round(tot, 3), "segments": len(mine), "percentage": round(100 * tot / dur, 2) if dur else 0})
    notes = [st["note"]] if st["note"] else []
    if not st["models_ready"] and req.num_speakers is None:
        notes.append("Metode cadangan tidak dapat memperkirakan jumlah pembicara sehingga mengasumsikan dua.")
    return {"engine": st["engine"], "segments": segs, "speakers": speakers, "overlaps": overlaps(segs), "limitations": LIMIT, "notes": notes,
            "parameters": {"num_speakers": req.num_speakers or "auto", "threshold": req.threshold, "mode": req.mode},
            "processing_seconds": round(time.time() - t0, 2), "versions": metadata.library_versions()}
