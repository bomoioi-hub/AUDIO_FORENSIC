import sys
import uuid
from pathlib import Path

import numpy as np
import pytest
import soundfile as sf

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))

from app.config import get_settings  # noqa: E402

TOKEN = "t" * 40
SAMPLES = ROOT.parent / "sample-data"


@pytest.fixture(autouse=True)
def settings(tmp_path):
    s = get_settings()
    s.work_root, s.internal_token = tmp_path / "work", TOKEN
    s.work_root.mkdir()
    return s


class FakeJob:
    def __init__(self):
        self.id, self.progress, self.seen = str(uuid.uuid4()), None, []

    def update(self, progress=None, message=None):
        if progress is not None:
            self.seen.append(progress)


@pytest.fixture
def job():
    return FakeJob()


@pytest.fixture
def evidence(settings):
    """Letakkan audio sebagai salinan kerja; kembalikan (uuid barang bukti, nama berkas, path)."""

    def make(x=None, sr=44100, copy=None):
        ev, name = str(uuid.uuid4()), str(uuid.uuid4())
        folder = settings.work_root / ev
        folder.mkdir()
        if copy is not None:
            p = folder / f"{name}{Path(copy).suffix}"
            p.write_bytes(Path(copy).read_bytes())
        else:
            p = folder / f"{name}.wav"
            sf.write(p, x, sr, subtype="PCM_16")
        return ev, p.name, p

    return make


@pytest.fixture
def room():
    def make(seconds, sr=44100, level=0.005, seed=0):
        return level * np.random.default_rng(seed).standard_normal(int(seconds * sr))

    return make
