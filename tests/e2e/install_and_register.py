"""Uji ujung ke ujung lewat HTTP: panduan instalasi, registrasi MP3, pemrosesan AI, sampai hasil terbaca.

python tests/e2e/install_and_register.py http://localhost/AUDIO_FORENSIC --db-password ""
Hanya untuk instalasi baru yang kosong. Akun yang dibuat bersifat sementara dengan kata sandi acak.
"""
import argparse
import html
import re
import secrets
import sys
import time
from pathlib import Path

import httpx

p = argparse.ArgumentParser(description=__doc__)
p.add_argument("base")
p.add_argument("--db-host", default="127.0.0.1")
p.add_argument("--db-name", default="audio_forensic_ai")
p.add_argument("--db-user", default="root")
p.add_argument("--db-password", default="")
p.add_argument("--timeout", type=int, default=600)
a = p.parse_args()
base = a.base.rstrip("/")
c = httpx.Client(follow_redirects=True, timeout=120, trust_env=False)
sample = Path(__file__).parents[2] / "sample-data" / "wawancara.mp3"


def text(r):
    body = re.sub(r"(?s)<(script|style).*?</\1>", " ", r.text)
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", body)))


def fields(r):
    out = {}
    for tag in re.findall(r"<input[^>]*>", r.text):
        at = dict(re.findall(r'(\w+)="([^"]*)"', tag))
        if at.get("name") and at.get("type") not in ("checkbox", "file"):
            out[at["name"]] = html.unescape(at.get("value", ""))
    for name, body in re.findall(r'(?s)<select[^>]*name="(\w+)"[^>]*>(.*?)</select>', r.text):
        m = re.search(r'value="([^"]*)" selected', body) or re.search(r'value="([^"]*)"', body)
        out[name] = m.group(1) if m else ""
    return out


def need(ok, what, r=None):
    print(("[OK]    " if ok else "[GAGAL] ") + what, flush=True)
    if not ok:
        if r is not None:
            print(r.status_code, r.url, text(r)[:1500])
        sys.exit(1)


r = c.get(base + "/")
need(str(r.url).rstrip("/").endswith("/install"), "instalasi baru membuka panduan instalasi", r)
password = "Uji-" + secrets.token_urlsafe(12) + "7"
extra = {4: {"host": a.db_host, "database": a.db_name, "username": a.db_user, "password": a.db_password}, 8: {"name": "Lab Uji Otomatis"},
         9: {"name": "Admin Uji", "email": "admin@uji.test", "password": password, "password_confirmation": password}}
for step in range(1, 11):
    r = c.post(f"{base}/install/{step}", data=fields(r) | extra.get(step, {}))
    want = f"/install/{step + 1}" if step < 10 else "/login"
    need(r.status_code == 200 and str(r.url).endswith(want), f"langkah instalasi {step}", r)
need(c.get(base + "/install").status_code == 404, "installer terkunci setelah selesai")
for path in (".env", "storage/logs/laravel.log", "python-service/.env", "composer.json"):
    need(c.get(f"{base}/{path}").status_code in (403, 404), f"{path} tidak dapat dibuka dari browser")

files = {"audio[]": (sample.name, sample.read_bytes(), "audio/mpeg")}
form = {"full_name": "Pemohon Uji", "institution": "Institusi Uji", "examination_type": "lengkap", "consent_hak_rekaman": "1", "consent_batasan_ai": "1", "consent_privasi": "1"}
api = httpx.Client(timeout=120, trust_env=False, headers={"Accept": "application/json"})
need(api.post(base + "/api/v1/registrations", data=form).status_code == 422, "registrasi tanpa audio ditolak")
r = api.post(base + "/api/v1/registrations", data=form, files=files)
need(r.status_code == 201, "registrasi MP3 diterima", r)
reg = r.json()
until = time.time() + a.timeout
state = None
while time.time() < until:
    s = api.post(base + "/api/v1/status", data={"registration_number": reg["registration_number"], "access_code": reg["access_code"]}).json()
    job = s["evidences"][0]["processing"]
    if job != state:
        state = job
        print("       ", job, flush=True)
    if job and job["status"] in ("completed", "failed", "cancelled"):
        break
    time.sleep(3)
need(bool(state) and state["status"] == "completed", "seluruh tahap AI selesai")
r = c.post(base + "/login", data=fields(c.get(base + "/login")) | {"email": "admin@uji.test", "password": password})
need("/dasbor" in str(r.url), "Super Admin dapat masuk", r)
r = c.get(base + "/barang-bukti")
ev = re.search(r'href="([^"]*/pemeriksaan/[0-9a-f-]{36})"', r.text)
need(bool(ev), "barang bukti terdaftar", r)
r = c.get(ev.group(1))
need(r.status_code == 200 and reg["evidences"][0]["sha256"] in r.text, "halaman pemeriksaan menampilkan hash saat penerimaan", r)
r = c.get(ev.group(1) + "/ekspor/transkripsi-txt")
need(r.status_code == 200 and "Speaker" in r.text, "transkripsi dengan pembicara dapat diekspor", r)
print(r.text[:600])
r = c.get(ev.group(1) + "/ekspor/transkripsi-pdf")
need(r.content[:5] == b"%PDF-", "PDF transkripsi dibuat")
r = c.post(base + "/cadangan", data=fields(c.get(base + "/cadangan")))
need("selesai" in text(r) and "Cadangan gagal" not in text(r), "cadangan dibuat", r)
print("SELURUH UJI UJUNG KE UJUNG BERHASIL")
