"""Server HTTP sidecar. Hanya dipanggil oleh Laravel (dilindungi rahasia bersama).

Jalankan:  uv run uvicorn jagapadi_ai.main:app --host 127.0.0.1 --port 8765
"""

from __future__ import annotations

import hmac
import logging
import time

import httpx
from fastapi import Depends, FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

from .config import Settings, get_settings
from .squad import ask

log = logging.getLogger("jagapadi_ai")

app = FastAPI(title="JAGAPADI AI Sidecar", version="0.1.0", docs_url=None, redoc_url=None)


class AskRequest(BaseModel):
    question: str = Field(min_length=3, max_length=1000)
    user_token: str = Field(min_length=10)
    user_id: str = Field(min_length=1, max_length=64)
    request_id: str = Field(min_length=1, max_length=64)


def require_secret(
    x_ai_secret: str | None = Header(default=None),
    settings: Settings = Depends(get_settings),
) -> Settings:
    if not settings.shared_secret:
        raise HTTPException(status_code=503, detail="AI_SHARED_SECRET belum dikonfigurasi di sidecar.")
    if not x_ai_secret or not hmac.compare_digest(x_ai_secret, settings.shared_secret):
        raise HTTPException(status_code=401, detail="Rahasia bersama tidak valid.")
    return settings


@app.get("/health")
async def health(settings: Settings = Depends(get_settings)) -> dict:
    """Cek kesiapan: sidecar hidup + endpoint LLM bisa dijangkau + model tersedia."""
    llm_ok, model_ok, detail = False, False, None
    started = time.perf_counter()
    try:
        async with httpx.AsyncClient(timeout=5) as client:
            resp = await client.get(
                settings.llm_base_url.rstrip("/") + "/models",
                headers={"Authorization": f"Bearer {settings.llm_api_key}"},
            )
        llm_ok = resp.status_code == 200
        if llm_ok:
            ids = {m.get("id") for m in resp.json().get("data", [])}
            model_ok = settings.llm_model in ids
            if not model_ok:
                detail = f"Model {settings.llm_model} belum tersedia di endpoint LLM."
        else:
            detail = f"Endpoint LLM HTTP {resp.status_code}"
    except httpx.HTTPError as exc:
        detail = f"Endpoint LLM tidak terjangkau ({exc.__class__.__name__})."
    return {
        "status": "ok" if (llm_ok and model_ok) else "degraded",
        "llm_reachable": llm_ok,
        "model_available": model_ok,
        "model": settings.llm_model,
        "secret_configured": bool(settings.shared_secret),
        "detail": detail,
        "latency_ms": int((time.perf_counter() - started) * 1000),
    }


@app.post("/v1/ask")
async def ask_endpoint(body: AskRequest, settings: Settings = Depends(require_secret)) -> dict:
    try:
        result = await ask(settings, body.question, body.user_token, body.user_id, body.request_id)
    except Exception as exc:  # noqa: BLE001 — dikembalikan sebagai 502 terstruktur
        log.exception("Permintaan %s gagal", body.request_id)
        raise HTTPException(status_code=502, detail=f"Gagal memproses pertanyaan: {exc.__class__.__name__}: {exc}"[:500]) from exc
    return {"status": "ok", "request_id": body.request_id, "data": result.__dict__}
