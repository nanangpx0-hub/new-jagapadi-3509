"""Definisi tool per agen. Setiap tool = satu GET ke endpoint JAGAPADI yang sudah ada.

Tool sengaja tipis: tidak ada perhitungan statistik di sini. Angka berasal dari
API (deterministik, dapat diaudit); LLM hanya memilih tool dan merangkai jawaban.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import date, timedelta
from typing import Any, Awaitable, Callable

from .jagapadi_client import JagapadiClient

ToolFunc = Callable[..., Awaitable[dict[str, Any]]]

REPORT_TYPES = ["pest", "irrigation", "fertilizer", "harvest", "weather", "equipment"]
# Nilai berbahasa Indonesia yang ditawarkan ke LLM -> kode domain di API.
JENIS_LAPORAN = {
    "hama": "pest", "opt": "pest", "irigasi": "irrigation", "pupuk": "fertilizer", "panen": "harvest",
    "ubinan": "harvest", "cuaca": "weather", "alsintan": "equipment",
}


@dataclass
class Tool:
    name: str
    description: str
    properties: dict[str, dict[str, Any]]
    func: ToolFunc
    required: tuple[str, ...] = ()
    source: str = "JAGAPADI"
    chain: bool = False  # True: tool pencarian (mis. daftar kode) -> boleh lanjut ke tool lain

    def to_openai(self) -> dict[str, Any]:
        return {
            "type": "function",
            "function": {
                "name": self.name,
                "description": self.description,
                "parameters": {
                    "type": "object",
                    "properties": self.properties,
                    "required": list(self.required),
                },
            },
        }


def _s(desc: str, **extra: Any) -> dict[str, Any]:
    return {"type": "string", "description": desc, **extra}


def _i(desc: str, **extra: Any) -> dict[str, Any]:
    return {"type": "integer", "description": desc, **extra}


KECAMATAN = _s("Nama kecamatan di Kabupaten Jember, mis. 'Ambulu'. Kosongkan untuk seluruh kabupaten.")
TANGGAL_DARI = _s("Tanggal awal format YYYY-MM-DD (opsional).")
TANGGAL_SAMPAI = _s("Tanggal akhir format YYYY-MM-DD (opsional).")


def _int(v: Any) -> int | None:
    if v in (None, ""):
        return None
    try:
        return int(v)
    except (TypeError, ValueError):
        return None


def build_tools(client: JagapadiClient) -> dict[str, list[Tool]]:
    """Kembalikan tool per id agen; semua terikat pada token penanya."""

    async def district_id(kecamatan: str | None) -> int | None:
        row = await client.resolve_district(kecamatan)
        return int(row["id"]) if row else None

    # ---------- Cuaca & iklim ----------
    async def prakiraan_cuaca_bmkg(kecamatan: str | None = None, hari: Any = None) -> dict[str, Any]:
        return await client.get("/v1/reference/bmkg/forecast", {"district_id": await district_id(kecamatan), "days": _int(hari)})

    async def peringatan_dini_bmkg(kecamatan: str | None = None, riwayat: bool | None = None) -> dict[str, Any]:
        return await client.get("/v1/reference/bmkg/alerts", {"district_id": await district_id(kecamatan), "riwayat": riwayat})

    async def riwayat_iklim(kecamatan: str | None = None, dari: str | None = None, sampai: str | None = None, interval: str | None = None) -> dict[str, Any]:
        return await client.get(
            "/v1/reference/climate/series",
            {"district_id": await district_id(kecamatan), "from": dari, "to": sampai, "interval": interval},
        )

    # ---------- Harga & inflasi ----------
    async def daftar_komoditas_harga() -> dict[str, Any]:
        body = await client.get("/v1/reference/prices/items")
        rows = [
            {"kode": r.get("kode"), "nama": r.get("item_name"), "satuan": r.get("unit"), "dari": r.get("dari"), "sampai": r.get("sampai")}
            for r in (body.get("data") or [])
        ]
        return {"data": rows, "meta": body.get("meta")}

    async def deret_harga(kode: str, dari: str | None = None, sampai: str | None = None, interval: str | None = None) -> dict[str, Any]:
        if not dari and not sampai:
            # Tanpa periode → 12 bulan terakhir (API default-nya seluruh riwayat sejak 2018).
            dari = (date.today() - timedelta(days=365)).isoformat()
        return await client.get("/v1/reference/prices/series", {"kode": kode, "from": dari, "to": sampai, "interval": interval})

    async def inflasi_jember(dari_tahun: Any = None, sampai_tahun: Any = None, tahunan: bool | None = None) -> dict[str, Any]:
        return await client.get(
            "/v1/reference/inflation/series", {"from": _int(dari_tahun), "to": _int(sampai_tahun), "tahunan": tahunan}
        )

    # ---------- Laporan lapangan / OPT ----------
    async def metrik_laporan(jenis: str | None = None, kecamatan: str | None = None, tahun: Any = None, bulan: Any = None, triwulan: Any = None) -> dict[str, Any]:
        return await client.get(
            "/reports/metrics",
            {
                "report_type": jenis if jenis in REPORT_TYPES else JENIS_LAPORAN.get(str(jenis or "").lower()),
                "district_id": await district_id(kecamatan),
                "year": _int(tahun),
                "month": _int(bulan),
                "quarter": _int(triwulan),
            },
        )

    async def kluster_hama(hari: Any = None) -> dict[str, Any]:
        return await client.get("/reports/pest-clusters", {"days": _int(hari)})

    # ---------- Fenomena BPS / KSA ----------
    async def tren_fenomena(tahun: Any = None, komoditas: str | None = None, kecamatan: str | None = None) -> dict[str, Any]:
        return await client.get(
            "/phenomena/trend", {"year": _int(tahun), "commodity": komoditas, "district_id": await district_id(kecamatan)}
        )

    async def fenomena_pdrb(triwulan: Any, tahun: Any = None) -> dict[str, Any]:
        return await client.get("/v1/phenomena/pdrb", {"quarter": _int(triwulan), "year": _int(tahun)})

    async def data_ksa(tahun: Any = None, bulan: Any = None, komoditas: str | None = None, kecamatan: str | None = None) -> dict[str, Any]:
        row = await client.resolve_district(kecamatan)
        return await client.get(
            "/v1/reference/ksa",
            {"tahun": _int(tahun), "bulan": _int(bulan), "komoditas": komoditas, "kecamatan": row["code"] if row else None},
        )

    return {
        "agen-cuaca-iklim": [
            Tool("prakiraan_cuaca_bmkg", "Prakiraan cuaca BMKG 1-3 hari ke depan per kecamatan.",
                 {"kecamatan": KECAMATAN, "hari": _i("Jumlah hari prakiraan 1-3.")}, prakiraan_cuaca_bmkg, source="BMKG"),
            Tool("peringatan_dini_bmkg", "Peringatan dini cuaca ekstrem BMKG yang berlaku untuk Jember.",
                 {"kecamatan": KECAMATAN, "riwayat": {"type": "boolean", "description": "true untuk menyertakan peringatan yang sudah lewat."}},
                 peringatan_dini_bmkg, source="BMKG"),
            Tool("riwayat_iklim", "Data cuaca historis (curah hujan, suhu) harian/bulanan estimasi ERA5.",
                 {"kecamatan": KECAMATAN, "dari": TANGGAL_DARI, "sampai": TANGGAL_SAMPAI,
                  "interval": _s("harian atau bulanan", enum=["harian", "bulanan"])}, riwayat_iklim, source="ERA5/Open-Meteo"),
        ],
        "agen-harga-inflasi": [
            Tool("daftar_komoditas_harga", "Daftar komoditas harga bahan pokok yang tersedia beserta kodenya. Panggil dulu bila kode belum diketahui.",
                 {}, daftar_komoditas_harga, source="SISKAPERBAPO", chain=True),
            Tool("deret_harga", "Deret harga konsumen bahan pokok Jember untuk satu kode komoditas.",
                 {"kode": _s("Kode komoditas, contoh: beras_medium"), "dari": TANGGAL_DARI, "sampai": TANGGAL_SAMPAI,
                  "interval": _s("harian atau bulanan", enum=["harian", "bulanan"])},
                 deret_harga, required=("kode",), source="SISKAPERBAPO"),
            Tool("inflasi_jember", "Inflasi dan IHK Kabupaten Jember dari WebAPI BPS.",
                 {"dari_tahun": _i("Tahun awal."), "sampai_tahun": _i("Tahun akhir."),
                  "tahunan": {"type": "boolean", "description": "true untuk inflasi tahunan (y-on-y)."}},
                 inflasi_jember, source="BPS"),
        ],
        "agen-laporan-lapangan": [
            Tool("metrik_laporan", "Rekap jumlah laporan lapangan per status dan luas serangan OPT.",
                 {"jenis": _s("Jenis laporan; kosongkan untuk semua.", enum=list(JENIS_LAPORAN)), "kecamatan": KECAMATAN,
                  "tahun": _i("Tahun."), "bulan": _i("Bulan 1-12."), "triwulan": _i("Triwulan 1-4.")},
                 metrik_laporan),
            Tool("kluster_hama", "Kluster/titik panas serangan hama terbaru (peringatan dini ledakan OPT).",
                 {"hari": _i("Jendela waktu dalam hari ke belakang, 1-365.")}, kluster_hama),
        ],
        "agen-fenomena-bps": [
            Tool("tren_fenomena", "Tren bulanan fenomena pertanian (luas terdampak, panen) vs tahun sebelumnya.",
                 {"tahun": _i("Tahun."), "komoditas": _s("Komoditas, mis. padi."), "kecamatan": KECAMATAN}, tren_fenomena),
            Tool("fenomena_pdrb", "Template fenomena pendukung PDRB Lapangan Usaha A per triwulan.",
                 {"triwulan": _i("Triwulan 1-4."), "tahun": _i("Tahun.")}, fenomena_pdrb, required=("triwulan",)),
            Tool("data_ksa", "Data KSA bulanan (luas panen/puso) per kecamatan. Perhatikan label SIMULASI bila ada.",
                 {"tahun": _i("Tahun."), "bulan": _i("Bulan 1-12."), "komoditas": _s("Komoditas, mis. padi."), "kecamatan": KECAMATAN},
                 data_ksa, source="KSA BPS"),
        ],
    }
