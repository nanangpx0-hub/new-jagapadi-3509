<?php

/*
|--------------------------------------------------------------------------
| Asisten Data AI (sidecar Agent Squad) — P0
|--------------------------------------------------------------------------
|
| Tanya-jawab bahasa alami atas data JAGAPADI yang SUDAH ada (read-only).
| Laravel tidak memanggil LLM langsung: pertanyaan diteruskan lewat queue job
| ke sidecar Python (apps/ai), yang membaca data kembali melalui API ini memakai
| token Sanctum berumur pendek milik penanya — RBAC & PrivacyService tetap berlaku.
|
| Jawaban AI adalah DRAF bantu baca, bukan angka/narasi resmi BPS; output resmi
| tetap dari layanan deterministik (PhenomenonNarrativeService, PdrbPhenomenonService).
|
*/

return [
    // Nonaktif secara default: aktifkan setelah sidecar & LLM siap.
    'enabled' => (bool) env('AI_ENABLED', false),

    'sidecar_url' => rtrim((string) env('AI_SIDECAR_URL', 'http://127.0.0.1:8765'), '/'),

    // Rahasia bersama Laravel <-> sidecar (header X-AI-Secret). Wajib sama di kedua sisi.
    'shared_secret' => (string) env('AI_SHARED_SECRET', ''),

    // Batas waktu HTTP ke sidecar (detik). LLM lokal di CPU bisa lambat.
    'timeout' => (int) env('AI_TIMEOUT', 240),

    // Umur token read-only yang diterbitkan untuk sidecar (menit). Token dihapus setelah job selesai.
    'token_ttl_minutes' => (int) env('AI_TOKEN_TTL_MINUTES', 10),

    // Nama token Sanctum khusus sidecar — middleware `ai.readonly` membatasi token ini ke GET.
    'token_name' => 'jagapadi-ai-readonly',

    // Nama antrean job AskAiAssistant (diproses worker terjadwal terpisah, lihat routes/console.php).
    'queue' => (string) env('AI_QUEUE', 'ai'),

    'max_question_length' => 1000,

    // Batas pertanyaan per pengguna per menit (perlindungan beban CPU/GPU & biaya).
    'rate_per_minute' => (int) env('AI_RATE_PER_MINUTE', 6),

    'disclaimer' => 'Jawaban disusun otomatis oleh AI dari data JAGAPADI dan dapat keliru. Bukan angka resmi BPS — verifikasi sebelum dipakai.',
];
