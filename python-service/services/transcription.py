"""Transkripsi dengan faster-whisper. Skor yang disimpan adalah keluaran model apa adanya, bukan tingkat kebenaran."""
import gc
import logging
import threading
import time
from pathlib import Path

import numpy as np
import soundfile as sf

from analyzers import metadata
from app.config import get_settings
from app.errors import ServiceError

log = logging.getLogger("afai.whisper")
MODELS = {"tiny": 75, "base": 145, "small": 484, "medium": 1530, "large-v3": 3090, "large-v3-turbo": 1620}  # MB
MODES = {"low_memory": {"beam_size": 1, "threads": 2}, "balanced": {"beam_size": 5, "threads": 0}, "high_performance": {"beam_size": 5, "threads": 0}}
SR = 16000
_cache: dict[tuple, object] = {}
_lock = threading.Lock()


def gpu_info() -> dict:
    try:
        import ctranslate2
        n = ctranslate2.get_cuda_device_count()
        return {"available": n > 0, "count": n}
    except Exception as e:  # noqa: BLE001
        return {"available": False, "count": 0, "reason": type(e).__name__}


def _local_dir(name: str) -> Path:
    return get_settings().models_dir / f"whisper-{name}"


def is_ready(name: str) -> bool:
    return (_local_dir(name) / "model.bin").is_file()


def list_models() -> list[dict]:
    return [{"name": n, "size_mb": mb, "downloaded": is_ready(n), "engine": "faster-whisper", "license": "MIT"} for n, mb in MODELS.items()]


def download(name: str) -> Path:
    from faster_whisper import download_model
    return Path(download_model(name, output_dir=str(_local_dir(name))))


def load(name: str, device: str, mode: str):
    from faster_whisper import WhisperModel
    if device == "auto":
        device = "cuda" if gpu_info()["available"] else "cpu"
    elif device == "cuda" and not gpu_info()["available"]:
        raise ServiceError("cuda_unavailable", "GPU CUDA tidak tersedia. Pilih CPU atau Otomatis.")
    compute = "int8" if device == "cpu" else ("int8_float16" if mode == "low_memory" else "float16")
    key = (name, device, compute)
    with _lock:
        if key in _cache:
            return _cache[key], device, compute
        if not is_ready(name):
            if not get_settings().allow_model_download:
                raise ServiceError("model_missing", f"Model {name} belum diunduh. Jalankan scripts/download_models.py.")
            try:
                download(name)
            except Exception as e:  # noqa: BLE001
                log.warning("unduh model gagal: %s", e)
                raise ServiceError("model_download_failed", f"Model {name} belum ada dan gagal diunduh. Periksa koneksi internet.") from e
        _cache.clear()  # hanya satu model di memori
        gc.collect()
        _cache[key] = WhisperModel(str(_local_dir(name)), device=device, compute_type=compute, cpu_threads=MODES[mode]["threads"], local_files_only=True)
        return _cache[key], device, compute


def plan_chunks(duration: float, chunk: float, overlap: float) -> list[tuple[float, float]]:
    """Potongan [awal, akhir] yang saling tumpang tindih agar konteks di batas tidak hilang."""
    if duration <= chunk * 1.25:
        return [(0.0, duration)]
    out, start = [], 0.0
    while True:
        end = min(duration, start + chunk)
        if duration - end < chunk * 0.25:
            end = duration
        out.append((start, end))
        if end >= duration:
            return out
        start = end - overlap


def merge_chunks(chunks: list[tuple[float, float]], results: list[list[dict]]) -> list[dict]:
    """Batas efektif adalah tengah zona tumpang tindih; kata dipilih menurut titik tengahnya sehingga tidak ganda."""
    merged: list[dict] = []
    for i, segs in enumerate(results):
        lo = (chunks[i][0] + chunks[i - 1][1]) / 2 if i else -1.0
        hi = (chunks[i + 1][0] + chunks[i][1]) / 2 if i + 1 < len(chunks) else float("inf")
        for s in segs:
            if s["words"]:
                keep = [w for w in s["words"] if lo <= (w["start"] + w["end"]) / 2 < hi]
                if not keep:
                    continue
                if len(keep) < len(s["words"]):
                    s = {**s, "words": keep, "text": "".join(w["word"] for w in keep).strip(), "start": keep[0]["start"], "end": keep[-1]["end"]}
            elif not lo <= (s["start"] + s["end"]) / 2 < hi:
                continue
            merged.append(s)
    return merged


def speech_regions(x: np.ndarray, offset: float) -> list[tuple[float, float]]:
    from faster_whisper.vad import VadOptions, get_speech_timestamps
    ts = get_speech_timestamps(x, VadOptions(min_silence_duration_ms=500))
    return [(offset + t["start"] / SR, offset + t["end"] / SR) for t in ts]


def non_speech_gaps(speech: list[tuple[float, float]], duration: float, min_gap: float = 3.0) -> list[dict]:
    merged: list[list[float]] = []
    for a, b in sorted(speech):
        if merged and a <= merged[-1][1]:
            merged[-1][1] = max(merged[-1][1], b)
        else:
            merged.append([a, b])
    out, t = [], 0.0
    for a, b in merged + [[duration, duration]]:
        if a - t >= min_gap:
            out.append({"start": round(t, 3), "end": round(a, 3)})
        t = max(t, b)
    return out


def flag_of(no_speech: float, logprob: float, compression: float) -> str | None:
    """Ambang mengikuti nilai bawaan Whisper untuk mendeteksi segmen yang gagal."""
    if compression > 2.4 or logprob < -1.0:
        return "unclear"
    if no_speech > 0.6:
        return "noise"
    return None


def run(job, src: Path, req) -> dict:
    t0 = time.time()
    job.update(0.0, f"Memuat model {req.model}")
    info = sf.info(str(src))
    if info.samplerate != SR or info.channels != 1:
        raise ServiceError("wrong_format", "Transkripsi memerlukan WAV kerja mono 16 kHz.")
    model, device, compute = load(req.model, req.device, req.mode)
    beam = MODES[req.mode]["beam_size"]
    chunk = min(req.chunk_seconds, 600) if req.mode == "low_memory" else req.chunk_seconds
    chunks = plan_chunks(info.duration, chunk, min(req.overlap_seconds, chunk / 4))
    language, lang_prob, results, speech = req.language, None, [], []
    for a, b in chunks:
        with sf.SoundFile(str(src)) as f:
            f.seek(int(a * SR))
            x = f.read(int((b - a) * SR), dtype="float32")
        speech += speech_regions(x, a)
        segs, meta = model.transcribe(x, language=language, beam_size=beam, word_timestamps=True, vad_filter=True,
                                      vad_parameters={"min_silence_duration_ms": 500}, condition_on_previous_text=False)
        if language is None:
            language, lang_prob = meta.language, round(float(meta.language_probability), 4)
        rows = []
        for s in segs:  # generator: progres di bawah adalah posisi audio yang benar-benar sudah selesai
            words = [{"start": round(a + w.start, 3), "end": round(a + w.end, 3), "word": w.word, "probability": round(float(w.probability), 4)} for w in (s.words or [])]
            rows.append({"start": round(a + s.start, 3), "end": round(a + s.end, 3), "text": s.text.strip(), "words": words,
                         "avg_logprob": round(float(s.avg_logprob), 4), "no_speech_prob": round(float(s.no_speech_prob), 4),
                         "compression_ratio": round(float(s.compression_ratio), 3),
                         "flag": flag_of(s.no_speech_prob, s.avg_logprob, s.compression_ratio)})
            job.update(min(0.99, (a + s.end) / info.duration), "Mentranskripsi audio")
        results.append(rows)
        job.update(min(0.99, b / info.duration), "Mentranskripsi audio")
    segments = [s for s in merge_chunks(chunks, results) if s["text"]]
    elapsed = time.time() - t0
    if req.mode == "low_memory":
        with _lock:
            _cache.clear()
        gc.collect()
    return {"language": language, "language_probability": lang_prob, "duration": round(info.duration, 3), "segments": segments,
            "non_speech": non_speech_gaps(speech, info.duration), "processing_seconds": round(elapsed, 2),
            "real_time_factor": round(elapsed / info.duration, 4) if info.duration else None,
            "engine": "faster-whisper", "model": req.model, "device": device,
            "parameters": {"beam_size": beam, "compute_type": compute, "mode": req.mode, "language": req.language or "auto", "vad": "silero",
                           "chunks": len(chunks), "chunk_seconds": chunk, "overlap_seconds": req.overlap_seconds},
            "score_note": "avg_logprob dan probabilitas kata adalah keluaran model, belum dikalibrasi, dan bukan persentase kebenaran.",
            "versions": metadata.library_versions()}
