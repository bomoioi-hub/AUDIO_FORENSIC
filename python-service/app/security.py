import hmac

from fastapi import Header

from .config import get_settings
from .errors import ServiceError


def require_token(x_internal_token: str = Header(default="")) -> None:
    """Tolak semua permintaan bila token belum diatur atau tidak cocok."""
    expected = get_settings().internal_token
    if len(expected) < 32:
        raise ServiceError("token_not_configured", "AFAI_INTERNAL_TOKEN belum diatur (minimal 32 karakter).", 503)
    if not hmac.compare_digest(x_internal_token.encode(), expected.encode()):
        raise ServiceError("unauthorized", "Token internal tidak valid.", 401)
