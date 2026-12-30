"""Konfigurasi layanan. Semua nilai dapat diganti lewat variabel AFAI_* atau python-service/.env."""
from functools import lru_cache
from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

BASE_DIR = Path(__file__).resolve().parent.parent


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="AFAI_", env_file=BASE_DIR / ".env", extra="ignore")

    host: str = "127.0.0.1"
    port: int = 8100
    internal_token: str = ""
    # Hanya folder salinan kerja. Layanan ini tidak pernah diberi akses ke folder barang bukti asli.
    work_root: Path = BASE_DIR.parent / "storage" / "app" / "private" / "work"
    models_dir: Path = BASE_DIR / "models"
    ffmpeg_path: str = "ffmpeg"
    ffprobe_path: str = "ffprobe"
    max_workers: int = 1
    job_timeout: int = 6 * 3600
    job_ttl: int = 24 * 3600
    allow_model_download: bool = True


@lru_cache
def get_settings() -> Settings:
    return Settings()
