import hashlib
import time
import uuid

import numpy as np
import pytest
from fastapi.testclient import TestClient

from app import api
from app.errors import ServiceError
from app.jobs import JobManager
from main import app

from .conftest import TOKEN

client = TestClient(app)
H = {"X-Internal-Token": TOKEN}


def wait(job_id):
    for _ in range(600):
        j = client.get(f"/jobs/{job_id}", headers=H).json()
        if j["status"] in ("completed", "failed", "cancelled"):
            return j
        time.sleep(0.05)
    raise AssertionError("pekerjaan tidak selesai")


@pytest.mark.parametrize("method,path", [("get", "/health"), ("get", "/models"), ("get", "/system-info"), ("get", "/jobs/x"), ("post", "/audio/metadata"), ("post", "/audio/transcribe")])
def test_token_required_everywhere(method, path):
    assert getattr(client, method)(path).status_code == 401
    assert getattr(client, method)(path, headers={"X-Internal-Token": "salah"}).status_code == 401


def test_unset_token_refuses(settings):
    settings.internal_token = ""
    assert client.get("/health", headers={"X-Internal-Token": ""}).status_code == 503


def test_info_endpoints():
    assert client.get("/health", headers=H).json()["status"] == "ok"
    assert client.get("/models", headers=H).json()["deepfake"]["available"] is False
    assert client.get("/system-info", headers=H).json()["cpu_count"] >= 1
    assert client.get("/docs").status_code == 404


@pytest.mark.parametrize("name", ["../../etc/passwd", "a.wav", "..\\x.wav", str(uuid.uuid4()) + "/../x.wav"])
def test_paths_rejected(evidence, name):
    ev, _, _ = evidence(np.zeros(100))
    assert client.post("/audio/metadata", headers=H, json={"evidence_uuid": ev, "file_name": name}).status_code == 422


def test_unknown_evidence_and_file(evidence):
    ev, name, _ = evidence(np.zeros(100))
    assert client.post("/audio/metadata", headers=H, json={"evidence_uuid": str(uuid.uuid4()), "file_name": name}).status_code == 404
    assert client.post("/audio/metadata", headers=H, json={"evidence_uuid": ev, "file_name": f"{uuid.uuid4()}.wav"}).status_code == 404


def test_metadata_and_hash(evidence, room):
    ev, name, p = evidence(room(1))
    ref = {"evidence_uuid": ev, "file_name": name}
    m = client.post("/audio/metadata", headers=H, json=ref).json()
    assert m["codec"] == "pcm_s16le" and m["sample_rate"] == 44100 and str(p.parent) not in str(m)
    h = hashlib.sha256(p.read_bytes()).hexdigest()
    assert client.post("/audio/verify-hash", headers=H, json={**ref, "sha256": h}).json()["match"] is True
    assert client.post("/audio/verify-hash", headers=H, json={**ref, "sha256": "0" * 64}).json()["match"] is False


def test_async_analysis_job(evidence, room):
    ev, name, p = evidence(room(2))
    before = p.read_bytes()
    r = client.post("/audio/analyze", headers=H, json={"evidence_uuid": ev, "file_name": name})
    assert r.status_code == 202
    j = wait(r.json()["job_id"])
    assert j["status"] == "completed", j
    assert set(j["result"]) >= {"waveform", "spectrogram", "noise", "clipping", "silence", "continuity", "manipulation"}
    assert p.read_bytes() == before


def test_spectrogram_region(evidence, room):
    ev, name, p = evidence(room(3))
    r = client.post("/audio/analyze", headers=H, json={"evidence_uuid": ev, "file_name": name, "task": "spectrogram", "options": {"start": 1, "end": 2, "fmax": 4000, "n_fft": 1024}})
    s = wait(r.json()["job_id"])["result"]["spectrogram"]
    assert s["start"] == 1 and s["end"] == 2 and s["parameters"]["fmax"] == 4000 and (p.parent / s["files"]["mel"]).exists()


def test_corrupt_audio_fails_cleanly(evidence):
    ev, name, p = evidence(np.zeros(100))
    p.write_bytes(b"bukan audio" * 100)
    j = wait(client.post("/audio/analyze", headers=H, json={"evidence_uuid": ev, "file_name": name}).json()["job_id"])
    assert j["status"] == "failed" and j["error"]["retryable"] is False
    assert client.get("/health", headers=H).status_code == 200


def test_cancel_and_error_isolation():
    m = JobManager(1)

    def slow(job):
        while True:
            job.update(0.1)
            time.sleep(0.01)

    def boom(job):
        raise RuntimeError("rahasia internal")

    def nope(job):
        raise ServiceError("x", "pesan aman")

    a, b, c, d = m.submit("t", "e", slow), m.submit("t", "e", boom), m.submit("t", "e", nope), m.submit("t", "e", lambda j: 5)
    a.request_cancel()
    for _ in range(200):
        if d.finished_at:
            break
        time.sleep(0.02)
    assert [j.status for j in (a, b, c, d)] == ["cancelled", "failed", "failed", "completed"]
    assert "rahasia" not in str(b.to_dict()) and b.error["retryable"] and c.error["message"] == "pesan aman" and d.result == 5


def test_job_timeout(settings, monkeypatch):
    monkeypatch.setattr(settings, "job_timeout", 0)
    m = JobManager(1)

    def fn(job):
        time.sleep(0.02)
        job.update(0.5)

    j = m.submit("t", "e", fn)
    for _ in range(100):
        if j.finished_at:
            break
        time.sleep(0.02)
    assert j.status == "failed" and j.error["code"] == "timeout"


def test_api_manager_is_shared():
    assert isinstance(api.manager, JobManager)
