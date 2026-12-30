"""Rangkaian analisis teknis. Berkas masukan: WAV kerja laju asli; WAV 16 kHz diturunkan sementara."""
from pathlib import Path

from app import ffmpeg, storage

from . import clipping, continuity, features, manipulation, metadata, noise, repetition, silence, spectrogram, waveform


def run(job, src: Path, o, meta: dict | None = None) -> dict:
    uuid = src.parent.name
    meta = metadata.extract(src)
    job.update(0.02, "Mendekode salinan kerja")
    codec = "pcm_s24le" if (meta.get("bit_depth") or 16) > 16 else "pcm_s16le"
    wav = storage.output_file(uuid, job.id, "tmpfull.wav")
    low = storage.output_file(uuid, job.id, "tmplow.wav")
    try:
        ffmpeg.decode_wav(src, wav, codec=codec)
        ffmpeg.decode_wav(src, low, rate=16000, mono=True)
        job.update(0.15, "Menghitung fitur sinyal")
        f = features.compute(wav, clip_level=o.clip_level, clip_min_run=o.clip_min_run,
                             progress=lambda p: job.update(0.15 + 0.35 * p, "Menganalisis bentuk gelombang"))
        clip = clipping.analyze(f, o.clip_level, o.clip_min_run)
        sil = silence.analyze(f, o.silence_threshold_db, o.silence_min_duration)
        wave_png = storage.output_file(uuid, job.id, "waveform.png")
        waveform.image(f, clip, sil, wave_png)
        job.update(0.55, "Membuat spektrogram")
        spec = spectrogram.make(job, wav, o)
        job.update(0.72, "Menganalisis noise")
        nz = noise.analyze(f, wav, o.noise_change_db)
        job.update(0.78, "Menganalisis kontinuitas")
        cont = continuity.analyze(f, o.background_change_db)
        job.update(0.88, "Memeriksa indikasi manipulasi")
        man = manipulation.summarize(f, meta, cont, nz, repetition.find(low))
        job.update(0.99, "Menyusun hasil")
        return {"waveform": {**waveform.peaks(f), "file": wave_png.name}, "spectrogram": spec, "noise": nz, "clipping": clip, "silence": sil,
                "continuity": cont, "manipulation": man, "options": o.model_dump(), "versions": metadata.library_versions()}
    finally:
        wav.unlink(missing_ok=True)
        low.unlink(missing_ok=True)
