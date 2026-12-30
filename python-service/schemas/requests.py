from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, model_validator

UUID = r"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$"
FILE = r"^[0-9a-f-]{36}(-[a-z0-9_]{1,40})?\.[a-z0-9]{2,5}$"


class Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


class AudioRef(Strict):
    evidence_uuid: str = Field(pattern=UUID)
    file_name: str = Field(pattern=FILE)


class HashRequest(AudioRef):
    sha256: str = Field(pattern=r"^[0-9a-f]{64}$")
    sha512: str | None = Field(default=None, pattern=r"^[0-9a-f]{128}$")


class TranscribeRequest(AudioRef):
    model: Literal["tiny", "base", "small", "medium", "large-v3", "large-v3-turbo"] = "small"
    device: Literal["auto", "cpu", "cuda"] = "auto"
    language: str | None = Field(default=None, pattern=r"^[a-z]{2,3}$")
    mode: Literal["low_memory", "balanced", "high_performance"] = "balanced"
    chunk_seconds: int = Field(default=1800, ge=60, le=7200)
    overlap_seconds: float = Field(default=5, ge=0, le=30)


class DiarizeRequest(AudioRef):
    num_speakers: int | None = Field(default=None, ge=1, le=20)
    threshold: float = Field(default=0.5, ge=0.1, le=0.95)
    mode: Literal["low_memory", "balanced", "high_performance"] = "balanced"


class Region(Strict):
    start: float | None = Field(default=None, ge=0)
    end: float | None = Field(default=None, gt=0)

    @model_validator(mode="after")
    def ordered(self):
        if self.start is not None and self.end is not None and self.end <= self.start:
            raise ValueError("end harus lebih besar dari start")
        return self


class AnalyzeOptions(Region):
    silence_threshold_db: float = Field(default=-45, ge=-90, le=-10)
    silence_min_duration: float = Field(default=0.5, ge=0.05, le=60)
    clip_level: float = Field(default=0.998, ge=0.5, le=1)
    clip_min_run: int = Field(default=3, ge=2, le=100)
    noise_change_db: float = Field(default=6, ge=2, le=40)
    background_change_db: float = Field(default=5, ge=2, le=30)
    fmin: float = Field(default=0, ge=0)
    fmax: float | None = Field(default=None, gt=0)
    n_fft: Literal[512, 1024, 2048, 4096, 8192] = 2048


class AnalyzeRequest(AudioRef):
    # "full": seluruh analisis; "spectrogram": gambar ulang rentang tertentu saja
    task: Literal["full", "spectrogram"] = "full"
    options: AnalyzeOptions = AnalyzeOptions()


class Filter(Strict):
    type: Literal["noise_reduction", "high_pass", "low_pass", "band_pass", "normalize", "volume",
                  "equalizer", "hum_removal", "voice_enhancement"]
    frequency: float | None = Field(default=None, gt=0, le=96000)
    frequency_high: float | None = Field(default=None, gt=0, le=96000)
    gain_db: float | None = Field(default=None, ge=-40, le=40)
    q: float | None = Field(default=None, gt=0, le=50)
    strength: float | None = Field(default=None, ge=0, le=1)
    target_db: float | None = Field(default=None, ge=-30, le=0)

    @model_validator(mode="after")
    def needs(self):
        if self.type in ("high_pass", "low_pass", "equalizer") and self.frequency is None:
            raise ValueError("frequency wajib diisi")
        if self.type == "band_pass" and not (self.frequency and self.frequency_high and self.frequency < self.frequency_high):
            raise ValueError("frequency dan frequency_high wajib diisi dan berurutan")
        if self.type in ("volume", "equalizer") and self.gain_db is None:
            raise ValueError("gain_db wajib diisi")
        return self


class EnhanceRequest(AudioRef):
    filters: list[Filter] = Field(min_length=1, max_length=10)


class ExtractRequest(AudioRef, Region):
    # "working": WAV kerja (laju asli + 16 kHz mono); "segment": potongan start-end
    task: Literal["working", "segment"] = "working"

    @model_validator(mode="after")
    def segment_needs_range(self):
        if self.task == "segment" and (self.start is None or self.end is None):
            raise ValueError("start dan end wajib untuk segment")
        return self
