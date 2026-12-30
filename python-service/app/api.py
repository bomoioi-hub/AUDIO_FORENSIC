import hashlib
import os
import platform
import shutil

from fastapi import APIRouter, Depends

from analyzers import full_analysis, metadata, spectrogram
from schemas import requests as rq
from services import diarization, enhancement, extraction, transcription

from . import ffmpeg, storage
from .config import get_settings
from .jobs import JobManager
from .security import require_token

VERSION = "1.0.0"
router = APIRouter(dependencies=[Depends(require_token)])
manager = JobManager(get_settings().max_workers)


def _accept(kind: str, ref: rq.AudioRef, fn):
    src = storage.source_file(ref.evidence_uuid, ref.file_name)  # gagal cepat sebelum masuk antrean
    job = manager.submit(kind, ref.evidence_uuid, lambda j: fn(j, src))
    return {"job_id": job.id, "status": job.status}


@router.get("/health")
def health():
    s = get_settings()
    ff, fp = ffmpeg.version(s.ffmpeg_path), ffmpeg.version(s.ffprobe_path)
    s.work_root.mkdir(parents=True, exist_ok=True)
    return {
        "status": "ok" if ff and fp and s.work_root.is_dir() else "degraded", "version": VERSION,
        "ffmpeg": ff, "ffprobe": fp, "work_root_ready": s.work_root.is_dir(),
        "diarization": diarization.status(), "deepfake_model": None, "jobs": manager.counts(),
    }


@router.get("/models")
def models():
    return {"transcription": transcription.list_models(), "diarization": diarization.status(),
            "deepfake": {"available": False, "reason": "Belum ada model deteksi suara sintetis yang tervalidasi pada instalasi ini."}}


@router.get("/system-info")
def system_info():
    s = get_settings()
    s.models_dir.mkdir(parents=True, exist_ok=True)
    disk = shutil.disk_usage(s.models_dir)
    return {"python": platform.python_version(), "platform": platform.platform(), "cpu_count": os.cpu_count(),
            "gpu": transcription.gpu_info(), "disk_free": disk.free, "libraries": metadata.library_versions(),
            "max_workers": s.max_workers, "job_timeout": s.job_timeout}


@router.post("/audio/metadata")
def audio_metadata(ref: rq.AudioRef):
    return metadata.extract(storage.source_file(ref.evidence_uuid, ref.file_name))


@router.post("/audio/verify-hash")
def verify_hash(req: rq.HashRequest):
    h256, h512 = hashlib.sha256(), hashlib.sha512()
    with storage.source_file(req.evidence_uuid, req.file_name).open("rb") as f:
        while block := f.read(1 << 20):
            h256.update(block)
            h512.update(block)
    ok = h256.hexdigest() == req.sha256 and (req.sha512 is None or h512.hexdigest() == req.sha512)
    return {"match": ok, "sha256": h256.hexdigest(), "sha512": h512.hexdigest()}


@router.post("/audio/extract", status_code=202)
def extract(req: rq.ExtractRequest):
    return _accept("extract", req, lambda j, src: extraction.run(j, src, req))


@router.post("/audio/analyze", status_code=202)
def analyze(req: rq.AnalyzeRequest):
    if req.task == "spectrogram":
        return _accept("spectrogram", req, lambda j, src: spectrogram.render(j, src, req.options))
    return _accept("analyze", req, lambda j, src: full_analysis.run(j, src, req.options))


@router.post("/audio/transcribe", status_code=202)
def transcribe(req: rq.TranscribeRequest):
    return _accept("transcribe", req, lambda j, src: transcription.run(j, src, req))


@router.post("/audio/diarize", status_code=202)
def diarize(req: rq.DiarizeRequest):
    return _accept("diarize", req, lambda j, src: diarization.run(j, src, req))


@router.post("/audio/enhance", status_code=202)
def enhance(req: rq.EnhanceRequest):
    return _accept("enhance", req, lambda j, src: enhancement.run(j, src, req.filters))


@router.get("/jobs/{job_id}")
def job_status(job_id: str):
    return manager.get(job_id).to_dict()


@router.post("/jobs/{job_id}/cancel")
def job_cancel(job_id: str):
    job = manager.get(job_id)
    job.request_cancel()
    return {"job_id": job.id, "status": job.status, "cancel_requested": True}
