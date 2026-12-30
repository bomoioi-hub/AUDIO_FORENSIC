"""Pemetaan identifier ke berkas. Pemanggil tidak pernah mengirim path."""
from pathlib import Path

from .config import get_settings
from .errors import ServiceError


def evidence_dir(evidence_uuid: str) -> Path:
    root = get_settings().work_root.resolve()
    folder = (root / evidence_uuid).resolve()
    if folder.parent != root or not folder.is_dir():
        raise ServiceError("evidence_not_found", "Salinan kerja barang bukti tidak ditemukan.", 404)
    return folder


def source_file(evidence_uuid: str, file_name: str) -> Path:
    folder = evidence_dir(evidence_uuid)
    path = (folder / file_name).resolve()
    if path.parent != folder or not path.is_file():
        raise ServiceError("file_not_found", "Berkas kerja tidak ditemukan.", 404)
    return path


def output_file(evidence_uuid: str, job_id: str, suffix: str) -> Path:
    """Nama keluaran datar: <job_id>-<akhiran>, tepat di dalam folder barang bukti."""
    return evidence_dir(evidence_uuid) / f"{job_id}-{suffix}"
