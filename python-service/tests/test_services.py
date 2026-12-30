import numpy as np
import pytest
import soundfile as sf
from pydantic import ValidationError

from app import ffmpeg
from schemas import requests as rq
from services import diarization, enhancement, extraction, transcription

from .conftest import SAMPLES

SR = 16000


def level(x, sr, f):
    p = np.abs(np.fft.rfft(x * np.hanning(len(x)))) ** 2
    return 10 * np.log10(p[np.abs(np.fft.rfftfreq(len(x), 1 / sr) - f) < 3].max() + 1e-12)


def enhance(evidence, job, x, **f):
    ev, name, p = evidence(x, SR)
    r = enhancement.run(job, p, [rq.Filter(**f)])
    y, _ = sf.read(p.parent / r["output"]["file"])
    return p, y, r


def tones(*fs, n=SR * 4):
    return sum(0.1 * np.sin(2 * np.pi * f * np.arange(n) / SR) for f in fs)


def test_filters_attenuate_only_target(evidence, job):
    x = tones(60, 1000, 6000)
    for f, gone, kept in (({"type": "high_pass", "frequency": 300}, 60, 1000), ({"type": "low_pass", "frequency": 3000}, 6000, 1000),
                          ({"type": "band_pass", "frequency": 300, "frequency_high": 3000}, 60, 1000), ({"type": "hum_removal", "frequency": 60}, 60, 1000)):
        _, y, r = enhance(evidence, job, x, **f)
        mid = slice(SR, 3 * SR)
        assert level(y[mid], SR, gone) < level(x[mid], SR, gone) - 20, f
        assert abs(level(y[mid], SR, kept) - level(x[mid], SR, kept)) < 1, f
        assert r["filters"][0]["type"] == f["type"]


def test_gain_eq_and_normalize(evidence, job):
    x = tones(1000)
    _, y, _ = enhance(evidence, job, x, type="volume", gain_db=6)
    assert np.abs(y).max() == pytest.approx(0.1995, abs=0.003)
    _, y, _ = enhance(evidence, job, x, type="equalizer", frequency=1000, gain_db=6)
    assert np.abs(y[SR:]).max() == pytest.approx(0.1995, abs=0.004)
    _, y, _ = enhance(evidence, job, x, type="normalize", target_db=-1)
    assert np.abs(y).max() == pytest.approx(0.891, abs=0.003)


def test_noise_reduction_lowers_noise_and_keeps_tone(evidence, job, room):
    x = room(6, SR, 0.02)
    x[SR * 2:SR * 4] += tones(1000, n=SR * 2)
    p, y, _ = enhance(evidence, job, x, type="noise_reduction", strength=0.5)
    assert 20 * np.log10(y[SR // 2:SR].std() / x[SR // 2:SR].std()) < -6
    s = slice(int(2.5 * SR), int(3.5 * SR))
    assert abs(level(y[s], SR, 1000) - level(x[s], SR, 1000)) < 1.5


def test_source_never_modified(evidence, job, room):
    ev, name, p = evidence(room(2, SR, 0.05), SR)
    before = p.read_bytes()
    r = enhancement.run(job, p, [rq.Filter(type="voice_enhancement")])
    assert p.read_bytes() == before and r["output"]["sha256"] != r["source"]["sha256"]


def test_filter_parameters_required():
    for bad in ({"type": "high_pass"}, {"type": "band_pass", "frequency": 500, "frequency_high": 100}, {"type": "volume"}, {"type": "reverb"}):
        with pytest.raises(ValidationError):
            rq.Filter(**bad)


def test_extract_segment_is_sample_accurate(evidence, job):
    x = np.linspace(-0.5, 0.5, SR * 5)
    ev, name, p = evidence(x, SR)
    r = extraction.run(job, p, rq.ExtractRequest(evidence_uuid=ev, file_name=name, task="segment", start=1.25, end=2.5))
    y, _ = sf.read(p.parent / r["output"]["file"])
    assert len(y) == SR * 1.25 and y[0] == pytest.approx(x[int(1.25 * SR)], abs=1e-3)


def test_chunk_plan_covers_everything_with_overlap():
    c = transcription.plan_chunks(5000, 1800, 5)
    assert c[0][0] == 0 and c[-1][1] == 5000
    assert all(b[0] == a[1] - 5 for a, b in zip(c, c[1:]))
    assert transcription.plan_chunks(1900, 1800, 5) == [(0.0, 1900)]


def test_merge_chunks_neither_loses_nor_duplicates_words():
    words = [{"start": i * 0.5, "end": i * 0.5 + 0.4, "word": f" k{i}", "probability": 0.9} for i in range(200)]
    chunks = transcription.plan_chunks(100, 40, 6)
    assert len(chunks) > 1
    res = []
    for a, b in chunks:
        inside = [w for w in words if w["start"] >= a and w["end"] <= b]
        res.append([{"start": g[0]["start"], "end": g[-1]["end"], "text": "", "words": g} for g in (inside[i:i + 7] for i in range(0, len(inside), 7))])
    out = [w["word"] for s in transcription.merge_chunks(chunks, res) for w in s["words"]]
    assert out == [w["word"] for w in words]


def test_non_speech_gaps_and_flags():
    assert transcription.non_speech_gaps([(4, 6), (5, 7), (8, 9)], 20) == [{"start": 0.0, "end": 4}, {"start": 9, "end": 20}]
    assert transcription.non_speech_gaps([], 10) == [{"start": 0.0, "end": 10}]
    assert transcription.flag_of(0.1, -0.3, 1.2) is None
    assert transcription.flag_of(0.1, -1.4, 1.2) == "unclear" and transcription.flag_of(0.9, -0.3, 1.2) == "noise"


def test_overlap_and_relabel():
    s = diarization.relabel([{"start": 0, "end": 2, "speaker": 7}, {"start": 1.5, "end": 3, "speaker": 0}, {"start": 3.5, "end": 4, "speaker": 7}])
    assert [x["speaker"] for x in s] == [1, 2, 1]
    assert diarization.overlaps(s) == [{"start": 1.5, "end": 2, "speakers": [1, 2]}]


def _speech(evidence, name):
    ev, _, p = evidence(copy=SAMPLES / name)
    w = p.parent / f"{ev}-speech.wav"
    ffmpeg.decode_wav(p, w, rate=SR, mono=True)
    return ev, w


@pytest.mark.model
@pytest.mark.skipif(not transcription.is_ready("base"), reason="Model Whisper base belum diunduh")
def test_real_transcription(evidence, job):
    ev, w = _speech(evidence, "rapat-jadwal.mp3")
    r = transcription.run(job, w, rq.TranscribeRequest(evidence_uuid=ev, file_name=w.name, model="base", language="id"))
    text = " ".join(s["text"] for s in r["segments"]).lower()
    assert "pagi" in text and r["segments"][0]["words"]
    ends = [s["end"] for s in r["segments"]]
    assert ends == sorted(ends) and ends[-1] <= r["duration"] + 0.5
    assert job.seen == sorted(job.seen) and r["real_time_factor"] > 0


@pytest.mark.model
@pytest.mark.skipif(not diarization.status()["models_ready"], reason="Model diarization belum diunduh")
def test_real_diarization_two_speakers(evidence, job):
    ev, w = _speech(evidence, "rapat-jadwal.mp3")
    r = diarization.run(job, w, rq.DiarizeRequest(evidence_uuid=ev, file_name=w.name, num_speakers=2))
    assert r["engine"] == "sherpa-onnx" and len(r["speakers"]) == 2 and "identitas" in r["limitations"]


def test_mfcc_fallback(evidence, job, settings, tmp_path, monkeypatch):
    monkeypatch.setattr(settings, "models_dir", tmp_path)
    ev, w = _speech(evidence, "rapat-jadwal.mp3")
    r = diarization.run(job, w, rq.DiarizeRequest(evidence_uuid=ev, file_name=w.name))
    assert r["engine"] == "mfcc-fallback" and r["segments"] and any("jauh lebih rendah" in n for n in r["notes"])
