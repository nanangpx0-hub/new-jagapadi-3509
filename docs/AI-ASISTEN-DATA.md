# Asisten Data AI (P0) — Orkestrasi Agent Squad

Tanya-jawab bahasa alami atas data JAGAPADI yang **sudah ada**, bersifat **read-only**.
Status: P0 selesai (backend + sidecar + tes). UI chat belum dibuat.

> Catatan kebijakan: PRD §2.5 mengganti storytelling LLM dengan narasi deterministik.
> Keputusan itu **tetap berlaku** untuk output resmi (narasi fenomena, template PDRB,
> ekspor BPS). Asisten ini hanya alat bantu baca; setiap jawaban membawa disclaimer
> "bukan angka resmi BPS".

## Arsitektur

```text
React (nanti)                 Laravel (apps/api)                         Sidecar Python (apps/ai)
─────────────                 ──────────────────                         ────────────────────────
POST /api/v1/ai/queries ──▶ AiAssistantController ──▶ ai_queries (pending)
                              └─ dispatch AskAiAssistant (queue)
                                   ├─ buat token Sanctum "jagapadi-ai-readonly"
                                   │  (atas nama penanya, kedaluwarsa 10 menit)
                                   └─ POST /v1/ask (X-AI-Secret) ─────────▶ AgentSquad
                                                                             ├─ HybridClassifier
                                                                             │   (kata kunci → LLM JSON → default)
                                                                             └─ ToolCallingAgent ×4
                                                                                 └─ GET /api/... (Bearer token penanya)
                                   ◀── jawaban + jejak tool ─────────────────┘
                                   └─ simpan ke ai_queries, HAPUS token
GET /api/v1/ai/queries/{id} ◀── polling hingga status done/failed
```

LLM: Ollama lokal (`qwen2.5:3b`) lewat endpoint OpenAI-compatible. Untuk ganti provider
(vLLM, OpenAI, OpenRouter, dsb.), cukup ubah `AI_LLM_*` di `apps/ai/.env`; kode tidak perlu diubah.

### Agen

| ID | Cakupan | Tool → endpoint |
|---|---|---|
| `agen-cuaca-iklim` | BMKG & iklim | `prakiraan_cuaca_bmkg` → `/v1/reference/bmkg/forecast`, `peringatan_dini_bmkg` → `/bmkg/alerts`, `riwayat_iklim` → `/climate/series` |
| `agen-harga-inflasi` | Harga & inflasi | `daftar_komoditas_harga` → `/prices/items`, `deret_harga` → `/prices/series`, `inflasi_jember` → `/inflation/series` |
| `agen-laporan-lapangan` | Laporan & OPT | `metrik_laporan` → `/reports/metrics`, `kluster_hama` → `/reports/pest-clusters` |
| `agen-fenomena-bps` | Fenomena BPS | `tren_fenomena` → `/phenomena/trend`, `fenomena_pdrb` → `/v1/phenomena/pdrb`, `data_ksa` → `/v1/reference/ksa` |
| `agen-bantuan` (default) | Di luar cakupan | Tanpa LLM; menjelaskan apa yang bisa ditanyakan |

Nama kecamatan pada pertanyaan dicocokkan ke master wilayah (`/districts`), dan toleran terhadap salah ketik.

### Mode pemilihan tool (`AI_TOOL_MODE`)

- `json` (default): model memilih tool lewat JSON mode (`response_format: json_object`).
  Decoding dibatasi sehingga keluarannya selalu JSON valid. Setelah tool dijalankan, model menyusun jawaban.
  Tool pencarian (`daftar_komoditas_harga`) boleh berantai ke tool berikutnya.
- `native`: tool calling OpenAI. Pakai mode ini untuk model besar atau cloud.

Alasannya, pada uji 2026-11-21 tool calling native Ollama dengan `qwen2.5:3b` sering
**membalas kosong**: model menghasilkan token, tetapi Ollama membuang tool call yang formatnya
tidak valid, dan prompt bernomor yang panjang memperparahnya. JSON mode memilih tool dengan benar
pada 6/6 pertanyaan uji.

### Verifikasi angka (pengaman deterministik)

Setiap angka di jawaban dicocokkan dengan angka di hasil tool (toleransi pembulatan ±0,5%;
bilangan bulat ≤ 31 dilewati). Angka tanpa padanan memicu peringatan
"⚠ Peringatan verifikasi otomatis …" yang ditambahkan ke jawaban dan dicatat di
`ai_queries.unverified_numbers`. Contoh nyata: harga Rp12.060 pernah ditulis model sebagai
"Rp 1.206.000". Pengaman ini dibuat untuk menangkap kesalahan semacam itu.

### Mengapa agen kustom?

Di agent-squad 1.1.4 (Python), `OpenAIAgent` belum mendukung tool calling, dan
`OpenAIClassifier` mengunci client ke api.openai.com. Karena itu sidecar memakai **orkestrator,
kelas dasar `Agent`/`Classifier`, dan storage Agent Squad**, lalu menambahkan:
- `ToolCallingAgent`: loop tool-calling OpenAI-format, juga menangani model kecil yang menulis
  tool call sebagai JSON di konten.
- `HybridClassifier`: kata kunci lebih dulu (instan, tanpa LLM), lalu LLM bila ambigu.

## Keamanan & privasi

1. **RBAC tetap di Laravel.** Sidecar membaca data memakai token milik penanya. Viewer
   menerima data teragregasi (PrivacyService) dan petugas hanya melihat laporannya sendiri,
   sama persis seperti di UI.
2. **Token read-only.** Middleware `ai.readonly` (`EnsureAiTokenReadOnly`) menolak semua
   non-GET dan semua panggilan ke `/api/v1/ai/*` dari token `jagapadi-ai-readonly`.
   Token kedaluwarsa dalam 10 menit dan dihapus begitu job selesai.
3. **Allowlist endpoint** di sidecar (`ALLOWED_PATHS`): agen tidak bisa memanggil endpoint lain.
4. **Rahasia bersama** `X-AI-Secret`: hanya Laravel yang boleh memanggil sidecar.
   Sidecar sebaiknya hanya listen di `127.0.0.1`.
5. **Data tidak keluar mesin** selama LLM-nya Ollama lokal.
6. Data dipotong sebelum dikirim ke LLM: geometri dibuang, maksimal 40 baris, ±3.500 karakter per tool.
7. Audit: setiap pertanyaan tercatat di `activity_log` (log `ai`) dan `ai_queries`
   (agen, jejak tool, durasi, error).

## API (Laravel)

Semua endpoint butuh login + permission `dashboard.view`. Batas: 6 pertanyaan/menit/pengguna.

| Metode | Path | Keterangan |
|---|---|---|
| GET | `/api/v1/ai/status` | Fitur aktif? + kesehatan sidecar/LLM |
| POST | `/api/v1/ai/queries` | `{question}` → 202 `{id, status: pending}`; 503 bila nonaktif; 429 bila melewati batas |
| GET | `/api/v1/ai/queries/{id}` | Hasil (hanya milik sendiri): `answer`, `agent`, `sources`, `tool_calls`, `disclaimer` |
| GET | `/api/v1/ai/queries` | 20 riwayat terakhir milik sendiri |

## Menjalankan

```powershell
# 1) LLM
ollama serve            # bila belum berjalan
ollama pull qwen2.5:3b

# 2) Sidecar
cd apps\ai
Copy-Item .env.example .env   # isi AI_SHARED_SECRET
uv sync
uv run uvicorn jagapadi_ai.main:app --host 127.0.0.1 --port 8765

# 3) Laravel (apps\api\.env): AI_ENABLED=true, AI_SHARED_SECRET=<sama>, AI_SIDECAR_URL=http://127.0.0.1:8765
php artisan migrate
php artisan queue:work --queue=ai --timeout=300   # uji manual; job AskAiAssistant ada di antrean `ai`
```

Di server, worker antrean `ai` sudah dijadwalkan tiap menit (`queue-worker-ai` di `routes/console.php`,
hanya aktif bila `AI_ENABLED=true`), sehingga pertanyaan baru diambil paling lambat ±1 menit.
Antreannya dipisah agar inferensi yang lambat tidak menahan job BMKG/BPS di antrean default.

Uji cepat dari terminal (setelah login untuk mendapat token):

```powershell
$h = @{ Authorization = "Bearer <token>"; Accept = "application/json" }
$q = Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/ai/queries -Headers $h -Body @{ question = "Prakiraan cuaca di Ambulu besok?" }
Invoke-RestMethod -Uri "http://127.0.0.1:8000/api/v1/ai/queries/$($q.data.id)" -Headers $h
```

## Tes

- Sidecar: `cd apps\ai; uv run pytest` (LLM & API disimulasikan dengan `httpx.MockTransport`).
- Laravel: `php artisan test --filter=AiAssistantTest`.

## Hasil uji nyata (2026-11-21, `qwen2.5:3b`, CPU laptop, peran statistisi)

| Pertanyaan | Agen / tool | Waktu | Hasil vs data mentah |
|---|---|---|---|
| Harga beras medium bulan ini? | harga / `deret_harga` | 94 dtk | ✅ Rp12.060/kg (2026-11) |
| Prakiraan cuaca Ambulu besok? | cuaca / `prakiraan_cuaca_bmkg` | 77 dtk | ⚠ Angka cocok, tetapi memakai data tanggal 21 (data BMKG di DB kedaluwarsa, belum ada data besok) |
| Curah hujan Puger Oktober 2026? | cuaca / `riwayat_iklim` | 62 dtk | ✅ 77,3 mm |
| Jumlah laporan hama 2026? | laporan / `metrik_laporan` | 38 dtk | ✅ 0 (sesuai DB) |
| Inflasi Jember 2025? | harga / `inflasi_jember` | 48 dtk | ✅ "tidak tersedia" (WebAPI BPS belum dikonfigurasi) |
| Fenomena PDRB Tw III 2026? | fenomena / `fenomena_pdrb` | 120 dtk | ❌ Menjawab "tidak tersedia", padahal ada luas panen 52.068 Ha (+6,87% q-to-q) |
| Siapa presiden pertama RI? | bantuan (tanpa tool) | 15 dtk | ✅ Menjelaskan cakupan, tidak mengarang |

Pemilihan agen dan tool benar 7/7. Kelemahan utamanya ada di **penyusunan jawaban**: model 3B kadang
salah membaca data berstruktur kompleks (PDRB) atau menambah kalimat yang tidak didukung data.

## Keterbatasan & langkah berikutnya

- Model 3B di CPU: satu jawaban butuh ±40–120 detik (2 panggilan LLM).
  Jejak tool di `ai_queries.tool_calls` dan `unverified_numbers` dipakai untuk evaluasi.
- Untuk kualitas jawaban yang layak pakai, pertimbangkan model ≥ 7B dengan GPU, atau endpoint cloud
  (cukup ubah `AI_LLM_*`; untuk model besar pakai `AI_TOOL_MODE=native`).
- Belum ada percakapan multi-giliran; setiap pertanyaan berdiri sendiri.
- Belum ada UI chat. Rencananya halaman/panel React yang polling `GET /queries/{id}`.
- **P1 (DeepAnalyze):** analisis ad-hoc atas ekspor agregat dalam sandbox Docker. Butuh GPU ≥ 8 GB (cloud).
- **P2 (agentopt):** setelah ada set pertanyaan + jawaban acuan dari `ai_queries`, pilih model termurah yang masih akurat per langkah (classifier vs agen).
