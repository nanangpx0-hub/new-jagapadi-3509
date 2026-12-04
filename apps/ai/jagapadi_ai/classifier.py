"""Classifier hibrida untuk Agent Squad.

1. Pencocokan kata kunci (deterministik, instan) — cukup untuk mayoritas pertanyaan.
2. Bila ambigu, tanya LLM dengan keluaran JSON (lebih andal untuk model kecil
   daripada forced tool-call yang dipakai OpenAIClassifier bawaan).
3. Bila tetap gagal → None, orchestrator memakai agen default (bantuan).
"""

from __future__ import annotations

import json
import re
from typing import Optional

from agent_squad.classifiers import Classifier, ClassifierResult
from agent_squad.types import ConversationMessage
from openai import AsyncOpenAI

KEYWORDS: dict[str, tuple[str, ...]] = {
    "agen-cuaca-iklim": (
        "cuaca", "hujan", "curah", "suhu", "bmkg", "prakiraan", "angin", "iklim", "kemarau",
        "peringatan dini", "banjir", "panas", "kelembapan", "era5",
    ),
    "agen-harga-inflasi": (
        "harga", "inflasi", "ihk", "beras", "cabai", "cabe", "bawang", "minyak", "gula", "telur",
        "daging", "siskaperbapo", "pasar", "mahal", "murah",
    ),
    "agen-laporan-lapangan": (
        "laporan", "lapor", "hama", "opt", "wereng", "tikus", "serangan", "kluster", "irigasi",
        "pupuk", "alsintan", "petugas", "terverifikasi", "diverifikasi", "submitted",
    ),
    "agen-fenomena-bps": (
        "fenomena", "pdrb", "ksa", "ubinan", "puso", "luas panen", "produksi", "triwulan",
        "subround", "bps", "aram", "atap", "tren",
    ),
}


def keyword_scores(text: str) -> dict[str, int]:
    t = text.lower()
    return {aid: sum(1 for kw in kws if re.search(rf"\b{re.escape(kw)}", t)) for aid, kws in KEYWORDS.items()}


class HybridClassifier(Classifier):
    def __init__(self, client: Optional[AsyncOpenAI], model: str):
        super().__init__()
        self.client = client
        self.model = model
        self.last_method = "none"

    async def process_request(self, input_text: str, chat_history: list[ConversationMessage]) -> ClassifierResult:
        scores = keyword_scores(input_text)
        ranked = sorted(scores.items(), key=lambda kv: kv[1], reverse=True)
        top_id, top = ranked[0]
        second = ranked[1][1] if len(ranked) > 1 else 0
        if top > 0 and top > second:
            agent = self.get_agent_by_id(top_id)
            if agent:
                self.last_method = "keyword"
                return ClassifierResult(selected_agent=agent, confidence=min(0.95, 0.6 + 0.1 * (top - second)))

        if self.client is None:
            self.last_method = "none"
            return ClassifierResult(selected_agent=None, confidence=0.0)

        candidates = [aid for aid in self.agents if aid in KEYWORDS]
        prompt = (
            "Pilih satu agen yang paling tepat untuk pertanyaan pengguna.\n"
            f"Agen:\n{self.agent_descriptions}\n"
            "umum: pertanyaan di luar semua cakupan di atas.\n"
            'Balas HANYA JSON: {"agent": "<id>", "confidence": <0-1>}'
        )
        try:
            resp = await self.client.chat.completions.create(
                model=self.model,
                messages=[{"role": "system", "content": prompt}, {"role": "user", "content": input_text}],
                temperature=0,
                response_format={"type": "json_object"},
            )
            raw = resp.choices[0].message.content or "{}"
            data = json.loads(re.search(r"\{.*\}", raw, re.S).group(0)) if "{" in raw else {}
        except Exception:  # noqa: BLE001 — klasifikasi gagal → agen default
            data = {}
        agent_id = str(data.get("agent", "")).strip().lower()
        if agent_id in candidates:
            self.last_method = "llm"
            try:
                conf = float(data.get("confidence", 0.5))
            except (TypeError, ValueError):
                conf = 0.5
            return ClassifierResult(selected_agent=self.get_agent_by_id(agent_id), confidence=max(0.0, min(conf, 1.0)))
        self.last_method = "fallback"
        return ClassifierResult(selected_agent=None, confidence=0.0)
