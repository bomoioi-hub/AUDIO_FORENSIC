"""Cache kompilasi Numba dan Matplotlib diarahkan ke folder sementara yang pasti dapat ditulis akun layanan."""
import os
import tempfile

_cache = os.path.join(tempfile.gettempdir(), "afai-cache-" + (os.environ.get("USERNAME") or os.environ.get("USER") or "svc"))
os.environ.setdefault("NUMBA_CACHE_DIR", os.path.join(_cache, "numba"))
os.environ.setdefault("MPLCONFIGDIR", os.path.join(_cache, "matplotlib"))
os.makedirs(os.environ["MPLCONFIGDIR"], exist_ok=True)
