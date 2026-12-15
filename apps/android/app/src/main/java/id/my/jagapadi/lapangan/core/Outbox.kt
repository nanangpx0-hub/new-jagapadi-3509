package id.my.jagapadi.lapangan.core

import android.content.Context
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import id.my.jagapadi.lapangan.JagapadiApp
import java.io.File
import java.nio.file.Files
import java.nio.file.StandardCopyOption
import java.util.concurrent.TimeUnit
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull

enum class OutboxStatus { QUEUED, FAILED }

/** Satu laporan yang belum sampai ke server. [id] = client_uuid (kunci idempotensi di server). */
@Serializable
data class OutboxItem(
    val id: String,
    val ownerId: Long,
    /** Payload persis yang dikirim ke POST /api/reports, termasuk client_uuid dan action. */
    val payload: JsonObject,
    /** Nama berkas foto di folder item; pakai [OutboxStore.photos] untuk File-nya. */
    val photoNames: List<String>,
    val status: OutboxStatus = OutboxStatus.QUEUED,
    val attempts: Int = 0,
    val lastError: String? = null,
    val createdAt: Long,
) {
    /** Nilai field tingkat atas payload, mis. field("report_type"). */
    fun field(name: String): String? = (payload[name] as? JsonPrimitive)?.contentOrNull
}

/** Antrian berbasis berkas: outbox/<id>/item.json + foto. Tahan mati mendadak (tulis ke .tmp lalu rename). */
class OutboxStore(private val root: File) {
    private val _revision = MutableStateFlow(0)

    /** Naik setiap antrian berubah; kumpulkan untuk memuat ulang daftar. */
    val revision: StateFlow<Int> = _revision.asStateFlow()

    suspend fun list(ownerId: Long): List<OutboxItem> = withContext(Dispatchers.IO) {
        root.listFiles { f -> f.isDirectory }.orEmpty().mapNotNull { read(it) }
            .filter { it.ownerId == ownerId }.sortedBy { it.createdAt }
    }

    suspend fun get(id: String): OutboxItem? = withContext(Dispatchers.IO) { read(dir(id)) }

    fun photos(item: OutboxItem): List<File> = item.photoNames.map { File(dir(item.id), it) }

    /** Simpan (atau ganti) item sebagai QUEUED; [photos] disalin ke folder antrian. */
    suspend fun put(
        id: String,
        ownerId: Long,
        payload: JsonObject,
        photos: List<File>,
        now: Long = System.currentTimeMillis(),
    ): OutboxItem = withContext(Dispatchers.IO) {
        val dir = dir(id).apply { mkdirs() }
        val stamp = now.toString(36)
        val names = photos.mapIndexed { i, file ->
            "photo-$stamp-$i.jpg".also { name ->
                val target = File(dir, name)
                if (file != target) file.copyTo(target, overwrite = true)
            }
        }
        val item = OutboxItem(id, ownerId, payload, names, createdAt = read(dir)?.createdAt ?: now)
        write(item)
        dir.listFiles().orEmpty().filter { it.name.startsWith("photo-") && it.name !in names }.forEach { it.delete() }
        changed()
        item
    }

    suspend fun update(item: OutboxItem) = withContext(Dispatchers.IO) {
        write(item)
        changed()
    }

    suspend fun remove(id: String) = withContext(Dispatchers.IO) {
        dir(id).deleteRecursively()
        changed()
    }

    private fun changed() = _revision.update { it + 1 }

    private fun read(dir: File): OutboxItem? = runCatching {
        AppJson.decodeFromString(OutboxItem.serializer(), File(dir, "item.json").readText())
    }.getOrNull()

    private fun write(item: OutboxItem) {
        val dir = dir(item.id).apply { mkdirs() }
        val tmp = File(dir, "item.json.tmp").apply { writeText(AppJson.encodeToString(OutboxItem.serializer(), item)) }
        Files.move(tmp.toPath(), File(dir, "item.json").toPath(), StandardCopyOption.REPLACE_EXISTING)
    }

    private fun dir(id: String): File {
        require(id.matches(Regex("[A-Za-z0-9-]+"))) { "ID antrian tidak valid" }
        return File(root, id)
    }
}

/** Hasil mengirim satu item. */
sealed interface SendResult {
    data class Sent(val reportId: Long) : SendResult

    /** Jaringan/server belum siap; item tetap antri dan dicoba lagi otomatis. */
    data class Deferred(val message: String, val offline: Boolean) : SendResult

    /** Ditolak server (mis. validasi); item berstatus FAILED sampai petugas memperbaikinya. */
    data class Rejected(val message: String) : SendResult
}

class OutboxSyncer(
    private val store: OutboxStore,
    private val send: suspend (JsonObject, List<File>) -> Report,
) {
    private val mutex = Mutex()
    private val _syncing = MutableStateFlow(false)
    val syncing: StateFlow<Boolean> = _syncing.asStateFlow()

    /** Masukkan/ganti item; menunggu pengiriman yang sedang berjalan agar perubahan tidak tertimpa. */
    suspend fun enqueue(id: String, ownerId: Long, payload: JsonObject, photos: List<File>): OutboxItem =
        mutex.withLock { store.put(id, ownerId, payload, photos) }

    /** Hapus item dari antrian (tidak menyentuh server). */
    suspend fun discard(id: String) = mutex.withLock { store.remove(id) }

    /** Kirim satu item sekarang (dipakai form & tombol "Coba lagi"). */
    suspend fun sendNow(id: String): SendResult = mutex.withLock {
        val item = store.get(id) ?: return@withLock SendResult.Rejected("Laporan sudah tidak ada di antrian.")
        attempt(item)
    }

    /** Kirim semua item QUEUED. @return true bila masih ada yang perlu dicoba ulang nanti. */
    suspend fun syncAll(ownerId: Long): Boolean = mutex.withLock {
        _syncing.value = true
        try {
            var pending = false
            for (item in store.list(ownerId).filter { it.status == OutboxStatus.QUEUED }) {
                val result = attempt(item)
                if (result !is SendResult.Deferred) continue
                pending = true
                // Tanpa jaringan/sesi sisanya pasti gagal juga; galat server pada satu laporan tidak menahan yang lain.
                if (result.offline) break
            }
            pending
        } finally {
            _syncing.value = false
        }
    }

    private suspend fun attempt(item: OutboxItem): SendResult = try {
        val photos = store.photos(item)
        // Foto yang hilang tidak akan pulih dengan dicoba ulang; jangan sampai menahan antrian.
        if (photos.any { !it.isFile }) {
            throw ApiException(MISSING_PHOTO, "Foto laporan ini hilang dari perangkat. Ketuk Perbaiki lalu lampirkan ulang fotonya.")
        }
        val report = send(item.payload, photos)
        store.remove(item.id)
        SendResult.Sent(report.id)
    } catch (e: ApiException) {
        // 401: sesi habis/dicabut, bukan salah laporan -> tetap antri sampai login ulang.
        val retryable = e.status != MISSING_PHOTO && (e.status <= 0 || e.status >= 500 || e.status in RETRYABLE)
        store.update(
            item.copy(
                attempts = item.attempts + 1,
                lastError = e.message,
                status = if (retryable) OutboxStatus.QUEUED else OutboxStatus.FAILED,
            ),
        )
        if (retryable) SendResult.Deferred(e.message, offline = e.status == 0 || e.status == 401) else SendResult.Rejected(e.message)
    }

    private companion object {
        val RETRYABLE = setOf(401, 408, 425, 429)

        /** Kode internal: berkas foto antrian tidak ditemukan. */
        const val MISSING_PHOTO = -2
    }
}

/** Mengirim antrian di latar belakang begitu ada jaringan, walau aplikasi ditutup. */
class SyncWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val app = (applicationContext as JagapadiApp).container
        val user = app.session.session.value?.user ?: return Result.success()
        return if (app.syncer.syncAll(user.id)) Result.retry() else Result.success()
    }

    companion object {
        fun schedule(context: Context) {
            val request = OneTimeWorkRequestBuilder<SyncWorker>()
                .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
                .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS)
                .build()
            // REPLACE aman: pengiriman terputus tetap antri dan client_uuid mencegah laporan ganda.
            WorkManager.getInstance(context).enqueueUniqueWork("outbox-sync", ExistingWorkPolicy.REPLACE, request)
        }
    }
}
