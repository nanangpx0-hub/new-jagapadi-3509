"""Verifikasi angka deterministik: setiap angka di jawaban LLM harus ada di data sumber.

Model kecil bisa salah menyalin angka (teruji: Rp12.060 ditulis "Rp 1.206.000").
Untuk data statistik itu tidak bisa ditoleransi, jadi jawaban yang memuat angka
tanpa padanan di hasil tool diberi peringatan eksplisit.
"""

from __future__ import annotations

import re

# Angka dalam teks bebas: 12.060 | 1.206.000 | 2,1 | 2.1 | 13,500.25 | 89
_TEXT_NUM = re.compile(r"(?<![\d.,])-?\d{1,3}(?:[.,]\d{3})+(?:[.,]\d+)?(?![\d])|(?<![\d.,])-?\d+(?:[.,]\d+)?(?![\d])")
_DATA_NUM = re.compile(r"-?\d+(?:\.\d+)?")

# Bilangan bulat kecil (tanggal, bulan, triwulan, jumlah hari) terlalu umum untuk diverifikasi.
SMALL_INT_MAX = 31


def parse_text_number(token: str) -> float | None:
    t = token
    if "." in t and "," in t:
        # Pemisah terakhir = desimal.
        if t.rfind(",") > t.rfind("."):
            t = t.replace(".", "").replace(",", ".")  # 13.500,25 (id)
        else:
            t = t.replace(",", "")  # 13,500.25 (en)
    elif re.fullmatch(r"-?\d{1,3}(?:\.\d{3})+", t):
        t = t.replace(".", "")  # 12.060 / 1.206.000 → ribuan
    elif re.fullmatch(r"-?\d{1,3}(?:,\d{3})+", t):
        t = t.replace(",", "")  # 12,060 → ribuan (en)
    else:
        t = t.replace(",", ".")  # 2,1 → 2.1
    try:
        return float(t)
    except ValueError:
        return None


def data_numbers(texts: list[str]) -> list[float]:
    out: list[float] = []
    for text in texts:
        out.extend(float(m) for m in _DATA_NUM.findall(text))
    return out


def unverified_numbers(answer: str, sources: list[str], question: str = "") -> list[str]:
    """Kembalikan token angka di `answer` yang tidak ada padanannya di `sources`/`question`."""
    known = data_numbers(sources) + [n for n in (parse_text_number(t) for t in _TEXT_NUM.findall(question)) if n is not None]
    bad: list[str] = []
    for token in _TEXT_NUM.findall(answer):
        value = parse_text_number(token)
        if value is None:
            continue
        if value.is_integer() and abs(value) <= SMALL_INT_MAX:
            continue
        tol = max(0.051, abs(value) * 0.005)  # toleransi pembulatan ±0,5%
        if not any(abs(value - k) <= tol for k in known):
            bad.append(token)
    return list(dict.fromkeys(bad))
