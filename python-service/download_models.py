"""Unduh model AI ke python-service/models dan periksa hash model diarization.

Contoh: python download_models.py --whisper small
"""
import argparse
import hashlib
import os
import urllib.request

from app.config import get_settings
from services import transcription
from services.diarization import EMB, SEG

HF = "https://huggingface.co"
FILES = {
    SEG: (f"{HF}/csukuangfj/sherpa-onnx-pyannote-segmentation-3-0/resolve/9403a6902bb58e3d5ae8c7e77c3422de279db2e0/model.onnx", "220ad67ca923bef2fa91f2390c786097bf305bceb5e261d4af67b38e938e1079"),
    EMB: (f"{HF}/csukuangfj/speaker-embedding-models/resolve/7829dca2f727a909e19d85983779c16db91a8f98/wespeaker_en_voxceleb_resnet34_LM.onnx", "ce2c5db3fb2c438f1d58de35577c951bc27ea0d41ef74968de4a480a1a59e39b"),
}


def sha256(path) -> str:
    with open(path, "rb") as f:
        return hashlib.file_digest(f, "sha256").hexdigest()


def main() -> None:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--whisper", nargs="*", default=["small"], choices=list(transcription.MODELS), help="Model Whisper yang diunduh")
    p.add_argument("--skip-diarization", action="store_true")
    a = p.parse_args()
    folder = get_settings().models_dir
    folder.mkdir(parents=True, exist_ok=True)
    if not a.skip_diarization:
        for name, (url, digest) in FILES.items():
            dst = folder / name
            if dst.exists() and sha256(dst) == digest:
                print(f"[OK] {name} sudah ada")
                continue
            print(f"[..] Mengunduh {name}")
            tmp = dst.with_suffix(".part")
            urllib.request.urlretrieve(url, tmp)
            if (got := sha256(tmp)) != digest:
                tmp.unlink()
                raise SystemExit(f"[GAGAL] Hash {name} tidak cocok: {got}")
            os.replace(tmp, dst)
            print(f"[OK] {name}")
    for name in a.whisper:
        if transcription.is_ready(name):
            print(f"[OK] whisper-{name} sudah ada")
            continue
        print(f"[..] Mengunduh whisper-{name} (sekitar {transcription.MODELS[name]} MB)")
        transcription.download(name)
        print(f"[OK] whisper-{name}")


if __name__ == "__main__":
    main()
