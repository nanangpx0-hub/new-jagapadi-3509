"""Tes sidecar tanpa LLM/API sungguhan: keduanya disimulasikan dengan httpx.MockTransport."""

from __future__ import annotations

import json

import httpx
import pytest
from fastapi.testclient import TestClient

from jagapadi_ai.classifier import keyword_scores
from jagapadi_ai.config import Settings, get_settings
from jagapadi_ai.jagapadi_client import ALLOWED_PATHS, JagapadiApiError, JagapadiClient, compact
from jagapadi_ai.main import app
from jagapadi_ai.squad import ask, make_llm

DISTRICTS = {"status": "ok", "data": [{"id": 7, "code": "3509010", "name": "AMBULU"}, {"id": 9, "code": "3509020", "name": "PUGER"}]}


def settings(tool_mode: str = "native") -> Settings:
    return Settings(shared_secret="TEST_secret", llm_model="test-model", jagapadi_api_url="http://api.test/api", tool_mode=tool_mode)


def completion(content: str | None = None, tool_calls: list | None = None) -> dict:
    msg: dict = {"role": "assistant", "content": content}
    if tool_calls:
        msg["tool_calls"] = tool_calls
    return {
        "id": "c1", "object": "chat.completion", "created": 0, "model": "test-model",
        "choices": [{"index": 0, "finish_reason": "stop", "message": msg}],
    }


def tool_call(name: str, args: dict) -> dict:
    return {"id": "call_1", "type": "function", "function": {"name": name, "arguments": json.dumps(args)}}


class FakeLlm:
    """Antrean balasan chat-completions; merekam setiap request."""

    def __init__(self, replies: list[dict]):
        self.replies = list(replies)
        self.requests: list[dict] = []

    def handler(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(json.loads(request.content))
        return httpx.Response(200, json=self.replies.pop(0))


class FakeApi:
    def __init__(self, routes: dict[str, tuple[int, dict]]):
        self.routes = routes
        self.calls: list[httpx.Request] = []

    def handler(self, request: httpx.Request) -> httpx.Response:
        self.calls.append(request)
        path = request.url.path.removeprefix("/api")
        status, body = self.routes.get(path, (404, {"message": "not found"}))
        return httpx.Response(status, json=body)


async def run(question: str, llm: FakeLlm, api: FakeApi, tool_mode: str = "native"):
    s = settings(tool_mode)
    client = make_llm(s, http_client=httpx.AsyncClient(transport=httpx.MockTransport(llm.handler)))
    return await ask(s, question, "TEST_token_123", "1", "req-1", llm=client, api_transport=httpx.MockTransport(api.handler))


def test_keyword_routing():
    assert max(keyword_scores("prakiraan cuaca hujan di Ambulu").items(), key=lambda kv: kv[1])[0] == "agen-cuaca-iklim"
    assert max(keyword_scores("tren harga beras medium").items(), key=lambda kv: kv[1])[0] == "agen-harga-inflasi"
    assert max(keyword_scores("berapa laporan serangan wereng").items(), key=lambda kv: kv[1])[0] == "agen-laporan-lapangan"


def test_compact_drops_geometry_and_keeps_latest_rows():
    out = compact({"geometry": {"x": 1}, "rows": list(range(100))})
    assert "geometry" not in out
    assert len(out["rows"]) == 41 and "dipotong" in out["rows"][5]
    assert out["rows"][-1] == 99 and out["rows"][:5] == [0, 1, 2, 3, 4]


async def test_weather_question_calls_tool_with_resolved_district_and_user_token():
    llm = FakeLlm([
        completion(tool_calls=[tool_call("prakiraan_cuaca_bmkg", {"kecamatan": "ambulu", "hari": 1})]),
        completion("Besok di Ambulu diprakirakan hujan ringan. Sumber: BMKG."),
    ])
    api = FakeApi({
        "/districts": (200, DISTRICTS),
        "/v1/reference/bmkg/forecast": (200, {"status": "ok", "data": [{"cuaca": "Hujan Ringan"}], "meta": {"attribution": "Sumber: BMKG"}}),
    })

    result = await run("Bagaimana prakiraan cuaca di Ambulu besok?", llm, api)

    assert result.agent_id == "agen-cuaca-iklim"
    assert result.classifier == "keyword"
    assert "Ambulu" in result.answer
    assert result.tool_calls[0]["name"] == "prakiraan_cuaca_bmkg"
    assert result.tool_calls[0]["status"] == "ok"
    forecast = [c for c in api.calls if c.url.path.endswith("/bmkg/forecast")][0]
    assert forecast.url.params["district_id"] == "7"
    assert forecast.headers["Authorization"] == "Bearer TEST_token_123"
    assert all(c.method == "GET" for c in api.calls)
    # Hasil tool diteruskan ke LLM sebagai pesan role=tool.
    assert any(m.get("role") == "tool" and "Hujan Ringan" in m["content"] for m in llm.requests[1]["messages"])


async def test_forbidden_data_is_reported_not_invented():
    llm = FakeLlm([
        completion(tool_calls=[tool_call("kluster_hama", {"hari": 30})]),
        completion("Maaf, data kluster hama tidak dapat diakses dengan peran Anda."),
    ])
    api = FakeApi({"/reports/pest-clusters": (403, {"message": "Forbidden"})})

    result = await run("Di mana kluster serangan hama wereng bulan ini?", llm, api)

    assert result.agent_id == "agen-laporan-lapangan"
    assert result.tool_calls[0]["status"] == "error"
    assert "Akses ditolak" in result.tool_calls[0]["error"]
    tool_msg = [m for m in llm.requests[1]["messages"] if m.get("role") == "tool"][0]
    assert "Akses ditolak" in tool_msg["content"]


async def test_inline_json_tool_call_from_small_model_is_executed():
    llm = FakeLlm([
        completion('{"name": "inflasi_jember", "arguments": {"dari_tahun": 2025}}'),
        completion("Inflasi Jember 2025 sebesar 2,1%. Sumber: BPS."),
    ])
    api = FakeApi({"/v1/reference/inflation/series": (200, {"status": "ok", "data": [{"tahun": 2025, "nilai": 2.1}]})})

    result = await run("Berapa inflasi Jember 2025?", llm, api)

    assert result.tool_calls[0]["name"] == "inflasi_jember"
    assert "2,1" in result.answer


async def test_out_of_scope_question_uses_help_agent_without_tools():
    llm = FakeLlm([completion('{"agent": "umum", "confidence": 0.2}')])
    api = FakeApi({})

    result = await run("Siapa presiden pertama Indonesia?", llm, api)

    assert result.agent_id == "agen-bantuan"
    assert "read-only" in result.answer
    assert api.calls == []


async def test_client_rejects_non_allowlisted_path():
    client = JagapadiClient("http://api.test/api", "TEST_token_123")
    with pytest.raises(JagapadiApiError):
        await client.get("/users")
    await client.aclose()
    assert "/users" not in ALLOWED_PATHS


def test_ask_endpoint_requires_shared_secret():
    app.dependency_overrides[get_settings] = settings
    try:
        client = TestClient(app)
        body = {"question": "cuaca Ambulu", "user_token": "TEST_token_123", "user_id": "1", "request_id": "r1"}
        assert client.post("/v1/ask", json=body).status_code == 401
        assert client.post("/v1/ask", json=body, headers={"X-AI-Secret": "salah"}).status_code == 401
    finally:
        app.dependency_overrides.clear()


# ---------- Mode JSON (default untuk model kecil/lokal) ----------

async def test_json_mode_selects_tool_normalizes_aliases_and_answers():
    llm = FakeLlm([
        completion('{"tool": "riwayat_iklim", "arguments": {"kecamatan": "Puger", "from": "2026-10-01", "to": "2026-10-31.", "interval": "bulanan"}}'),
        completion("Curah hujan Puger Oktober 2026 sebesar 120 mm. Sumber: ERA5/Open-Meteo."),
    ])
    api = FakeApi({
        "/districts": (200, DISTRICTS),
        "/v1/reference/climate/series": (200, {"status": "ok", "data": [{"bulan": "2026-10", "hujan_mm": 120}]}),
    })

    result = await run("Berapa curah hujan di Puger bulan Oktober 2026?", llm, api, tool_mode="json")

    assert result.agent_id == "agen-cuaca-iklim"
    assert result.llm_calls == 2
    assert llm.requests[0]["response_format"] == {"type": "json_object"}
    assert "tools" not in llm.requests[0]
    call = [c for c in api.calls if c.url.path.endswith("/climate/series")][0]
    assert call.url.params["district_id"] == "9"
    assert call.url.params["from"] == "2026-10-01"
    assert call.url.params["to"] == "2026-10-31"
    assert "hujan_mm" in llm.requests[1]["messages"][1]["content"]
    assert "120 mm" in result.answer


async def test_json_mode_lookup_tool_chains_to_series():
    llm = FakeLlm([
        completion('{"tool": "daftar_komoditas_harga", "arguments": {}}'),
        completion('{"tool": "deret_harga", "arguments": {"kode": "beras_medium"}}'),
        completion("Harga beras medium Rp13.500/kg. Sumber: SISKAPERBAPO."),
    ])
    api = FakeApi({
        "/v1/reference/prices/items": (200, {"status": "ok", "data": [{"kode": "beras_medium", "item_name": "Beras Medium", "unit": "kg"}]}),
        "/v1/reference/prices/series": (200, {"status": "ok", "data": [{"tanggal": "2026-11-20", "harga": 13500}]}),
    })

    result = await run("Berapa harga beras medium bulan ini?", llm, api, tool_mode="json")

    assert [t["name"] for t in result.tool_calls] == ["daftar_komoditas_harga", "deret_harga"]
    assert "Data yang sudah diambil" in llm.requests[1]["messages"][1]["content"]
    assert "13.500" in result.answer


async def test_json_mode_report_type_in_indonesian_is_mapped():
    llm = FakeLlm([
        completion('{"tool": "metrik_laporan", "arguments": {"jenis": "hama", "kecamatan": "", "tahun": 2026, "bulan": ""}}'),
        completion("Ada 12 laporan hama pada 2026."),
    ])
    api = FakeApi({"/reports/metrics": (200, {"status": "ok", "data": {"total": 12}})})

    await run("Berapa jumlah laporan hama tahun 2026?", llm, api, tool_mode="json")

    params = api.calls[0].url.params
    assert params["report_type"] == "pest"
    assert params["year"] == "2026"
    assert "month" not in params and "district_id" not in params


async def test_json_mode_without_matching_tool_returns_safe_message():
    llm = FakeLlm([completion('{"tool": null}')])
    api = FakeApi({})

    result = await run("Bagaimana cuaca politik minggu ini?", llm, api, tool_mode="json")

    assert result.tool_calls == []
    assert "belum bisa" in result.answer


# ---------- Verifikasi angka ----------

def test_numcheck_flags_wrongly_copied_number_and_accepts_correct_ones():
    from jagapadi_ai.numcheck import unverified_numbers
    data = ['{"periode":"2026-11","harga":12060,"hujan_rata_mm":2.1,"kelembapan":89}']
    assert unverified_numbers("Harga Rp 1.206.000/kg.", data) == ["1.206.000"]
    assert unverified_numbers("Harga Rp12.060/kg, hujan 2,1 mm, lembap 89%, periode 2026-11.", data) == []
    assert unverified_numbers("Harga sekitar Rp12.000/kg.", data) == []  # pembulatan ±0,5% diterima
    assert unverified_numbers("Harga sekitar Rp11.000/kg.", data) == ["11.000"]


async def test_answer_with_unverified_number_gets_warning():
    llm = FakeLlm([
        completion('{"tool": "deret_harga", "arguments": {"kode": "beras_medium"}}'),
        completion("Harga beras medium bulan ini Rp 1.206.000/kg. Sumber: SISKAPERBAPO."),
    ])
    api = FakeApi({"/v1/reference/prices/series": (200, {"status": "ok", "data": [{"periode": "2026-11", "harga": 12060}]})})

    result = await run("Berapa harga beras medium bulan ini?", llm, api, tool_mode="json")

    assert result.unverified_numbers == ["1.206.000"]
    assert "Peringatan verifikasi otomatis" in result.answer
