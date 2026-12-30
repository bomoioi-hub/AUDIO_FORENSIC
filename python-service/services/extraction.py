import hashlib
from pathlib import Path

import soundfile as sf

from analyzers import metadata
from app import ffmpeg, storage
from app.errors import ServiceError


def describe(path: Path) -> dict:
    h = hashlib.sha256()
    with path.open("rb") as f:
        while b := f.read(1 << 20):
            h.update(b)
    info = sf.info(str(path))
    return {"file": path.name, "sha256": h.hexdigest(), "size": path.stat().st_size, "duration": round(info.duration, 4),
            "sample_rate": info.samplerate, "channels": info.channels}


def run(job, src: Path, req) -> dict:
    uuid = src.parent.name
    if req.task == "segment":
        dst = ffmpeg.decode_wav(src, storage.output_file(uuid, job.id, "segment.wav"), start=req.start, end=req.end)
        out = describe(dst)
        if out["duration"] <= 0:
            dst.unlink(missing_ok=True)
            raise ServiceError("empty_segment", "Rentang waktu berada di luar durasi audio.")
        return {"output": out, "parameters": {"start": req.start, "end": req.end, "codec": "pcm_s16le"}, "versions": metadata.library_versions()}
    out = ffmpeg.decode_wav(src, storage.output_file(uuid, job.id, "speech16k.wav"), rate=16000, mono=True)
    return {"output": describe(out), "parameters": {"sample_rate": 16000, "channels": 1, "codec": "pcm_s16le"}, "versions": metadata.library_versions()}
