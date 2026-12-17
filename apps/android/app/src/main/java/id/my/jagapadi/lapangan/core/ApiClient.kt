package id.my.jagapadi.lapangan.core

import android.util.Log
import id.my.jagapadi.lapangan.BuildConfig
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.DeserializationStrategy
import kotlinx.serialization.SerializationException
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.put
import kotlinx.serialization.serializer
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody

/** Galat dari API. [status] = 0 berarti jaringan/timeout (belum ada jawaban server). */
class ApiException(val status: Int, override val message: String) : Exception(message) {
    val isNetwork: Boolean get() = status == 0
}

/** Klien REST JAGAPADI (token Bearer Sanctum). Semua fungsi melempar [ApiException] bila gagal. */
class ApiClient(
    private val baseUrl: () -> String,
    private val token: () -> String?,
    private val onUnauthorized: (tokenUsed: String) -> Unit = {},
    private val http: OkHttpClient = defaultHttp(),
) {
    // ---------- Autentikasi ----------
    suspend fun login(email: String, password: String): LoginResponse =
        send("POST", url("/api/auth/login"), jsonBody(buildJsonObject { put("email", email); put("password", password); put("client", "android") }), bearer = null)

    suspend fun me(): User = get<MeResponse>("/api/auth/me").user

    /** Cabut token di server; isi [bearer] bila tokennya tidak tersimpan sebagai sesi. */
    suspend fun logout(bearer: String? = token()) { send<JsonObject>("POST", url("/api/auth/logout"), emptyBody(), bearer) }

    /** [theme]: sawah | white | dark */
    suspend fun setTheme(theme: String) {
        send<JsonObject>("PUT", url("/api/auth/theme"), jsonBody(buildJsonObject { put("theme_preference", theme) }))
    }

    suspend fun changePassword(current: String, new: String) {
        send<JsonObject>("POST", url("/api/auth/change-password"), jsonBody(buildJsonObject {
            put("current_password", current); put("password", new); put("password_confirmation", new)
        }))
    }

    // ---------- Referensi ----------
    suspend fun districts(): List<District> = get<Envelope<List<District>>>("/api/districts").data
    suspend fun villages(districtId: Long): List<Village> = get<Envelope<List<Village>>>("/api/districts/$districtId/villages").data
    suspend fun sls(villageId: Long): List<Sls> = get<Envelope<List<Sls>>>("/api/villages/$villageId/sls").data
    suspend fun locate(lat: Double, lng: Double): LocateResult =
        get<Envelope<LocateResult>>("/api/regions/locate", mapOf("latitude" to lat.toString(), "longitude" to lng.toString())).data
    suspend fun opts(): List<Opt> = get<Envelope<List<Opt>>>("/api/opts").data
    suspend fun commodities(): List<Commodity> = get<Envelope<List<Commodity>>>("/api/v1/reference/commodities").data
    suspend fun cropPhases(commodity: String): List<CropPhase> =
        get<Envelope<List<CropPhase>>>("/api/v1/reference/crop-phases", mapOf("commodity" to commodity)).data

    // ---------- Laporan ----------
    suspend fun reports(
        status: String? = null,
        type: String? = null,
        page: Int = 1,
        perPage: Int = 10,
        hasCoordinates: Boolean = false,
        mine: Boolean = false,
        verifiedOnly: Boolean = false,
    ): Page<Report> = get("/api/reports", buildMap {
        status?.let { put("status", it) }
        type?.let { put("report_type", it) }
        put("page", page.toString())
        put("per_page", perPage.toString())
        if (hasCoordinates) put("has_coordinates", "1")
        if (mine) put("mine", "1")
        if (verifiedOnly) put("verified_only", "1")
    })

    suspend fun report(id: Long): Report = get<Envelope<Report>>("/api/reports/$id").data

    /** [mine]: hanya laporan buatan sendiri (pengawas melihat semua laporan bila false). */
    suspend fun metrics(mine: Boolean = false): ReportMetrics =
        get<Envelope<ReportMetrics>>("/api/reports/metrics", if (mine) mapOf("mine" to "1") else emptyMap()).data

    /** Idempoten lewat `client_uuid` di [payload]: kirim ulang tidak menggandakan laporan. `action` = draft|submit. */
    suspend fun createReport(payload: JsonObject, photos: List<File>): Report {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart("payload", payload.toString())
        photos.forEachIndexed { i, f -> body.addFormDataPart("photos[]", "photo-${i + 1}.jpg", f.asRequestBody(JPEG)) }
        return send<Envelope<Report>>("POST", url("/api/reports"), body.build()).data
    }

    suspend fun updateReport(id: Long, payload: JsonObject) {
        send<JsonObject>("PUT", url("/api/reports/$id"), jsonBody(payload))
    }

    suspend fun uploadReportPhoto(id: Long, photo: File): ReportPhoto {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart("photo", "photo.jpg", photo.asRequestBody(JPEG)).build()
        return send<Envelope<ReportPhoto>>("POST", url("/api/reports/$id/photos"), body).data
    }

    /**
     * Hanya saat laporan Draf/Ditolak. 404 berarti sudah terhapus pada percobaan sebelumnya, atau server
     * belum mendukung hapus foto; keduanya dibedakan supaya foto lama tidak tertinggal diam-diam.
     */
    suspend fun deleteReportPhoto(id: Long, photoId: Long) {
        try {
            send<JsonObject>("DELETE", url("/api/reports/$id/photos/$photoId"), null)
        } catch (e: ApiException) {
            if (e.status != 404) throw e
            if (report(id).photos.any { it.id == photoId }) throw ApiException(404, "Server belum mendukung penghapusan foto. Hubungi admin.")
        }
    }

    suspend fun submitReport(id: Long) { send<JsonObject>("POST", url("/api/reports/$id/submit"), emptyBody()) }

    /** Validasi (khusus pemegang izin `reports.verify`). */
    suspend fun verifyReport(id: Long, notes: String) {
        send<JsonObject>("POST", url("/api/reports/$id/verify"), jsonBody(buildJsonObject { if (notes.isNotBlank()) put("notes", notes.trim()) }))
    }

    /** [reason] wajib, minimal 5 karakter. */
    suspend fun rejectReport(id: Long, reason: String) {
        send<JsonObject>("POST", url("/api/reports/$id/reject"), jsonBody(buildJsonObject { put("reason", reason.trim()) }))
    }

    suspend fun deleteReport(id: Long) { send<JsonObject>("DELETE", url("/api/reports/$id"), null) }

    suspend fun addFollowup(reportId: Long, payload: JsonObject): Followup =
        send<Envelope<Followup>>("POST", url("/api/reports/$reportId/followups"), jsonBody(payload)).data

    // ---------- Usulan OPT & notifikasi ----------
    suspend fun optProposals(): List<OptProposal> = get<Envelope<List<OptProposal>>>("/api/opt-proposals").data

    /** [fields]: name (wajib), scientific_name, local_name, category, target_crop, attack_signs, description. */
    suspend fun createOptProposal(fields: Map<String, String>, photo: File): OptProposal {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
        fields.filterValues { it.isNotBlank() }.forEach { (k, v) -> body.addFormDataPart(k, v.trim()) }
        body.addFormDataPart("photo", "foto-opt.jpg", photo.asRequestBody(JPEG))
        return send<Envelope<OptProposal>>("POST", url("/api/opt-proposals"), body.build()).data
    }

    suspend fun notifications(): NotificationList = get("/api/notifications")
    suspend fun readNotification(id: Long) { send<JsonObject>("POST", url("/api/notifications/$id/read"), emptyBody()) }
    suspend fun readAllNotifications() { send<JsonObject>("POST", url("/api/notifications/read-all"), emptyBody()) }

    // ---------- URL berkas ----------
    /** Foto laporan (`reports/..webp`) -> URL penuh. */
    fun photoUrl(filePath: String): String = "${baseUrl().trimEnd('/')}/storage/${filePath.trimStart('/')}"

    /** URL relatif dari API (mis. `/storage/..` atau `/opt/foto/..`) -> URL penuh. */
    fun absoluteUrl(path: String): String =
        if (path.startsWith("http")) path else "${baseUrl().trimEnd('/')}/${path.trimStart('/')}"

    // ---------- Internal ----------
    private suspend inline fun <reified T> get(path: String, query: Map<String, String> = emptyMap()): T =
        send("GET", url(path, query), null)

    private suspend inline fun <reified T> send(method: String, url: HttpUrl, body: RequestBody?, bearer: String? = token()): T =
        execute(method, url, body, bearer, serializer<T>())

    private fun url(path: String, query: Map<String, String> = emptyMap()): HttpUrl {
        val base = (baseUrl().trimEnd('/') + path).toHttpUrlOrNull() ?: throw ApiException(0, "Alamat server tidak valid.")
        return base.newBuilder().apply { query.forEach { (k, v) -> addQueryParameter(k, v) } }.build()
    }

    private suspend fun <T> execute(
        method: String,
        url: HttpUrl,
        body: RequestBody?,
        used: String?,
        strategy: DeserializationStrategy<T>,
    ): T = withContext(Dispatchers.IO) {
        val request = Request.Builder().url(url).method(method, body).header("Accept", "application/json")
            .apply { used?.let { header("Authorization", "Bearer $it") } }.build()
        try {
            http.newCall(request).execute().use { response ->
                val text = response.body?.string().orEmpty()
                if (!response.isSuccessful) {
                    if (response.code == 401 && used != null) onUnauthorized(used)
                    throw ApiException(response.code, errorMessage(response.code, text))
                }
                AppJson.decodeFromString(strategy, text)
            }
        } catch (e: IOException) {
            if (BuildConfig.DEBUG) Log.w(TAG, "$method ${url.encodedPath}: $e")
            throw ApiException(0, "Tidak dapat terhubung ke server. Periksa koneksi internet Anda.")
        } catch (e: SerializationException) {
            if (BuildConfig.DEBUG) Log.w(TAG, "$method ${url.encodedPath}: $e")
            throw ApiException(-1, "Jawaban server tidak dikenali.")
        }
    }

    private fun emptyBody() = ByteArray(0).toRequestBody(null)
    private fun jsonBody(json: JsonObject) = json.toString().toRequestBody(JSON)

    companion object {
        private const val TAG = "JagapadiApi"
        private val JSON = "application/json".toMediaType()
        private val JPEG = "image/jpeg".toMediaType()

        fun defaultHttp(): OkHttpClient = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(60, TimeUnit.SECONDS)
            .writeTimeout(120, TimeUnit.SECONDS)
            .build()

        /** Ambil pesan validasi Laravel (`errors` lebih rinci daripada `message`). */
        internal fun errorMessage(code: Int, body: String): String {
            val json = runCatching { AppJson.parseToJsonElement(body) as JsonObject }.getOrNull()
            val details = (json?.get("errors") as? JsonObject)?.values
                ?.flatMap { value -> (value as? JsonArray)?.toList().orEmpty() }
                ?.mapNotNull { (it as? JsonPrimitive)?.contentOrNull }
                ?.distinct().orEmpty()
            return when {
                details.isNotEmpty() -> details.joinToString("\n")
                code == 401 -> "Sesi berakhir. Silakan masuk kembali."
                code >= 500 -> "Server sedang bermasalah (HTTP $code). Coba lagi nanti."
                else -> (json?.get("message") as? JsonPrimitive)?.contentOrNull ?: "Permintaan gagal (HTTP $code)."
            }
        }
    }
}
