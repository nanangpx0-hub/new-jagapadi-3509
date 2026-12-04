# Strategi Hemat Token Orkestra

## 1. Dari mana token habis?
| Pemborosan | Biaya tipikal | Penggantinya |
|---|---|---|
| Conductor membaca banyak file untuk "memahami" proyek | 50–200 rb token | worker headless membaca, Conductor baca `digest.md` (~2–6 rb) |
| Menempel output test/log panjang ke chat | 5–30 rb | jalankan dengan filter (`--filter`, `| Select-Object -Last 30`) |
| Mengulang analisis di sesi baru | penuh lagi | simpan keputusan di `.orchestra/results/` & dokumen `docs/`; sesi baru baca digest |
| Menulis kode boilerplate oleh model mahal | output token mahal | worker `implementer` + review diff oleh Conductor |
| Dua pemimpin (Gemini dan Claude) di tugas yang sama | ×2 | satu Conductor per tugas |

## 2. Pembagian Gemini vs Claude (saran)
| Jenis tugas | Conductor | Alasan |
|---|---|---|
| Analisis luas, dokumen panjang, ringkasan docs/pedoman, riset | **Gemini (Antigravity)** | konteks besar, kuota harian lebih longgar |
| Keputusan arsitektur, review diff kritis, debugging sulit, keamanan | **Claude Code** | presisi penalaran & edit |
| Audit rutin, inventaris, test boilerplate, dokumentasi | **Worker saja** (OpenCode `-RunSynthesis`) | nyaris 0 token berbayar |

Pola hemat maksimal: Gemini menyusun rencana + tasks.json → worker jalan → Claude hanya dipanggil untuk memverifikasi P0 dan menulis perubahan kritis.

## 3. Ukuran tugas worker yang baik
- 1 worker = 1 layer/folder, ≤ ~60 file relevan, 1 pertanyaan jelas.
- Prompt menyebut **apa yang dicari** + **kriteria P0/P1/P2**, bukan "audit semuanya".
- Model gratis lebih andal dengan scope sempit; jika `sebagian`, pecah lagi.

## 4. Prompt siap pakai

### Memulai di Antigravity (Gemini) atau Claude Code
```text
Pakai skill agent-orchestra sebagai Conductor. Tujuan: <tujuan>.
Jangan membaca codebase sendiri dulu. Buat .orchestra/tasks.json dari examples/tasks-jagapadi-template.json
(2–5 worker, scope sempit), jalankan -DryRun lalu run-orchestra.ps1 -MaxParallel 2.
Setelah selesai baca digest.md saja, verifikasi butir P0 dengan grep/baca rentang baris, lalu beri keputusan ringkas.
```

### Delegasi ke worker IDE
```text
Pakai skill agent-orchestra sebagai Conductor. Buat kartu board untuk: <daftar pekerjaan>,
assignee: T01=kilo, T02=cline, T03=copilot. Beri tahu saya kalimat yang harus saya ketik di tiap IDE.
```

### Di IDE worker (Kilo/Cline/Copilot/Trae/Qoder/Kiro)
```text
kerjakan kartu T01
```

### Lanjutkan setelah worker IDE selesai
```text
Jalankan board.ps1 -Action status dan -Action digest, baca .orchestra/results/digest.md, verifikasi P0, lanjutkan.
```
