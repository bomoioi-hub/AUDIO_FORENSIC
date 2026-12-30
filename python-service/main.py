"""Audio Forensic AI: layanan pemrosesan internal. Jalankan: python main.py"""
import logging

import uvicorn
from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from app.api import VERSION, router
from app.config import get_settings
from app.errors import ServiceError

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")

# Dokumentasi interaktif dimatikan karena layanan ini hanya untuk Laravel. Lihat docs/api.
app = FastAPI(title="Audio Forensic AI Service", version=VERSION, docs_url=None, redoc_url=None, openapi_url=None)
app.include_router(router)


@app.exception_handler(ServiceError)
async def service_error(_: Request, e: ServiceError):
    return JSONResponse({"error": {"code": e.code, "message": e.message}}, status_code=e.status)


@app.exception_handler(RequestValidationError)
async def validation_error(_: Request, e: RequestValidationError):
    detail = [{"field": ".".join(map(str, x["loc"][1:])), "message": x["msg"]} for x in e.errors()]
    return JSONResponse({"error": {"code": "validation_error", "message": "Permintaan tidak valid.", "detail": detail}}, status_code=422)


if __name__ == "__main__":
    s = get_settings()
    if s.host not in ("127.0.0.1", "localhost", "::1"):
        raise SystemExit("Layanan ini hanya boleh berjalan di localhost. Periksa AFAI_HOST.")
    if len(s.internal_token) < 32:
        raise SystemExit("AFAI_INTERNAL_TOKEN belum diatur (minimal 32 karakter) di python-service/.env.")
    uvicorn.run(app, host=s.host, port=s.port, log_level="info")
