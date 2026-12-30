"""Antrean pekerjaan di dalam proses: progres nyata, pembatalan, dan batas waktu kooperatif."""
import logging
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor
from typing import Any, Callable

from .config import get_settings
from .errors import JobCancelled, JobTimeout, ServiceError

log = logging.getLogger("afai.jobs")


class Job:
    def __init__(self, kind: str, evidence_uuid: str):
        self.id = str(uuid.uuid4())
        self.kind, self.evidence_uuid = kind, evidence_uuid
        self.status = "queued"
        self.progress: float | None = None  # None: tahap ini tidak dapat mengukur persentase
        self.message = "Menunggu giliran"
        self.result: Any = None
        self.error: dict | None = None
        self.created_at = time.time()
        self.started_at: float | None = None
        self.finished_at: float | None = None
        self._cancel = threading.Event()

    def update(self, progress: float | None = None, message: str | None = None) -> None:
        """Dipanggil oleh proses di titik aman; sekaligus titik pembatalan dan batas waktu."""
        if self._cancel.is_set():
            raise JobCancelled()
        if self.started_at and time.time() - self.started_at > get_settings().job_timeout:
            raise JobTimeout()
        if progress is not None:
            self.progress = round(max(0.0, min(1.0, float(progress))), 4)
        if message:
            self.message = message

    def request_cancel(self) -> None:
        self._cancel.set()

    def to_dict(self) -> dict:
        return {
            "job_id": self.id, "kind": self.kind, "status": self.status, "progress": self.progress,
            "message": self.message, "result": self.result, "error": self.error,
            "created_at": self.created_at, "started_at": self.started_at, "finished_at": self.finished_at,
            "elapsed": round((self.finished_at or time.time()) - self.started_at, 3) if self.started_at else None,
        }


class JobManager:
    def __init__(self, workers: int):
        self._pool = ThreadPoolExecutor(max_workers=max(1, workers), thread_name_prefix="afai")
        self._jobs: dict[str, Job] = {}
        self._lock = threading.Lock()

    def submit(self, kind: str, evidence_uuid: str, fn: Callable[[Job], Any]) -> Job:
        job = Job(kind, evidence_uuid)
        with self._lock:
            limit = time.time() - get_settings().job_ttl
            for old in [j.id for j in self._jobs.values() if j.finished_at and j.finished_at < limit]:
                del self._jobs[old]
            self._jobs[job.id] = job
        self._pool.submit(self._run, job, fn)
        return job

    def _run(self, job: Job, fn: Callable[[Job], Any]) -> None:
        job.started_at = time.time()
        try:
            job.update()
            job.status, job.message = "running", "Sedang diproses"
            result = fn(job)
            job.result, job.progress, job.message, job.status = result, 1.0, "Selesai", "completed"
        except JobCancelled:
            job.status, job.message = "cancelled", "Dibatalkan"
        except JobTimeout:
            job.status, job.message = "failed", "Melewati batas waktu"
            job.error = {"code": "timeout", "message": "Pekerjaan melewati batas waktu.", "retryable": False}
        except ServiceError as e:
            job.status, job.message = "failed", e.message
            job.error = {"code": e.code, "message": e.message, "retryable": e.status >= 500}
        except MemoryError:
            job.status, job.message = "failed", "Memori tidak cukup"
            job.error = {"code": "out_of_memory", "message": "Memori tidak cukup. Gunakan Low Memory Mode atau model yang lebih kecil.", "retryable": False}
        except Exception as e:  # noqa: BLE001 - satu pekerjaan gagal tidak boleh menjatuhkan layanan
            log.exception("job %s (%s) gagal", job.id, job.kind)
            job.status, job.message = "failed", "Kesalahan internal"
            job.error = {"code": "internal_error", "message": f"Kesalahan internal: {type(e).__name__}", "retryable": True}
        finally:
            job.finished_at = time.time()
            log.info("job %s kind=%s status=%s", job.id, job.kind, job.status)

    def get(self, job_id: str) -> Job:
        job = self._jobs.get(job_id)
        if not job:
            raise ServiceError("job_not_found", "Pekerjaan tidak ditemukan.", 404)
        return job

    def counts(self) -> dict:
        out: dict[str, int] = {}
        for j in list(self._jobs.values()):
            out[j.status] = out.get(j.status, 0) + 1
        return out
