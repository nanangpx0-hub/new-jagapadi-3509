package id.my.jagapadi.lapangan.core

import java.time.LocalDate
import java.time.temporal.ChronoUnit
import java.util.UUID
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonObjectBuilder
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonObject

/**
 * Isi form laporan. Angka disimpan sebagai teks apa adanya (boleh koma desimal) dan baru diubah saat [toPayload].
 * Nilai khusus jenis laporan ada di [detail]; kuncinya sama dengan nama kolom API (lihat [ReportFields]).
 */
@Serializable
data class ReportDraft(
    val clientUuid: String = UUID.randomUUID().toString(),
    val reportType: String? = null,
    val reportDate: String = LocalDate.now().toString(),
    val eventDate: String? = null,
    val districtId: Long? = null,
    val villageId: Long? = null,
    val slsId: Long? = null,
    val locationName: String = "",
    val addressDetail: String = "",
    val latitude: String = "",
    val longitude: String = "",
    val notes: String = "",
    val commodity: String? = null,
    val detail: Map<String, String> = emptyMap(),
) {
    operator fun get(key: String): String = detail[key].orEmpty()

    fun withDetail(key: String, value: String?): ReportDraft =
        copy(detail = if (value.isNullOrEmpty()) detail - key else detail + (key to value))

    /** Ganti jenis laporan membuang isian khusus jenis sebelumnya. */
    fun withType(type: String?): ReportDraft = when (type) {
        reportType -> this
        "pest" -> copy(reportType = type, detail = mapOf("crop_type" to "padi"))
        else -> copy(reportType = type, detail = emptyMap(), commodity = null)
    }

    /**
     * Kesalahan per field; kunci = nama field API ("district_id", "opt_id", ...) atau "photos".
     * Draf hanya mewajibkan jenis & kecamatan; [submit] menerapkan semua isian wajib.
     */
    fun validate(
        submit: Boolean,
        photoCount: Int,
        today: LocalDate = LocalDate.now(),
        requirePhoto: Boolean = false,
    ): Map<String, String> = buildMap {
        if (reportType == null) {
            this["report_type"] = "Pilih jenis laporan terlebih dahulu."
            return@buildMap
        }
        if (districtId == null) this["district_id"] = "Pilih kecamatan terlebih dahulu."
        checkDates(today)
        if (latitude.isBlank() != longitude.isBlank()) this["latitude"] = "Isi garis lintang dan bujur, atau kosongkan keduanya."
        checkNumber("latitude", latitude, -90.0, 90.0)
        checkNumber("longitude", longitude, -180.0, 180.0)
        for (field in ReportFields.of(reportType)) {
            val value = this@ReportDraft[field.key].trim()
            when {
                value.isEmpty() -> if (submit && field.required) this[field.key] = "Wajib diisi."
                field.kind == FieldKind.DECIMAL -> checkNumber(field.key, value, field.min, field.max)
                field.kind == FieldKind.INTEGER ->
                    if (value.toLongOrNull()?.let { it >= field.min && it <= field.max } != true) {
                        this[field.key] = "Isi bilangan bulat ${plain(field.min)}–${plain(field.max)}."
                    }
                value.length > field.maxLength -> this[field.key] = "Maksimal ${field.maxLength} karakter."
            }
        }
        if (photoCount > MAX_PHOTOS) this["photos"] = "Maksimal $MAX_PHOTOS foto per laporan."
        if (photoCount == 0 && (submit || requirePhoto)) {
            this["photos"] = "Minimal 1 foto bukti lapangan wajib dilampirkan."
        }
    }

    private fun MutableMap<String, String>.checkDates(today: LocalDate) {
        val report = runCatching { LocalDate.parse(reportDate) }.getOrNull()
        if (report == null || report.isAfter(today)) this["report_date"] = "Tanggal laporan tidak valid."
        val event = eventDate?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: return
        if (report == null) return
        if (event.isAfter(report)) this["event_date"] = "Tanggal kejadian tidak boleh setelah tanggal laporan."
        else if (ChronoUnit.DAYS.between(event, report) > MAX_EVENT_AGE_DAYS) {
            this["event_date"] = "Tanggal kejadian maksimal $MAX_EVENT_AGE_DAYS hari sebelum tanggal laporan."
        }
    }

    private fun MutableMap<String, String>.checkNumber(key: String, text: String, min: Double, max: Double) {
        if (text.isBlank()) return
        val number = parseNumber(text)
        if (number == null || number < min || number > max) this[key] = "Isi angka ${plain(min)} sampai ${plain(max)}."
    }

    /** Body POST /api/reports ([submit] null = body PUT tanpa client_uuid & action). Panggil setelah [validate]. */
    fun toPayload(submit: Boolean?): JsonObject = buildJsonObject {
        if (submit != null) {
            put("client_uuid", clientUuid)
            put("action", if (submit) "submit" else "draft")
        }
        put("report_type", reportType)
        put("report_date", reportDate)
        put("event_date", eventDate)
        put("district_id", districtId)
        put("village_id", villageId)
        put("sls_id", slsId)
        put("location_name", locationName.trim().ifEmpty { null })
        put("address_detail", addressDetail.trim().ifEmpty { null })
        put("latitude", parseNumber(latitude))
        put("longitude", parseNumber(longitude))
        put("notes", notes.trim().ifEmpty { null })
        put("commodity", if (reportType == "pest") this@ReportDraft["crop_type"] else commodity)
        val fields = ReportFields.of(reportType)
        // Panen lama: detailnya tidak bisa diubah di aplikasi ini, jadi tidak dikirim sama sekali.
        if (fields.isNotEmpty()) putJsonObject("${reportType}_detail") { fields.forEach { putField(it, submit == null) } }
    }

    private fun JsonObjectBuilder.putField(field: ReportField, includeEmpty: Boolean) {
        val value = this@ReportDraft[field.key].trim()
        when {
            // PUT: kirim null supaya isian opsional yang dikosongkan benar-benar terhapus.
            value.isEmpty() -> if (includeEmpty && !field.required) put(field.key, null as String?)
            field.kind == FieldKind.DECIMAL -> put(field.key, parseNumber(value))
            field.kind == FieldKind.INTEGER -> put(field.key, value.toLongOrNull())
            else -> put(field.key, value)
        }
    }

    companion object {
        const val MAX_PHOTOS = 5
        const val MAX_EVENT_AGE_DAYS = 45L

        /** "1,5" dan "1.5" -> 1.5; selain itu null. */
        fun parseNumber(text: String): Double? = text.trim().replace(',', '.').toDoubleOrNull()?.takeIf { it.isFinite() }

        internal fun plain(value: Double): String = java.math.BigDecimal.valueOf(value).stripTrailingZeros().toPlainString()

        /** Isi form dari laporan di server (untuk edit). */
        fun fromReport(report: Report): ReportDraft {
            val json = AppJson.encodeToJsonElement(Report.serializer(), report) as JsonObject
            return fromJson(json, report.clientUuid ?: UUID.randomUUID().toString())
        }

        /** Isi form dari payload yang masih di antrian. */
        fun fromPayload(payload: JsonObject): ReportDraft =
            fromJson(payload, payload.text("client_uuid") ?: UUID.randomUUID().toString())

        private fun fromJson(json: JsonObject, uuid: String): ReportDraft {
            val type = json.text("report_type")
            val detail = json["${type}_detail"] as? JsonObject
            return ReportDraft(
                clientUuid = uuid,
                reportType = type,
                reportDate = json.text("report_date")?.take(10) ?: LocalDate.now().toString(),
                eventDate = json.text("event_date")?.take(10),
                districtId = json.text("district_id")?.toLongOrNull(),
                villageId = json.text("village_id")?.toLongOrNull(),
                slsId = json.text("sls_id")?.toLongOrNull(),
                locationName = json.text("location_name").orEmpty(),
                addressDetail = json.text("address_detail").orEmpty(),
                latitude = json.text("latitude").orEmpty(),
                longitude = json.text("longitude").orEmpty(),
                notes = json.text("notes").orEmpty(),
                commodity = json.text("commodity"),
                detail = ReportFields.of(type).mapNotNull { field ->
                    detail?.text(field.key)?.let { value ->
                        field.key to if (field.kind == FieldKind.DECIMAL) value.toDoubleOrNull()?.let(::plain) ?: value else value
                    }
                }.toMap(),
            )
        }

        private fun JsonObject.text(key: String): String? =
            (this[key] as? kotlinx.serialization.json.JsonPrimitive)?.takeIf { it !is kotlinx.serialization.json.JsonNull }?.content
    }
}

enum class FieldKind { TEXT, LONG_TEXT, DECIMAL, INTEGER, KAMUS, OPT, CROP, CROP_PHASE, HIDDEN }

/** Satu isian khusus jenis laporan; layar form cukup menggambar daftar ini. */
data class ReportField(
    val key: String,
    val label: String,
    val kind: FieldKind,
    val required: Boolean = false,
    val min: Double = 0.0,
    val max: Double = 999_999.99,
    val maxLength: Int = 5000,
)

object ReportFields {
    private val fields: Map<String, List<ReportField>> = mapOf(
        "pest" to listOf(
            ReportField("opt_id", "Organisme Pengganggu Tumbuhan (OPT)", FieldKind.OPT, required = true),
            ReportField("crop_type", "Komoditas", FieldKind.CROP),
            ReportField("crop_phase", "Fase tanaman", FieldKind.CROP_PHASE),
            ReportField("crop_age_days", "Umur tanaman (hari)", FieldKind.INTEGER, min = 1.0, max = 36_500.0),
            ReportField("population_intensity", "Populasi terukur", FieldKind.DECIMAL),
            ReportField("etl_unit", "", FieldKind.HIDDEN),
            ReportField("intensity_level", "Intensitas serangan", FieldKind.KAMUS, required = true),
            ReportField("affected_area_ha", "Luas terserang (ha)", FieldKind.DECIMAL, required = true),
            ReportField("threatened_area_ha", "Luas populasi (ha)", FieldKind.DECIMAL),
        ),
        "irrigation" to listOf(
            ReportField("irrigation_area_name", "Nama daerah irigasi / saluran", FieldKind.TEXT, maxLength = 200),
            ReportField("channel_type", "Jenis saluran", FieldKind.KAMUS, required = true),
            ReportField("physical_condition", "Kondisi fisik", FieldKind.KAMUS, required = true),
            ReportField("water_discharge_status", "Status debit air", FieldKind.KAMUS, required = true),
            ReportField("service_area_ha", "Luas layanan (ha)", FieldKind.DECIMAL),
            ReportField("repair_status", "Status penanganan", FieldKind.KAMUS),
            ReportField("action_taken", "Tindakan / keterangan", FieldKind.LONG_TEXT),
        ),
        "fertilizer" to listOf(
            ReportField("fertilizer_type", "Jenis pupuk", FieldKind.KAMUS, required = true),
            ReportField("availability_status", "Ketersediaan", FieldKind.KAMUS),
        ),
        "weather" to listOf(
            ReportField("weather_condition", "Kondisi cuaca", FieldKind.KAMUS, required = true),
            ReportField("temperature_c", "Suhu (°C)", FieldKind.DECIMAL, min = 10.0, max = 45.0),
            ReportField("humidity_pct", "Kelembapan (%)", FieldKind.DECIMAL, max = 100.0),
            ReportField("rainfall_mm", "Curah hujan (mm)", FieldKind.DECIMAL, max = 9_999.99),
            ReportField("wind_speed_kmh", "Kecepatan angin (km/jam)", FieldKind.DECIMAL, max = 9_999.9),
            ReportField("wind_direction", "Arah angin", FieldKind.TEXT, maxLength = 50),
            ReportField("impacted_area_ha", "Luas terdampak (ha)", FieldKind.DECIMAL),
        ),
        "equipment" to listOf(
            ReportField("equipment_category", "Kategori alsintan", FieldKind.KAMUS, required = true),
            ReportField("equipment_name", "Nama alat/sarana", FieldKind.TEXT, required = true, maxLength = 200),
            ReportField("unit_count", "Jumlah unit", FieldKind.INTEGER, required = true, min = 1.0, max = 1_000_000.0),
            ReportField("condition_status", "Kondisi", FieldKind.KAMUS, required = true),
            ReportField("ownership_group", "Kelompok pemilik", FieldKind.TEXT, maxLength = 150),
        ),
    )

    /** Kosong untuk null dan "harvest". */
    fun of(type: String?): List<ReportField> = fields[type].orEmpty()

    /** Kunci kamus untuk field KAMUS, mis. "pest_detail.intensity_level". */
    fun kamusKey(type: String, field: ReportField): String = "${type}_detail.${field.key}"
}
