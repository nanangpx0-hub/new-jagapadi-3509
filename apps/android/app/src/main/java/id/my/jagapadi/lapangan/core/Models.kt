package id.my.jagapadi.lapangan.core

import kotlinx.serialization.KSerializer
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.nullable
import kotlinx.serialization.builtins.serializer
import kotlinx.serialization.descriptors.SerialDescriptor
import kotlinx.serialization.encoding.Decoder
import kotlinx.serialization.encoding.Encoder
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonDecoder
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull

val AppJson: Json = Json {
    ignoreUnknownKeys = true
    explicitNulls = false
    coerceInputValues = true
    encodeDefaults = true
}

/** Kolom decimal Laravel bisa berupa angka atau string ("1.50"). */
object FlexDouble : KSerializer<Double?> {
    private val delegate = Double.serializer().nullable
    override val descriptor: SerialDescriptor = delegate.descriptor
    override fun deserialize(decoder: Decoder): Double? {
        val element = (decoder as? JsonDecoder)?.decodeJsonElement() ?: return delegate.deserialize(decoder)
        return (element as? JsonPrimitive)?.contentOrNull?.toDoubleOrNull()
    }
    override fun serialize(encoder: Encoder, value: Double?) = delegate.serialize(encoder, value)
}

private val VIEW_ALL_ROLES = setOf("superadmin", "admin", "operator", "statistisi")

@Serializable
data class User(
    val id: Long,
    val name: String,
    val email: String,
    val phone: String? = null,
    val nip: String? = null,
    @SerialName("must_change_password") val mustChangePassword: Boolean = false,
    @SerialName("theme_preference") val themePreference: String? = null,
    @SerialName("assigned_district_id") val assignedDistrictId: Long? = null,
    @SerialName("assigned_district") val assignedDistrict: District? = null,
    val roles: List<String> = emptyList(),
    val permissions: List<String> = emptyList(),
    val institution: String = "bps",
) {
    /** Pengawas KSA (petugas + operator): boleh memvalidasi laporan orang lain. */
    val canVerify: Boolean get() = "reports.verify" in permissions

    /** Akun dobel role (petugas + viewer): melihat laporan sendiri sekaligus laporan terverifikasi kabupaten. */
    val isOfficerAndViewer: Boolean get() = "petugas" in roles && "viewer" in roles && roles.none { it in VIEW_ALL_ROLES }

    /** Boleh memilih "Semua laporan" dan melihat peta laporan lintas pengguna. */
    val canSeeCrossUserReports: Boolean get() = canVerify || isOfficerAndViewer
}

@Serializable
data class District(
    val id: Long,
    val code: String,
    val name: String,
    @Serializable(FlexDouble::class) val latitude: Double? = null,
    @Serializable(FlexDouble::class) val longitude: Double? = null,
)

@Serializable
data class Village(
    val id: Long,
    @SerialName("district_id") val districtId: Long,
    val code: String,
    val name: String,
)

@Serializable
data class Sls(
    val id: Long,
    @SerialName("village_id") val villageId: Long,
    val idsls: String = "",
    val idsubsls: String? = null,
    val kdsubsls: String? = null,
    val code: String,
    val name: String,
) {
    /** "0047" untuk sub-SLS 00, "0047-02" untuk sub-SLS lain. */
    val displayCode: String get() = if (!kdsubsls.isNullOrEmpty() && kdsubsls != "00") "$code-$kdsubsls" else code
}

@Serializable
data class LocateResult(val district: District? = null, val village: Village? = null, val sls: Sls? = null)

@Serializable
data class Commodity(val code: String, val name: String)

@Serializable
data class CropPhase(val code: String, val label: String)

@Serializable
data class Opt(
    val id: Long,
    val code: String,
    val name: String,
    @SerialName("scientific_name") val scientificName: String? = null,
    @SerialName("local_name") val localName: String? = null,
    val category: String = "",
    @SerialName("danger_level") val dangerLevel: String? = null,
    @SerialName("target_crop") val targetCrop: String = "",
    @Serializable(FlexDouble::class) @SerialName("etl_reference") val etlReference: Double? = null,
    @SerialName("etl_unit") val etlUnit: String? = null,
    val description: String? = null,
    @SerialName("attack_signs") val attackSigns: String? = null,
    val management: String? = null,
    @SerialName("photo_url") val photoUrl: String? = null,
    @SerialName("photo_credit") val photoCredit: String? = null,
    @SerialName("photo_license") val photoLicense: String? = null,
)

@Serializable
data class Person(val id: Long, val name: String)

@Serializable
data class OptProposal(
    val id: Long,
    val name: String,
    val category: String = "",
    @SerialName("target_crop") val targetCrop: String = "",
    /** Menunggu | Disetujui | Ditolak */
    val status: String,
    @SerialName("review_notes") val reviewNotes: String? = null,
    @SerialName("photo_url") val photoUrl: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class AppNotification(
    val id: Long,
    val type: String = "",
    val title: String,
    val body: String? = null,
    @SerialName("report_id") val reportId: Long? = null,
    @SerialName("read_at") val readAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class ReportPhoto(val id: Long, @SerialName("file_path") val filePath: String, val caption: String? = null)

@Serializable
data class PestDetail(
    @SerialName("opt_id") val optId: Long? = null,
    @SerialName("crop_type") val cropType: String? = null,
    @SerialName("crop_age_days") val cropAgeDays: Int? = null,
    @SerialName("crop_phase") val cropPhase: String? = null,
    @SerialName("intensity_level") val intensityLevel: String? = null,
    @Serializable(FlexDouble::class) @SerialName("affected_area_ha") val affectedAreaHa: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("threatened_area_ha") val threatenedAreaHa: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("population_intensity") val populationIntensity: Double? = null,
    @SerialName("etl_unit") val etlUnit: String? = null,
    @SerialName("is_above_etl") val isAboveEtl: Boolean? = null,
    @SerialName("control_recommendation") val controlRecommendation: String? = null,
    val opt: Opt? = null,
)

@Serializable
data class IrrigationDetail(
    @SerialName("irrigation_area_name") val irrigationAreaName: String? = null,
    @SerialName("channel_type") val channelType: String? = null,
    @SerialName("physical_condition") val physicalCondition: String? = null,
    @SerialName("water_discharge_status") val waterDischargeStatus: String? = null,
    @Serializable(FlexDouble::class) @SerialName("service_area_ha") val serviceAreaHa: Double? = null,
    @SerialName("repair_status") val repairStatus: String? = null,
    @SerialName("action_taken") val actionTaken: String? = null,
)

@Serializable
data class FertilizerDetail(
    @SerialName("fertilizer_type") val fertilizerType: String? = null,
    @SerialName("availability_status") val availabilityStatus: String? = null,
)

@Serializable
data class HarvestDetail(
    val commodity: String? = null,
    val variety: String? = null,
    @Serializable(FlexDouble::class) @SerialName("harvest_area_ha") val harvestAreaHa: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("harvest_volume") val harvestVolume: Double? = null,
    @SerialName("volume_unit") val volumeUnit: String? = null,
    @Serializable(FlexDouble::class) @SerialName("farmer_price_per_kg") val farmerPricePerKg: Double? = null,
    @SerialName("yield_type") val yieldType: String? = null,
)

@Serializable
data class WeatherDetail(
    @SerialName("weather_condition") val weatherCondition: String? = null,
    @Serializable(FlexDouble::class) @SerialName("temperature_c") val temperatureC: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("humidity_pct") val humidityPct: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("rainfall_mm") val rainfallMm: Double? = null,
    @Serializable(FlexDouble::class) @SerialName("wind_speed_kmh") val windSpeedKmh: Double? = null,
    @SerialName("wind_direction") val windDirection: String? = null,
    @Serializable(FlexDouble::class) @SerialName("impacted_area_ha") val impactedAreaHa: Double? = null,
)

@Serializable
data class EquipmentDetail(
    @SerialName("equipment_category") val equipmentCategory: String? = null,
    @SerialName("equipment_name") val equipmentName: String? = null,
    @SerialName("unit_count") val unitCount: Int? = null,
    @SerialName("condition_status") val conditionStatus: String? = null,
    @SerialName("ownership_group") val ownershipGroup: String? = null,
)

@Serializable
data class Followup(
    val id: Long,
    @SerialName("action_date") val actionDate: String,
    @SerialName("control_method") val controlMethod: String,
    @Serializable(FlexDouble::class) @SerialName("controlled_area_ha") val controlledAreaHa: Double? = null,
    @SerialName("chemicals_or_agents_used") val chemicals: String? = null,
    @SerialName("outcome_status") val outcomeStatus: String,
    val notes: String? = null,
    val user: Person? = null,
)

@Serializable
data class StatusHistory(
    val id: Long,
    @SerialName("to_status") val toStatus: String,
    val notes: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    val actor: Person? = null,
)

@Serializable
data class Report(
    val id: Long,
    @SerialName("client_uuid") val clientUuid: String? = null,
    @SerialName("user_id") val userId: Long? = null,
    /** Pelapor. */
    val user: Person? = null,
    @SerialName("report_number") val reportNumber: String? = null,
    /** pest | irrigation | fertilizer | harvest | weather | equipment */
    @SerialName("report_type") val reportType: String,
    /** Draf | Submitted | Diverifikasi | Ditolak | Diarsipkan */
    val status: String,
    @SerialName("report_date") val reportDate: String? = null,
    @SerialName("event_date") val eventDate: String? = null,
    val commodity: String? = null,
    @SerialName("district_id") val districtId: Long,
    @SerialName("village_id") val villageId: Long? = null,
    @SerialName("sls_id") val slsId: Long? = null,
    @SerialName("location_name") val locationName: String? = null,
    @SerialName("address_detail") val addressDetail: String? = null,
    @Serializable(FlexDouble::class) val latitude: Double? = null,
    @Serializable(FlexDouble::class) val longitude: Double? = null,
    @SerialName("is_coordinate_mismatch") val isCoordinateMismatch: Boolean = false,
    val notes: String? = null,
    @SerialName("verification_notes") val verificationNotes: String? = null,
    val district: District? = null,
    val village: Village? = null,
    val sls: Sls? = null,
    @SerialName("pest_detail") val pestDetail: PestDetail? = null,
    @SerialName("irrigation_detail") val irrigationDetail: IrrigationDetail? = null,
    @SerialName("fertilizer_detail") val fertilizerDetail: FertilizerDetail? = null,
    @SerialName("harvest_detail") val harvestDetail: HarvestDetail? = null,
    @SerialName("weather_detail") val weatherDetail: WeatherDetail? = null,
    @SerialName("equipment_detail") val equipmentDetail: EquipmentDetail? = null,
    /** Hanya ada di endpoint detail. */
    val photos: List<ReportPhoto> = emptyList(),
    @SerialName("status_histories") val statusHistories: List<StatusHistory> = emptyList(),
    val followups: List<Followup> = emptyList(),
) {
    val isEditable: Boolean get() = status == "Draf" || status == "Ditolak"

    fun isOwnedBy(user: User): Boolean = userId == user.id

    /** Aturan server: laporan Submitted milik orang lain; laporan sendiri tidak boleh divalidasi sendiri. */
    fun canBeVerifiedBy(user: User): Boolean = user.canVerify && status == "Submitted" && !isOwnedBy(user)
}

@Serializable
data class ReportMetrics(
    val total: Int = 0,
    val submitted: Int = 0,
    val diverifikasi: Int = 0,
    val ditolak: Int = 0,
    val draf: Int = 0,
)

@Serializable
data class PageMeta(
    @SerialName("current_page") val currentPage: Int = 1,
    @SerialName("last_page") val lastPage: Int = 1,
    val total: Int = 0,
)

@Serializable
data class Page<T>(val data: List<T>, val meta: PageMeta = PageMeta())

@Serializable
data class Envelope<T>(val data: T)

@Serializable
data class NotificationList(val data: List<AppNotification>, @SerialName("unread_count") val unreadCount: Int = 0)

@Serializable
data class LoginResponse(val token: String, val user: User)

@Serializable
data class MeResponse(val user: User)
