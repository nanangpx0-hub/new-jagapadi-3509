"""Klien HTTP read-only ke API Laravel JAGAPADI.

Semua panggilan memakai token Sanctum milik penanya (diterbitkan Laravel,
berumur pendek, read-only). Dengan begitu RBAC, cakupan wilayah, dan
PrivacyService tetap ditegakkan oleh Laravel — sidecar tidak pernah melihat
data yang tidak boleh dilihat penanya.
"""

from __future__ import annotations

import difflib
import json
import re
from typing import Any

import httpx

# Hanya endpoint GET ini yang boleh dipanggil agen (allowlist eksplisit).
ALLOWED_PATHS: frozenset[str] = frozenset(
    {
        "/districts",
        "/v1/reference/bmkg/forecast",
        "/v1/reference/bmkg/alerts",
        "/v1/reference/climate/series",
        "/v1/reference/prices/items",
        "/v1/reference/prices/series",
        "/v1/reference/inflation/series",
        "/v1/reference/ksa",
        "/reports/metrics",
        "/reports/pest-clusters",
        "/phenomena/trend",
        "/v1/phenomena/pdrb",
    }
)

# Kunci berukuran besar / tidak berguna bagi LLM yang dibuang sebelum diteruskan.
_DROP_KEYS = {"geometry", "geom", "polygon", "coordinates", "geojson", "boundary", "photos", "created_at", "updated_at"}
_MAX_LIST_ITEMS = 40
_MAX_STR = 300


class JagapadiApiError(RuntimeError):
    pass


def compact(value: Any, depth: int = 0) -> Any:
    """Ringkas struktur JSON agar muat di konteks model kecil."""
    if depth > 6:
        return "…"
    if isinstance(value, dict):
        return {k: compact(v, depth + 1) for k, v in value.items() if k not in _DROP_KEYS}
    if isinstance(value, list):
        if len(value) <= _MAX_LIST_ITEMS:
            return [compact(v, depth + 1) for v in value]
        # Deret waktu API urut naik: pertahankan sedikit baris awal dan sebagian besar baris TERBARU.
        head, tail = 5, _MAX_LIST_ITEMS - 5
        return (
            [compact(v, depth + 1) for v in value[:head]]
            + [f"… {len(value) - head - tail} baris di tengah dipotong"]
            + [compact(v, depth + 1) for v in value[-tail:]]
        )
    if isinstance(value, str) and len(value) > _MAX_STR:
        return value[:_MAX_STR] + "…"
    return value


def to_llm_text(payload: Any, max_chars: int) -> str:
    text = json.dumps(compact(payload), ensure_ascii=False, separators=(",", ":"), default=str)
    if len(text) > max_chars:
        text = text[:max_chars] + "…[dipotong]"
    return text


def _norm(name: str) -> str:
    name = name.lower()
    name = re.sub(r"\b(kecamatan|kec\.?)\s*", "", name)
    return re.sub(r"[^a-z0-9]", "", name)


class JagapadiClient:
    def __init__(self, base_url: str, token: str, timeout: float = 30.0, transport: httpx.AsyncBaseTransport | None = None):
        self._http = httpx.AsyncClient(
            base_url=base_url.rstrip("/"),
            timeout=timeout,
            transport=transport,
            headers={
                "Authorization": f"Bearer {token}",
                "Accept": "application/json",
                "User-Agent": "JAGAPADI-AI-Sidecar/0.1",
            },
        )
        self._districts: list[dict[str, Any]] | None = None

    async def aclose(self) -> None:
        await self._http.aclose()

    async def get(self, path: str, params: dict[str, Any] | None = None) -> Any:
        if path not in ALLOWED_PATHS:
            raise JagapadiApiError(f"Endpoint tidak diizinkan: {path}")
        clean = {k: v for k, v in (params or {}).items() if v not in (None, "")}
        clean = {k: (int(v) if isinstance(v, bool) else v) for k, v in clean.items()}
        try:
            resp = await self._http.get(path, params=clean)
        except httpx.HTTPError as exc:
            raise JagapadiApiError(f"Gagal menghubungi API JAGAPADI: {exc.__class__.__name__}") from exc
        if resp.status_code == 403:
            raise JagapadiApiError("Akses ditolak: peran Anda tidak berhak melihat data ini.")
        if resp.status_code == 422:
            try:
                msg = resp.json().get("message", "parameter tidak valid")
            except ValueError:
                msg = "parameter tidak valid"
            raise JagapadiApiError(f"Parameter ditolak API: {msg}")
        if resp.status_code >= 400:
            raise JagapadiApiError(f"API JAGAPADI mengembalikan HTTP {resp.status_code}")
        return resp.json()

    async def districts(self) -> list[dict[str, Any]]:
        if self._districts is None:
            body = await self.get("/districts")
            self._districts = [
                {"id": d.get("id"), "code": d.get("code"), "name": d.get("name")}
                for d in (body.get("data") or [])
            ]
        return self._districts

    async def resolve_district(self, name: str | None) -> dict[str, Any] | None:
        """Cocokkan nama kecamatan (toleran salah ketik) ke baris master wilayah."""
        if not name or not name.strip():
            return None
        rows = await self.districts()
        target = _norm(name)
        for row in rows:
            if _norm(str(row["name"])) == target or str(row["code"]) == name.strip():
                return row
        names = {_norm(str(r["name"])): r for r in rows}
        match = difflib.get_close_matches(target, list(names), n=1, cutoff=0.75)
        if match:
            return names[match[0]]
        raise JagapadiApiError(f"Kecamatan '{name}' tidak ditemukan di Kabupaten Jember.")
