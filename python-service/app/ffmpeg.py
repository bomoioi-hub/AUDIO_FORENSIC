"""Pembungkus FFmpeg/FFprobe. Selalu memakai daftar argumen, tidak pernah shell."""
import json
import subprocess
from pathlib import Path

from .config import get_settings
from .errors import ServiceError

NO_WINDOW = getattr(subprocess, "CREATE_NO_WINDOW", 0)


def _run(args: list[str], timeout: int) -> subprocess.CompletedProcess:
    try:
        return subprocess.run(args, capture_output=True, timeout=timeout, stdin=subprocess.DEVNULL, creationflags=NO_WINDOW)
    except FileNotFoundError as e:
        raise ServiceError("ffmpeg_missing", f"Program {Path(args[0]).name} tidak ditemukan.", 503) from e
    except subprocess.TimeoutExpired as e:
        raise ServiceError("ffmpeg_timeout", "FFmpeg melewati batas waktu.", 504) from e


def version(binary: str) -> str | None:
    try:
        out = _run([binary, "-version"], 15)
        return out.stdout.decode(errors="replace").splitlines()[0] if out.returncode == 0 else None
    except (ServiceError, IndexError):
        return None


def probe(path: Path) -> dict:
    r = _run([get_settings().ffprobe_path, "-v", "error", "-print_format", "json", "-show_format", "-show_streams", str(path)], 120)
    if r.returncode != 0:
        raise ServiceError("probe_failed", "FFprobe tidak dapat membaca berkas.")
    return json.loads(r.stdout.decode(errors="replace") or "{}")


def decode_wav(src: Path, dst: Path, *, rate: int | None = None, mono: bool = False, codec: str = "pcm_s16le",
               start: float | None = None, end: float | None = None, timeout: int = 3600) -> Path:
    args = [get_settings().ffmpeg_path, "-nostdin", "-v", "error", "-y", "-i", str(src), "-vn", "-map", "0:a:0"]
    # Opsi waktu diletakkan setelah -i agar pemotongan presisi pada tingkat sampel.
    if start is not None:
        args += ["-ss", f"{start:.6f}"]
    if end is not None:
        args += ["-to", f"{end:.6f}"]
    if rate:
        args += ["-ar", str(rate)]
    if mono:
        args += ["-ac", "1"]
    args += ["-map_metadata", "-1", "-c:a", codec, "-rf64", "auto", "-f", "wav", str(dst)]
    r = _run(args, timeout)
    if r.returncode != 0 or not dst.exists() or dst.stat().st_size <= 44:
        dst.unlink(missing_ok=True)
        raise ServiceError("decode_failed", "Audio tidak dapat didekode: " + r.stderr.decode(errors="replace")[-300:])
    return dst
