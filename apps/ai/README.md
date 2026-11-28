# apps/ai — Sidecar Asisten Data JAGAPADI

FastAPI + [Agent Squad](https://github.com/2fastlabs/agent-squad) + LLM OpenAI-compatible
(default: Ollama lokal `qwen2.5:3b`). Sidecar ini bersifat read-only dan hanya dipanggil oleh Laravel.

Dokumentasi lengkap (arsitektur, keamanan, API): [`docs/AI-ASISTEN-DATA.md`](../../docs/AI-ASISTEN-DATA.md).

```powershell
Copy-Item .env.example .env      # isi AI_SHARED_SECRET (sama dengan apps/api/.env)
uv sync
uv run pytest
uv run uvicorn jagapadi_ai.main:app --host 127.0.0.1 --port 8765
```

| File | Isi |
|---|---|
| `jagapadi_ai/squad.py` | Perakitan orkestrator `AgentSquad` + daftar agen |
| `jagapadi_ai/agents.py` | `ToolCallingAgent` (loop tool-calling) & `HelpAgent` (default, tanpa LLM) |
| `jagapadi_ai/classifier.py` | `HybridClassifier`: kata kunci → LLM JSON → default |
| `jagapadi_ai/tools.py` | Tool per agen = GET ke endpoint JAGAPADI yang sudah ada |
| `jagapadi_ai/jagapadi_client.py` | Klien API (allowlist endpoint, pemadatan data, pencocokan kecamatan) |
| `jagapadi_ai/main.py` | Endpoint `GET /health`, `POST /v1/ask` (header `X-AI-Secret`) |
