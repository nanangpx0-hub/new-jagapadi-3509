"""Perakitan orkestrator Agent Squad per permintaan.

Squad dibangun per pertanyaan karena tool terikat ke token penanya (RBAC).
Pembuatannya murah (tanpa I/O); riwayat percakapan tidak disimpan di sidecar.
"""

from __future__ import annotations

import time
from dataclasses import dataclass
from typing import Any

import httpx
from agent_squad.agents import AgentOptions
from agent_squad.orchestrator import AgentSquad
from agent_squad.types import AgentSquadConfig
from openai import AsyncOpenAI

from .agents import HelpAgent, RunTrace, ToolAgentOptions, ToolCallingAgent
from .classifier import HybridClassifier
from .config import Settings
from .jagapadi_client import JagapadiClient
from .tools import build_tools

AGENTS: dict[str, tuple[str, str, str]] = {
    # id: (nama tampilan, deskripsi untuk classifier, fokus untuk system prompt)
    "agen-cuaca-iklim": (
        "Agen Cuaca Iklim",
        "Prakiraan cuaca & peringatan dini BMKG, riwayat curah hujan/suhu per kecamatan Jember.",
        "cuaca, iklim, dan peringatan dini BMKG.",
    ),
    "agen-harga-inflasi": (
        "Agen Harga Inflasi",
        "Harga bahan pokok konsumen (SISKAPERBAPO) dan inflasi/IHK Kabupaten Jember (BPS).",
        "harga bahan pokok dan inflasi. Untuk harga, cari kode komoditas lewat daftar_komoditas_harga bila belum pasti.",
    ),
    "agen-laporan-lapangan": (
        "Agen Laporan Lapangan",
        "Rekap laporan lapangan (hama/OPT, irigasi, pupuk, panen, alsintan) dan kluster serangan hama.",
        "rekap laporan lapangan dan serangan OPT.",
    ),
    "agen-fenomena-bps": (
        "Agen Fenomena BPS",
        "Fenomena statistik BPS: tren fenomena, template PDRB Lapangan Usaha A, data KSA padi.",
        "fenomena statistik BPS, PDRB, dan KSA. Ingatkan bahwa data KSA berlabel SIMULASI bukan angka resmi.",
    ),
}


@dataclass
class AskResult:
    answer: str
    agent_id: str | None
    agent_name: str | None
    confidence: float
    classifier: str
    tool_calls: list[dict[str, Any]]
    llm_calls: int
    unverified_numbers: list[str]
    model: str
    duration_ms: int


def make_llm(settings: Settings, http_client: httpx.AsyncClient | None = None) -> AsyncOpenAI:
    return AsyncOpenAI(
        base_url=settings.llm_base_url,
        api_key=settings.llm_api_key or "none",
        timeout=settings.llm_timeout,
        max_retries=1,
        http_client=http_client,
    )


def build_squad(settings: Settings, llm: AsyncOpenAI, api: JagapadiClient) -> tuple[AgentSquad, HybridClassifier, RunTrace]:
    trace = RunTrace()
    classifier = HybridClassifier(llm, settings.llm_model)
    squad = AgentSquad(
        options=AgentSquadConfig(
            USE_DEFAULT_AGENT_IF_NONE_IDENTIFIED=True,
            MAX_MESSAGE_PAIRS_PER_AGENT=3,
        ),
        classifier=classifier,
        default_agent=HelpAgent(AgentOptions(name="Agen Bantuan", description="Penjelasan cakupan asisten.", save_chat=False)),
    )
    tools = build_tools(api)
    for agent_id, (name, description, focus) in AGENTS.items():
        squad.add_agent(
            ToolCallingAgent(
                ToolAgentOptions(
                    name=name,
                    description=description,
                    save_chat=False,
                    client=llm,
                    model=settings.llm_model,
                    tools=tools[agent_id],
                    focus=focus,
                    max_rounds=settings.max_tool_rounds,
                    temperature=settings.llm_temperature,
                    tool_result_max_chars=settings.tool_result_max_chars,
                    tool_mode=settings.tool_mode,
                    trace=trace,
                )
            )
        )
    return squad, classifier, trace


async def ask(
    settings: Settings,
    question: str,
    user_token: str,
    user_id: str,
    session_id: str,
    llm: AsyncOpenAI | None = None,
    api_transport: httpx.AsyncBaseTransport | None = None,
) -> AskResult:
    started = time.perf_counter()
    llm = llm or make_llm(settings)
    api = JagapadiClient(settings.jagapadi_api_url, user_token, settings.jagapadi_timeout, transport=api_transport)
    try:
        squad, classifier, trace = build_squad(settings, llm, api)
        # Setara squad.route_request(), tetapi exception diteruskan (route_request
        # menelannya menjadi teks) agar Laravel bisa mencatat status gagal.
        intent = await squad.classify_request(question, user_id, session_id)
        response = await squad.agent_process_request(question, user_id, session_id, intent)
    finally:
        await api.aclose()

    output = response.output
    text = output.content[0].get("text", "") if getattr(output, "content", None) else str(output)
    meta = response.metadata
    return AskResult(
        answer=text,
        agent_id=meta.agent_id if intent.selected_agent else None,
        agent_name=meta.agent_name if intent.selected_agent else None,
        confidence=float(intent.confidence or 0.0),
        classifier=classifier.last_method,
        tool_calls=[t.as_dict() for t in trace.tools],
        llm_calls=trace.llm_calls,
        unverified_numbers=trace.unverified_numbers,
        model=settings.llm_model,
        duration_ms=int((time.perf_counter() - started) * 1000),
    )
