import numpy as np
import pytest
from scipy import signal

from analyzers import clipping, continuity, features, full_analysis, manipulation, noise, repetition, silence
from schemas.requests import AnalyzeOptions, AnalyzeRequest

from .conftest import SAMPLES

SR = 44100


def feats(path, **kw):
    return features.compute(path, clip_level=0.998, clip_min_run=3, **kw)


def test_clipping_counts_exact_samples(evidence):
    x = 0.1 * np.sin(2 * np.pi * 220 * np.arange(SR * 2) / SR)
    x[1000:1010] = 1.0
    x[50000:50005] = -1.0
    x[70000:70002] = 1.0  # hanya dua sampel: di bawah batas minimum
    _, _, p = evidence(x)
    r = clipping.analyze(feats(p), 0.998, 3)
    assert r["affected_samples"] == 15 and r["region_count"] == 2
    assert r["regions"][0]["start"] == pytest.approx(1000 / SR, abs=1e-3)


def test_runs_across_block_boundary(evidence):
    x = np.full(SR * 62, 0.1)
    edge = 60 * SR
    x[edge - 5:edge + 5] = 1.0
    x[10 * SR:10 * SR + 4410] = 0
    _, _, p = evidence(x)
    f = feats(p)
    assert f.clip_runs == [(edge - 5, 10, 0)]
    assert f.zero_runs == [(10 * SR, 4410)]


def test_silence_and_digital_zero(evidence, room):
    x = room(4, level=0.1)
    x[SR:SR * 2] = 0
    _, _, p = evidence(x)
    r = silence.analyze(feats(p), -45, 0.5)
    assert r["count"] == 1 and r["regions"][0]["start"] == pytest.approx(1, abs=0.03) and r["regions"][0]["duration"] == pytest.approx(1, abs=0.04)
    assert r["digital_zero"][0]["duration"] == pytest.approx(1, abs=0.001)


def test_snr_close_to_known_value(evidence, room):
    t = np.arange(SR * 10) / SR
    tone = 0.2 * np.sin(2 * np.pi * 500 * t) * (t % 2 < 1)  # daya -17 dBFS, aktif separuh waktu
    n = room(10, level=0.01)  # -40 dBFS
    _, _, p = evidence(tone + n)
    r = noise.analyze(feats(p), p, 6)
    assert r["noise_floor_db"] == pytest.approx(-40, abs=1.5)
    assert r["snr_db"] == pytest.approx(23, abs=1.5)


def test_hum_is_detected_at_50_hz(evidence, room):
    t = np.arange(SR * 10) / SR
    x = room(10, level=0.003) + 0.02 * np.sin(2 * np.pi * 50 * t) + 0.01 * np.sin(2 * np.pi * 100 * t)
    _, _, p = evidence(x)
    assert [h["base_hz"] for h in noise.hum(p)] == [50]


def test_repetition_found_and_absent(evidence):
    rng = np.random.default_rng(3)
    sos = signal.butter(2, (200, 3500), "bandpass", fs=16000, output="sos")
    env = np.repeat(rng.uniform(0.1, 1, 200), 1600)
    x = 0.2 * signal.sosfilt(sos, rng.standard_normal(320000)) * env
    _, _, clean = evidence(x, sr=16000)
    assert repetition.find(clean) == []
    y = np.concatenate([x, x[32000:32000 + 64123]])  # detik 2 sampai 6 diulang pada detik 20
    _, _, p = evidence(y, sr=16000)
    r = repetition.find(p)
    assert len(r) == 1
    assert r[0]["first_start"] == pytest.approx(2, abs=0.4) and r[0]["second_start"] == pytest.approx(20, abs=0.4)


def test_known_edits_are_located(evidence):
    _, _, p = evidence(copy=SAMPLES / "rapat-disunting.wav")
    f = feats(p)
    j = manipulation.splice(f, continuity.analyze(f, 5)["cues"])
    splices = [x for x in j if x["type"] == "splice"]
    assert any(x["start"] - 0.2 <= 16.535 <= x["end"] + 0.2 for x in splices)
    assert [x for x in j if x["type"] == "cut"][0]["start"] == pytest.approx(22.535, abs=0.01)


@pytest.mark.parametrize("name", ["rapat-jadwal.mp3", "pesanan-barang.mp3", "wawancara.mp3", "pesanan-barang-m4a.m4a", "wawancara-opus.opus"])
def test_unedited_samples_have_no_edit_indication(name, evidence, job):
    _, _, p = evidence(copy=SAMPLES / name)
    r = full_analysis.run(job, p, AnalyzeOptions())
    bad = {"cut", "splice", "spectrum_change", "repetition", "noise_change"}
    assert [x for x in r["manipulation"]["findings"] if x["type"] in bad and x["category"] != "none"] == []
    assert (p.parent / r["waveform"]["file"]).stat().st_size > 5000
    assert not list(p.parent.glob("*tmp*"))


def test_every_finding_is_documented_and_no_verdict(evidence, job):
    _, _, p = evidence(copy=SAMPLES / "rapat-disunting.wav")
    r = full_analysis.run(job, p, AnalyzeOptions())
    for x in r["manipulation"]["findings"] + r["continuity"]["findings"] + r["noise"]["findings"]:
        assert x["method"] and x["limitations"] and x["category_label"]
    deep = [x for x in r["manipulation"]["findings"] if x["type"] == "deepfake"][0]
    assert deep["evidence"] == {"available": False}
    assert not any("authentic" in k or "score" in k for k in r["manipulation"])


def test_lossy_origin_of_wav(evidence, tmp_path):
    import subprocess
    x = 0.1 * np.random.default_rng(1).standard_normal(SR * 6)
    _, _, p = evidence(x)
    f = feats(p)
    assert manipulation.recompression(manipulation.bandwidth(f), {"codec": "pcm_s16le"})["category"] == "none"
    mp3, wav = tmp_path / "a.mp3", tmp_path / "b.wav"
    subprocess.run(["ffmpeg", "-v", "error", "-i", str(p), "-b:a", "48k", str(mp3)], check=True)
    subprocess.run(["ffmpeg", "-v", "error", "-i", str(mp3), str(wav)], check=True)
    got = manipulation.recompression(manipulation.bandwidth(feats(wav)), {"codec": "pcm_s16le"})
    assert got["category"] == "review" and 8000 < got["evidence"]["cutoff_hz"] < 17500


def test_very_short_and_silent_files_do_not_crash(evidence, job):
    for x in (np.zeros(SR), 0.1 * np.ones(2000), np.zeros(500)):
        _, _, p = evidence(x)
        r = full_analysis.run(job, p, AnalyzeOptions())
        assert r["waveform"]["duration"] == pytest.approx(len(x) / SR, abs=1e-3)


def test_region_must_be_ordered():
    with pytest.raises(ValueError):
        AnalyzeRequest(evidence_uuid="0" * 8 + "-0000-0000-0000-" + "0" * 12, file_name="x", options={"start": 3, "end": 2})
