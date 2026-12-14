package id.my.jagapadi.lapangan.core

import android.content.Context
import java.io.File
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer

/** Data referensi: ambil dari server, jatuh ke salinan di perangkat saat offline. */
class ReferenceRepository(private val api: ApiClient, private val dir: File) {
    suspend fun districts(): List<District> = cached("districts", District.serializer()) { api.districts() }
    suspend fun villages(districtId: Long): List<Village> = cached("villages-$districtId", Village.serializer()) { api.villages(districtId) }
    suspend fun sls(villageId: Long): List<Sls> = cached("sls-$villageId", Sls.serializer()) { api.sls(villageId) }
    suspend fun opts(): List<Opt> = cached("opts", Opt.serializer()) { api.opts() }
    suspend fun commodities(): List<Commodity> = cached("commodities", Commodity.serializer()) { api.commodities() }

    /** Fase tanaman per komoditas; bila belum pernah diambil, pakai daftar bawaan. Tidak pernah melempar ApiException. */
    suspend fun cropPhases(commodity: String): List<CropPhase> {
        val phases = try {
            cached("phases-$commodity", CropPhase.serializer()) { api.cropPhases(commodity) }
        } catch (e: ApiException) {
            emptyList()
        }
        return phases.ifEmpty { CropPhases.fallback(commodity) }
    }

    /** Unduh referensi wajib agar form bisa dipakai tanpa sinyal. Aman dipanggil berulang. */
    suspend fun prefetch() {
        bestEffort { opts() }
        bestEffort { commodities() }
        bestEffort {
            for (district in districts()) {
                if (!file("villages-${district.id}").exists()) bestEffort { villages(district.id) }
            }
        }
    }

    /** Gagal satu tidak menghentikan unduhan lain; dicoba lagi saat aplikasi dibuka berikutnya. */
    private suspend fun bestEffort(block: suspend () -> Unit) {
        try {
            block()
        } catch (e: ApiException) {
            // Sengaja diabaikan.
        }
    }

    private suspend fun <T> cached(key: String, item: KSerializer<T>, fetch: suspend () -> List<T>): List<T> {
        val serializer = ListSerializer(item)
        return try {
            fetch().also { data ->
                withContext(Dispatchers.IO) {
                    dir.mkdirs()
                    file(key).writeText(AppJson.encodeToString(serializer, data))
                }
            }
        } catch (e: ApiException) {
            withContext(Dispatchers.IO) {
                runCatching { AppJson.decodeFromString(serializer, file(key).readText()) }.getOrNull()
            } ?: throw e
        }
    }

    private fun file(key: String) = File(dir, "$key.json")
}

@Serializable
data class KamusNilai(val kode: String, val label: String)

@Serializable
private data class KamusVariabel(val nilai: List<KamusNilai> = emptyList())

@Serializable
private data class KamusFile(val variabel: Map<String, KamusVariabel>)

/** Kode baku dari apps/api/config/kamus.php (assets/kamus.json, hasil `php artisan kamus:export`). */
class Kamus(json: String) {
    private val data = AppJson.decodeFromString(KamusFile.serializer(), json).variabel

    /** Contoh kunci: "pest_detail.intensity_level", "followup.control_method". */
    fun options(key: String): List<KamusNilai> = data[key]?.nilai.orEmpty()

    fun label(key: String, code: String?): String =
        if (code.isNullOrEmpty()) "—" else options(key).find { it.kode == code }?.label ?: code

    companion object {
        fun load(context: Context) = Kamus(context.assets.open("kamus.json").bufferedReader().use { it.readText() })
    }
}

object Labels {
    /** Jenis yang boleh dibuat petugas; Panen hanya untuk laporan lama. */
    val creatableTypes = listOf("pest", "irrigation", "fertilizer", "weather", "equipment")
    private val types = mapOf(
        "pest" to "Hama & Penyakit",
        "irrigation" to "Irigasi",
        "fertilizer" to "Pupuk",
        "harvest" to "Panen",
        "weather" to "Cuaca",
        "equipment" to "Alat & Sarana",
    )
    val crops = listOf(
        "padi" to "Padi",
        "jagung" to "Jagung",
        "kedelai" to "Kedelai",
        "ubi_kayu" to "Ubi Kayu",
        "ubi_jalar" to "Ubi Jalar",
    )
    val optCategories = listOf("hama" to "Hama", "penyakit" to "Penyakit", "gulma" to "Gulma")
    val statuses = listOf("Draf", "Submitted", "Ditolak", "Diverifikasi", "Diarsipkan")

    fun type(code: String?): String = types[code] ?: code ?: "—"
    fun status(code: String): String = if (code == "Submitted") "Dikirim" else code
    fun crop(code: String?): String = crops.find { it.first == code }?.second ?: code ?: "—"
}

object CropPhases {
    private val data = mapOf(
        "padi" to listOf(
            CropPhase("persemaian", "Persemaian"),
            CropPhase("vegetatif_awal", "Vegetatif Awal (Anakan Aktif)"),
            CropPhase("anakan_maksimum", "Anakan Maksimum"),
            CropPhase("primordia_bunting", "Primordia / Bunting"),
            CropPhase("berbunga", "Berbunga"),
            CropPhase("pemasakan", "Pemasakan (Masak Susu – Kuning)"),
            CropPhase("panen", "Masak Penuh / Panen"),
        ),
        "jagung" to listOf(
            CropPhase("vegetatif_awal", "Vegetatif Awal (VE–V6)"),
            CropPhase("vegetatif_akhir", "Vegetatif Akhir (V7–VT)"),
            CropPhase("berbunga", "Berbunga / Keluar Rambut (R1)"),
            CropPhase("pengisian_biji", "Pengisian Biji (R2–R4)"),
            CropPhase("panen", "Masak Fisiologis / Panen (R5–R6)"),
        ),
        "kedelai" to listOf(
            CropPhase("vegetatif", "Vegetatif (VE–Vn)"),
            CropPhase("berbunga", "Berbunga (R1–R2)"),
            CropPhase("pembentukan_polong", "Pembentukan Polong (R3–R4)"),
            CropPhase("pengisian_biji", "Pengisian Biji (R5–R6)"),
            CropPhase("panen", "Pemasakan / Panen (R7–R8)"),
        ),
        "cabai" to listOf(
            CropPhase("persemaian", "Persemaian"),
            CropPhase("vegetatif", "Vegetatif"),
            CropPhase("berbunga", "Berbunga"),
            CropPhase("pembentukan_buah", "Pembentukan Buah"),
            CropPhase("panen", "Panen"),
        ),
    )
    private val other = listOf(
        CropPhase("vegetatif", "Vegetatif"),
        CropPhase("generatif", "Generatif"),
        CropPhase("panen", "Panen"),
    )

    fun fallback(commodity: String): List<CropPhase> = data[commodity] ?: other
}
