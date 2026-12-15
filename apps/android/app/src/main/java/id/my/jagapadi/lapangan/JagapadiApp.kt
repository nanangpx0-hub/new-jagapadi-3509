package id.my.jagapadi.lapangan

import android.app.Application
import id.my.jagapadi.lapangan.core.ApiClient
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Kamus
import id.my.jagapadi.lapangan.core.LocationProvider
import id.my.jagapadi.lapangan.core.OutboxStore
import id.my.jagapadi.lapangan.core.OutboxSyncer
import id.my.jagapadi.lapangan.core.PhotoProcessor
import id.my.jagapadi.lapangan.core.ReferenceRepository
import id.my.jagapadi.lapangan.core.SessionStore
import id.my.jagapadi.lapangan.core.SyncWorker
import java.io.File
import org.osmdroid.config.Configuration

class JagapadiApp : Application() {
    lateinit var container: AppContainer
        private set

    override fun onCreate() {
        super.onCreate()
        container = AppContainer(this)
        // Wajib menurut kebijakan ubin OpenStreetMap: identitas aplikasi yang jelas.
        Configuration.getInstance().apply {
            userAgentValue = packageName
            osmdroidBasePath = File(cacheDir, "osmdroid")
            osmdroidTileCache = File(cacheDir, "osmdroid/tiles")
        }
    }
}

/** Satu-satunya tempat merakit dependensi; layar mengaksesnya lewat LocalApp.current. */
class AppContainer(private val app: Application) {
    val session = SessionStore(app)
    val api = ApiClient(
        baseUrl = { session.baseUrl },
        token = { session.session.value?.token },
        onUnauthorized = session::expire,
    )
    val reference = ReferenceRepository(api, File(app.filesDir, "reference"))
    val outbox = OutboxStore(File(app.filesDir, "outbox"))
    val syncer = OutboxSyncer(outbox) { payload, photos ->
        val report = api.createReport(payload, photos)
        // client_uuid yang sudah pernah masuk sebagai draf dikembalikan apa adanya oleh server,
        // tanpa menjalankan action=submit; kirim ulang secara eksplisit.
        val wantsSubmit = (payload["action"] as? kotlinx.serialization.json.JsonPrimitive)?.content == "submit"
        if (wantsSubmit && report.status == "Draf") api.submitReport(report.id)
        report
    }
    val photos = PhotoProcessor(app)
    val location = LocationProvider(app)
    val kamus by lazy { Kamus.load(app) }

    /** Masuk; hanya akun berperan petugas yang diterima, termasuk pengawas (petugas + operator). @throws ApiException */
    suspend fun signIn(email: String, password: String) {
        val result = api.login(email.trim(), password)
        if ("petugas" !in result.user.roles) {
            try {
                api.logout(result.token)
            } catch (e: ApiException) {
                // Token kedaluwarsa sendiri; yang penting tidak disimpan di perangkat.
            }
            throw ApiException(403, "Aplikasi ini khusus petugas lapangan. Peran lain silakan memakai versi web.")
        }
        result.user.themePreference?.let(session::setTheme)
        session.save(result.token, result.user)
        scheduleSync()
    }

    /** Keluar. Antrian laporan TIDAK dihapus; terkirim setelah pemiliknya masuk lagi. */
    suspend fun signOut() {
        try {
            api.logout()
        } catch (e: ApiException) {
            // Offline atau token sudah mati: sesi lokal tetap dihapus.
        }
        session.clear()
    }

    fun scheduleSync() = SyncWorker.schedule(app)
}
