import importlib.metadata as im
import re
from pathlib import Path

from app import ffmpeg

LIBS = ["faster-whisper", "ctranslate2", "sherpa-onnx", "librosa", "numpy", "scipy", "soundfile", "matplotlib", "fastapi"]
DEVICE_KEYS = ("make", "model", "device", "manufacturer", "com.apple.quicktime.make", "com.apple.quicktime.model", "com.android.version", "com.android.manufacturer", "com.android.model")
APP_KEYS = ("encoder", "software", "encoded_by", "creation_tool", "com.apple.quicktime.software", "handler_name", "tool", "tss", "tsse")


def library_versions() -> dict:
    out = {}
    for lib in LIBS:
        try:
            out[lib] = im.version(lib)
        except im.PackageNotFoundError:
            out[lib] = None
    out["ffmpeg"] = ffmpeg.version(ffmpeg.get_settings().ffmpeg_path)
    return out


def _num(v, cast=float):
    try:
        return cast(v)
    except (TypeError, ValueError):
        return None


def extract(path: Path) -> dict:
    raw = ffmpeg.probe(path)
    fmt = raw.get("format", {})
    audio = next((s for s in raw.get("streams", []) if s.get("codec_type") == "audio"), {})
    fmt.pop("filename", None)  # jangan bocorkan path internal
    tags = {k.lower(): v for src in (fmt, audio) for k, v in (src.get("tags") or {}).items()}
    # Penanda LAME/Xing berada di frame pertama MP3 dan tidak selalu dilaporkan FFprobe.
    with path.open("rb") as f:
        head = f.read(1 << 18)
    marker = re.search(rb"(LAME\d\.\d{2,3}[a-z]?|Lavf\d+[\d.]*|Lavc\d+[\d.]*)", head)
    return {
        "container": fmt.get("format_name"), "container_long": fmt.get("format_long_name"),
        "codec": audio.get("codec_name"), "codec_long": audio.get("codec_long_name"),
        "sample_rate": _num(audio.get("sample_rate"), int), "channels": audio.get("channels"),
        "channel_layout": audio.get("channel_layout"),
        "bit_rate": _num(audio.get("bit_rate"), int) or _num(fmt.get("bit_rate"), int),
        "bit_depth": _num(audio.get("bits_per_raw_sample"), int) or audio.get("bits_per_sample") or None,
        "duration": _num(fmt.get("duration")) or _num(audio.get("duration")),
        "stream_duration": _num(audio.get("duration")), "size": path.stat().st_size,
        "encoder": tags.get("encoder"), "encoder_marker": marker.group(1).decode() if marker else None,
        "creation_time": tags.get("creation_time") or tags.get("date"),
        "modification_time": tags.get("modification_time") or tags.get("modify_date"),
        "device": {k: tags[k] for k in DEVICE_KEYS if k in tags},
        "application": {k: tags[k] for k in APP_KEYS if k in tags},
        "tags": tags, "stream_count": len(raw.get("streams", [])), "raw": raw,
    }
