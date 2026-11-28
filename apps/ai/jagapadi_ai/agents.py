"""Agen kustom Agent Squad untuk LLM OpenAI-compatible (Ollama, vLLM, OpenAI, dsb.).

`OpenAIAgent` bawaan agent-squad (Python) belum mendukung tool calling, jadi agen
di sini memperluas kelas dasar `Agent` dengan loop tool-calling sendiri.
"""

from __future__ import annotations

import json
import re
import time
from dataclasses import dataclass, field
from datetime import date
from typing import Any, Optional

from agent_squad.agents import Agent, AgentOptions
from agent_squad.types import ConversationMessage, ParticipantRole
from openai import AsyncOpenAI

from .jagapadi_client import JagapadiApiError, to_llm_text
from .numcheck import unverified_numbers
from .tools import Tool

# Sengaja ringkas: daftar aturan bernomor yang panjang membuat model 3B (qwen2.5:3b)
# berhenti memanggil tool dan membalas kosong (teruji 2026-11-21).
BASE_RULES = """Anda asisten data pertanian Kabupaten Jember. Tanggal hari ini: {today}.
Langkah: panggil tool yang sesuai untuk mengambil data, lalu jawab dalam Bahasa Indonesia secara ringkas berdasarkan hasil tool saja. Sebutkan sumber dan tanggal/periode datanya.
Bila hasil tool kosong atau error, katakan datanya tidak tersedia. Bila data berlabel SIMULASI atau estimasi, sebutkan bahwa itu bukan angka resmi BPS."""


@dataclass
class ToolTrace:
    name: str
    arguments: dict[str, Any]
    status: str
    duration_ms: int
    error: Optional[str] = None
    source: Optional[str] = None

    def as_dict(self) -> dict[str, Any]:
        return {k: v for k, v in self.__dict__.items() if v is not None}


@dataclass
class RunTrace:
    tools: list[ToolTrace] = field(default_factory=list)
    llm_calls: int = 0
    tool_texts: list[str] = field(default_factory=list)
    unverified_numbers: list[str] = field(default_factory=list)


@dataclass
class ToolAgentOptions(AgentOptions):
    client: Optional[AsyncOpenAI] = None
    model: str = ""
    tools: list[Tool] = field(default_factory=list)
    focus: str = ""
    max_rounds: int = 4
    temperature: float = 0.1
    tool_result_max_chars: int = 3500
    tool_mode: str = "json"  # json (andal untuk model kecil) | native (tool calling OpenAI)
    trace: Optional[RunTrace] = None


# Model kecil sering memakai nama parameter Inggris; petakan ke nama tool kita.
ARG_ALIASES = {
    "from": "dari", "start": "dari", "start_date": "dari", "to": "sampai", "end": "sampai", "end_date": "sampai",
    "year": "tahun", "month": "bulan", "quarter": "triwulan", "district": "kecamatan", "days": "hari",
    "code": "kode", "commodity": "komoditas", "type": "jenis",
}


def normalize_args(args: dict[str, Any], properties: dict[str, Any]) -> dict[str, Any]:
    out: dict[str, Any] = {}
    for key, value in args.items():
        key = key if key in properties else ARG_ALIASES.get(key, key)
        if key not in properties:
            continue
        if isinstance(value, str):
            value = value.strip().strip(".,;")
        if value in ("", None, "null", "None"):
            continue
        out[key] = value
    return out


def _content_tool_call(content: str | None, names: set[str]) -> tuple[str, dict[str, Any]] | None:
    """Model kecil kadang menulis tool call sebagai JSON di konten, bukan di field tool_calls."""
    if not content:
        return None
    m = re.search(r"\{.*\}", content, re.S)
    if not m:
        return None
    try:
        obj = json.loads(m.group(0))
    except ValueError:
        return None
    name = obj.get("name") or obj.get("function")
    args = obj.get("arguments") or obj.get("parameters") or {}
    if isinstance(name, str) and name in names and isinstance(args, dict):
        return name, args
    return None


class ToolCallingAgent(Agent):
    def __init__(self, options: ToolAgentOptions):
        super().__init__(options)
        if options.client is None:
            raise ValueError("client LLM wajib diisi")
        self.client = options.client
        self.model = options.model
        self.tools = {t.name: t for t in options.tools}
        self.focus = options.focus
        self.max_rounds = options.max_rounds
        self.temperature = options.temperature
        self.tool_result_max_chars = options.tool_result_max_chars
        self.tool_mode = options.tool_mode
        self.trace = options.trace or RunTrace()

    def system_prompt(self) -> str:
        return BASE_RULES.format(today=date.today().isoformat()) + f"\nFokus: {self.focus}"

    async def _run_tool(self, name: str, args: dict[str, Any]) -> str:
        tool = self.tools.get(name)
        started = time.perf_counter()
        if tool is None:
            self.trace.tools.append(ToolTrace(name, args, "unknown", 0, "tool tidak dikenal"))
            return json.dumps({"error": f"tool {name} tidak ada"})
        allowed = normalize_args(args, tool.properties)
        try:
            payload = await tool.func(**allowed)
            text = to_llm_text(payload, self.tool_result_max_chars)
            self.trace.tool_texts.append(text)
            self.trace.tools.append(ToolTrace(name, allowed, "ok", int((time.perf_counter() - started) * 1000), source=tool.source))
            return text
        except (JagapadiApiError, TypeError) as exc:
            self.trace.tools.append(ToolTrace(name, allowed, "error", int((time.perf_counter() - started) * 1000), str(exc), tool.source))
            return json.dumps({"error": str(exc)}, ensure_ascii=False)

    async def process_request(
        self,
        input_text: str,
        user_id: str,
        session_id: str,
        chat_history: list[ConversationMessage],
        additional_params: Optional[dict[str, Any]] = None,
    ) -> ConversationMessage:
        if self.tool_mode == "native":
            answer = await self._native(input_text, chat_history)
        else:
            answer = await self._json_mode(input_text)
        if not answer:
            answer = "Maaf, saya belum bisa menyusun jawaban dari data yang tersedia."
        elif self.trace.tool_texts:
            bad = unverified_numbers(answer, self.trace.tool_texts, input_text)
            if bad:
                self.trace.unverified_numbers = bad
                answer += (
                    "\n\n⚠ Peringatan verifikasi otomatis: angka " + ", ".join(bad)
                    + " tidak ditemukan pada data sumber. Periksa ulang angka tersebut sebelum dipakai."
                )
        return ConversationMessage(role=ParticipantRole.ASSISTANT.value, content=[{"text": answer}])

    def _catalog(self) -> str:
        lines = []
        for t in self.tools.values():
            params = ", ".join(
                f"{k} ({v['type']}{', wajib' if k in t.required else ''}"
                + (f", salah satu: {'/'.join(map(str, v['enum']))}" if v.get("enum") else "")
                + f"): {v['description']}"
                for k, v in t.properties.items()
            ) or "tanpa parameter"
            lines.append(f"- {t.name}: {t.description} Parameter: {params}")
        return "\n".join(lines)

    async def _json_mode(self, question: str) -> str:
        """Pilih tool lewat JSON mode (decoding terbatas -> selalu JSON valid), lalu jawab.

        Tool calling native Ollama pada model 3B kerap membuang keluaran yang
        formatnya tidak valid (balasan kosong). JSON mode menghindari masalah itu.
        """
        select_prompt = (
            f"Tanggal hari ini: {date.today().isoformat()}. Pilih SATU tool untuk mengambil data yang dibutuhkan pertanyaan.\n"
            f"Tool:\n{self._catalog()}\n"
            'Balas hanya JSON: {"tool": "<nama tool>", "arguments": {...}}. '
            "Isi hanya parameter yang disebut atau tersirat di pertanyaan. "
            'Bila tidak ada tool yang cocok, balas {"tool": null}.'
        )
        results: list[str] = []
        seen: set[str] = set()
        for _ in range(self.max_rounds):
            user = question if not results else question + "\n\nData yang sudah diambil:\n" + "\n".join(results)
            resp = await self.client.chat.completions.create(
                model=self.model,
                messages=[{"role": "system", "content": select_prompt}, {"role": "user", "content": user}],
                temperature=0,
                response_format={"type": "json_object"},
            )
            self.trace.llm_calls += 1
            try:
                choice = json.loads(resp.choices[0].message.content or "{}")
            except ValueError:
                choice = {}
            name = choice.get("tool") if isinstance(choice, dict) else None
            args = choice.get("arguments") if isinstance(choice, dict) else None
            if not isinstance(name, str) or name not in self.tools:
                break
            key = name + json.dumps(args, sort_keys=True, default=str)
            if key in seen:
                break
            seen.add(key)
            result = await self._run_tool(name, args if isinstance(args, dict) else {})
            results.append(f"[{name} | sumber: {self.tools[name].source}] {result}")
            # Hanya tool "pencarian" (mis. daftar kode) yang memicu putaran berikutnya.
            if not self.tools[name].chain:
                break

        if not results:
            return ""
        resp = await self.client.chat.completions.create(
            model=self.model,
            messages=[
                {"role": "system", "content": self.system_prompt()},
                {"role": "user", "content": f"Pertanyaan: {question}\n\nData hasil tool:\n" + "\n".join(results)},
            ],
            temperature=self.temperature,
        )
        self.trace.llm_calls += 1
        return (resp.choices[0].message.content or "").strip()

    async def _native(self, input_text: str, chat_history: list[ConversationMessage]) -> str:
        messages: list[dict[str, Any]] = [{"role": "system", "content": self.system_prompt()}]
        for msg in chat_history[-6:]:
            text = msg.content[0].get("text", "") if msg.content else ""
            messages.append({"role": str(msg.role).lower(), "content": text})
        messages.append({"role": "user", "content": input_text})

        openai_tools = [t.to_openai() for t in self.tools.values()]
        answer = ""
        for round_no in range(self.max_rounds + 1):
            # Putaran terakhir: paksa jawaban akhir tanpa tool.
            use_tools = bool(openai_tools) and round_no < self.max_rounds
            kwargs: dict[str, Any] = {"model": self.model, "messages": messages, "temperature": self.temperature}
            if use_tools:
                kwargs["tools"] = openai_tools
            resp = await self.client.chat.completions.create(**kwargs)
            self.trace.llm_calls += 1
            msg = resp.choices[0].message
            calls = list(msg.tool_calls or []) if use_tools else []

            if calls:
                messages.append({
                    "role": "assistant",
                    "content": msg.content or "",
                    "tool_calls": [
                        {"id": c.id, "type": "function", "function": {"name": c.function.name, "arguments": c.function.arguments or "{}"}}
                        for c in calls
                    ],
                })
                for c in calls:
                    try:
                        args = json.loads(c.function.arguments or "{}")
                    except ValueError:
                        args = {}
                    result = await self._run_tool(c.function.name, args if isinstance(args, dict) else {})
                    messages.append({"role": "tool", "tool_call_id": c.id, "content": result})
                continue

            inline = _content_tool_call(msg.content, set(self.tools)) if use_tools else None
            if inline:
                name, args = inline
                result = await self._run_tool(name, args)
                messages.append({"role": "assistant", "content": msg.content or ""})
                messages.append({"role": "user", "content": f"Hasil tool {name}: {result}\nSekarang jawab pertanyaan awal berdasarkan data ini."})
                continue

            answer = (msg.content or "").strip()
            break
        return answer


HELP_TEXT = (
    "Saya asisten data JAGAPADI (read-only). Saya bisa membantu pertanyaan tentang:\n"
    "- Cuaca & iklim: prakiraan/peringatan dini BMKG, riwayat curah hujan per kecamatan.\n"
    "- Harga & inflasi: harga bahan pokok SISKAPERBAPO, inflasi/IHK Jember (BPS).\n"
    "- Laporan lapangan: rekap laporan OPT/irigasi/pupuk/panen, kluster serangan hama.\n"
    "- Fenomena BPS: tren fenomena, template PDRB, data KSA.\n"
    "Contoh: \"Bagaimana prakiraan cuaca di Ambulu besok?\""
)


class HelpAgent(Agent):
    """Agen default deterministik: menjelaskan cakupan tanpa memanggil LLM."""

    async def process_request(self, input_text, user_id, session_id, chat_history, additional_params=None) -> ConversationMessage:
        return ConversationMessage(role=ParticipantRole.ASSISTANT.value, content=[{"text": HELP_TEXT}])
