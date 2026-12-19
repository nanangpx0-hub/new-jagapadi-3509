package id.my.jagapadi.lapangan.feature

import android.content.Context
import android.net.Uri
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Map
import androidx.compose.material.icons.filled.MyLocation
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material.icons.filled.PhotoLibrary
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.SavedStateHandle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.createSavedStateHandle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.CreationExtras
import androidx.lifecycle.viewmodel.compose.viewModel
import coil.compose.AsyncImage
import id.my.jagapadi.lapangan.AppContainer
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.AppJson
import id.my.jagapadi.lapangan.core.CropPhases
import id.my.jagapadi.lapangan.core.FieldKind
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.LocationProvider
import id.my.jagapadi.lapangan.core.Opt
import id.my.jagapadi.lapangan.core.ReportDraft
import id.my.jagapadi.lapangan.core.ReportField
import id.my.jagapadi.lapangan.core.ReportFields
import id.my.jagapadi.lapangan.core.ReportPhoto
import id.my.jagapadi.lapangan.core.SendResult
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.DateField
import id.my.jagapadi.lapangan.ui.FormTextField
import id.my.jagapadi.lapangan.ui.JemberCenter
import id.my.jagapadi.lapangan.ui.Loader
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MapPoint
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.Option
import id.my.jagapadi.lapangan.ui.OsmMap
import id.my.jagapadi.lapangan.ui.PickerField
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.formatNumber
import id.my.jagapadi.lapangan.ui.rememberLoader
import java.io.File
import java.io.IOException
import java.math.BigDecimal
import java.math.RoundingMode
import java.time.LocalDate
import java.util.UUID
import kotlinx.coroutines.launch
import kotlinx.serialization.builtins.ListSerializer

/** Hasil akhir form yang perlu ditindaklanjuti layar (navigasi/toast). */
sealed interface FormOutcome {
    /** Laporan baru/antrian berhasil terkirim ke server. */
    data class Sent(val reportId: Long) : FormOutcome

    /** Tersimpan di antrian perangkat, menunggu jaringan. */
    data object Queued : FormOutcome

    /** Perubahan laporan server tersimpan. */
    data object Saved : FormOutcome
}

/**
 * State form laporan. [ReportDraft], daftar foto, dan URI kamera disimpan di [SavedStateHandle]
 * agar isian selamat saat proses dimatikan (mis. kamera eksternal membuka aktivitas lain).
 */
class ReportFormViewModel(
    private val app: AppContainer,
    private val cacheDir: File,
    private val reportId: Long?,
    private val outboxId: String?,
    private val state: SavedStateHandle,
) : ViewModel() {

    var draft by mutableStateOf(restoreDraft())
        private set

    /** Path foto baru di perangkat (belum terkirim). */
    var photos by mutableStateOf(restorePhotos())
        private set

    /** Foto yang sudah tersimpan di server (mode edit); ikut dihitung pada batas maksimal. */
    var serverPhotos by mutableStateOf(restoreServerPhotos(KEY_SERVER_PHOTOS))
        private set

    /** Foto server yang dibuang pengguna; baru dihapus saat disimpan atau dikirim. */
    var removedPhotos by mutableStateOf(restoreServerPhotos(KEY_REMOVED_PHOTOS))
        private set

    /** Jenis laporan saat dimuat; "harvest" hanya boleh tetap ada pada laporan lama. */
    var originalType by mutableStateOf(state.get<String>(KEY_ORIGINAL_TYPE))
        private set

    var loading by mutableStateOf(state.get<Boolean>(KEY_INIT) != true)
        private set

    var loadError by mutableStateOf<String?>(null)
        private set

    var error by mutableStateOf<String?>(null)
        private set

    /** Peringatan titik GPS di luar kecamatan terpilih. */
    var warning by mutableStateOf<String?>(null)
        private set

    var busy by mutableStateOf(false)
        private set

    /** GPS sedang mencari titik (bisa sampai 30 detik). */
    var locating by mutableStateOf(false)
        private set

    var dirty by mutableStateOf(state.get<Boolean>(KEY_DIRTY) ?: false)
        private set

    var showErrors by mutableStateOf(false)
        private set

    private var submitIntent by mutableStateOf(true)
    private var started = false

    var outcome by mutableStateOf<FormOutcome?>(null)
        private set

    val totalPhotos: Int get() = serverPhotos.size + photos.size

    /** Laporan baru (termasuk item antrian) wajib berfoto, juga saat disimpan sebagai draf. */
    val isNew: Boolean get() = reportId == null

    val types: List<String>
        get() {
            val harvest = originalType == "harvest" || draft.reportType == "harvest"
            return Labels.creatableTypes + listOfNotNull("harvest".takeIf { harvest })
        }

    /** Galat per field; baru dihitung setelah pengguna mencoba mengirim. */
    val errors: Map<String, String>
        get() = if (showErrors) draft.validate(submitIntent, totalPhotos, requirePhoto = isNew) else emptyMap()

    // ---------- Pemuatan awal ----------

    /** Muat data awal sekali saja; isian yang dipulihkan tidak ditimpa. */
    suspend fun load(force: Boolean = false) {
        if (started && !force) return
        started = true
        if (!force && state.get<Boolean>(KEY_INIT) == true) {
            loading = false
            return
        }
        loading = true
        loadError = null
        try {
            loadInitial()
        } finally {
            loading = false
            persist()
        }
    }

    private suspend fun loadInitial() {
        when {
            reportId != null -> {
                val report = try {
                    app.api.report(reportId)
                } catch (e: ApiException) {
                    loadError = e.message
                    return
                }
                draft = ReportDraft.fromReport(report)
                originalType = report.reportType
                serverPhotos = report.photos
                removedPhotos = emptyList()
            }
            outboxId != null -> loadOutbox(outboxId)
            else -> {
                val assigned = app.session.session.value?.user?.assignedDistrictId
                draft = draft.copy(districtId = draft.districtId ?: assigned)
            }
        }
        state[KEY_INIT] = true
    }

    private suspend fun loadOutbox(id: String) {
        val item = app.outbox.get(id)
        if (item == null) {
            loadError = "Laporan ini sudah tidak ada di antrian."
            return
        }
        draft = ReportDraft.fromPayload(item.payload)
        originalType = draft.reportType
        val workDir = File(cacheDir, "photos").apply { mkdirs() }
        val copies = mutableListOf<String>()
        var failed = false
        for (source in app.outbox.photos(item)) {
            try {
                val target = File(workDir, "${UUID.randomUUID()}.jpg")
                source.copyTo(target, overwrite = true)
                copies.add(target.absolutePath)
            } catch (e: IOException) {
                failed = true
            }
        }
        photos = copies
        if (failed) error = "Sebagian foto antrian tidak dapat disalin ke ruang kerja."
    }

    // ---------- Isian ----------

    fun edit(block: (ReportDraft) -> ReportDraft) {
        draft = block(draft)
        dirty = true
        persist()
    }

    fun setType(type: String?) {
        if (type == draft.reportType) return
        draft = draft.withType(type)
        dirty = true
        persist()
    }

    fun selectOpt(opt: Opt?) {
        draft = draft.withDetail("opt_id", opt?.id?.toString()).withDetail("etl_unit", opt?.etlUnit)
        dirty = true
        persist()
    }

    fun setDistrict(id: Long?) {
        draft = draft.copy(districtId = id, villageId = null, slsId = null)
        warning = null
        dirty = true
        persist()
    }

    fun setVillage(id: Long?) {
        draft = draft.copy(villageId = id, slsId = null)
        dirty = true
        persist()
    }

    fun setSls(id: Long?) {
        draft = draft.copy(slsId = id)
        dirty = true
        persist()
    }

    fun showError(message: String) {
        error = message
    }

    fun consumeOutcome() {
        outcome = null
    }

    // ---------- Foto ----------

    fun startCamera(): Uri? {
        val uri = app.photos.newCameraUri()
        state[KEY_CAMERA_URI] = uri.toString()
        return uri
    }

    fun pendingCameraUri(): Uri? = state.get<String>(KEY_CAMERA_URI)?.let(Uri::parse)

    fun clearCamera() {
        state[KEY_CAMERA_URI] = null
    }

    suspend fun addPhotos(uris: List<Uri>) {
        for (uri in uris) {
            if (totalPhotos >= ReportDraft.MAX_PHOTOS) {
                error = "Maksimal ${ReportDraft.MAX_PHOTOS} foto per laporan."
                break
            }
            addPhoto(uri)
        }
    }

    suspend fun addPhoto(uri: Uri) {
        if (totalPhotos >= ReportDraft.MAX_PHOTOS) {
            error = "Maksimal ${ReportDraft.MAX_PHOTOS} foto per laporan."
            clearCamera()
            return
        }
        busy = true
        try {
            val processed = app.photos.process(uri)
            photos = photos + processed.file.absolutePath
            if (draft.latitude.isBlank() && draft.longitude.isBlank()) {
                val latitude = processed.latitude
                val longitude = processed.longitude
                if (latitude != null && longitude != null) {
                    draft = draft.copy(latitude = coordinate(latitude), longitude = coordinate(longitude))
                }
            }
            error = null
            dirty = true
            persist()
        } catch (e: IOException) {
            error = e.message ?: "Foto tidak dapat diproses. Coba foto lain."
        } finally {
            busy = false
            clearCamera()
        }
    }

    fun photoUrl(photo: ReportPhoto): String = app.api.photoUrl(photo.filePath)

    fun removeServerPhoto(photo: ReportPhoto) {
        serverPhotos = serverPhotos - photo
        removedPhotos = removedPhotos + photo
        dirty = true
        persist()
    }

    fun restoreRemovedPhotos() {
        serverPhotos = removedPhotos + serverPhotos
        removedPhotos = emptyList()
        persist()
    }

    fun removePhoto(path: String) {
        photos = photos - path
        dirty = true
        persist()
    }

    // ---------- Lokasi ----------

    /** Titik dari GPS atau peta: isi koordinat lalu cocokkan wilayah bila ada jaringan. */
    suspend fun usePoint(latitude: Double, longitude: Double) {
        draft = draft.copy(latitude = coordinate(latitude), longitude = coordinate(longitude))
        dirty = true
        error = null
        persist()
        locate(latitude, longitude)
    }

    suspend fun takeCurrentLocation() {
        if (!app.location.isEnabled()) {
            error = "Lokasi perangkat tidak aktif. Aktifkan GPS lalu coba lagi."
            return
        }
        error = null
        locating = true
        val location = try {
            app.location.current()
        } finally {
            locating = false
        }
        if (location == null) {
            error = "Lokasi tidak ditemukan. Coba di area terbuka atau pilih titik di peta."
            return
        }
        usePoint(location.latitude, location.longitude)
    }

    private suspend fun locate(latitude: Double, longitude: Double) {
        // Server selalu mengembalikan kecamatan terdekat, walau titiknya jauh di luar Jember.
        // Jangan isi wilayah otomatis dari titik yang jelas keliru (mis. GPS belum terkunci).
        if (latitude !in JEMBER_LAT || longitude !in JEMBER_LNG) {
            warning = "Titik berada di luar Kabupaten Jember. Periksa GPS atau pilih titik di peta."
            persist()
            return
        }
        val result = try {
            app.api.locate(latitude, longitude)
        } catch (e: ApiException) {
            return
        }
        val district = result.district ?: return
        val village = result.village
        val sls = result.sls
        val current = draft
        if (current.districtId != null && current.districtId != district.id) {
            warning = "Titik berada di luar kecamatan yang dipilih. Periksa kembali atau ganti kecamatan secara manual."
            persist()
            return
        }
        val villageId = if (current.villageId == null || current.villageId == village?.id) {
            village?.id ?: current.villageId
        } else {
            current.villageId
        }
        // SLS hanya sah di desanya sendiri; jangan isi bila petugas memilih desa lain.
        val slsId = if (villageId == village?.id) current.slsId ?: sls?.id else current.slsId
        draft = current.copy(districtId = district.id, villageId = villageId, slsId = slsId)
        warning = null
        dirty = true
        persist()
    }

    // ---------- Kirim ----------

    fun submit(kirim: Boolean) {
        if (busy) return
        submitIntent = kirim
        error = null
        if (draft.validate(kirim, totalPhotos, requirePhoto = isNew).isNotEmpty()) {
            showErrors = true
            return
        }
        showErrors = false
        val user = app.session.session.value?.user
        if (user == null) {
            error = "Sesi berakhir. Silakan masuk kembali."
            return
        }
        busy = true
        viewModelScope.launch {
            try {
                if (reportId != null) sendEdit(reportId, kirim) else sendQueued(user.id, kirim)
            } catch (e: ApiException) {
                error = e.message
            } catch (e: IOException) {
                error = e.message ?: "Gagal menyimpan berkas laporan di perangkat."
            } finally {
                busy = false
            }
        }
    }

    private suspend fun sendQueued(userId: Long, kirim: Boolean) {
        val files = photos.map(::File)
        val missing = files.filterNot { it.exists() }
        if (missing.isNotEmpty()) {
            // Ruang cache bisa dibersihkan Android; jangan kirim laporan dengan foto kurang diam-diam.
            photos = photos - missing.map { it.path }.toSet()
            persist()
            error = "${missing.size} foto sudah dihapus sistem. Ambil ulang fotonya lalu kirim lagi."
            return
        }
        app.syncer.enqueue(draft.clientUuid, userId, draft.toPayload(kirim), files)
        when (val result = app.syncer.sendNow(draft.clientUuid)) {
            is SendResult.Sent -> outcome = FormOutcome.Sent(result.reportId)
            is SendResult.Deferred -> {
                app.scheduleSync()
                outcome = FormOutcome.Queued
            }
            is SendResult.Rejected -> error = result.message
        }
    }

    /**
     * Foto baru diunggah lebih dulu, foto lama dihapus belakangan: bila unggahan gagal,
     * laporan di server tidak tertinggal tanpa bukti. Foto lama dihapus lebih awal hanya
     * saat slot server penuh, satu per satu, sehingga jumlahnya tidak pernah nol.
     */
    private suspend fun sendEdit(id: Long, kirim: Boolean) {
        app.api.updateReport(id, draft.toPayload(null))
        var onServer = serverPhotos.size + removedPhotos.size
        // Hapus dari state begitu sukses agar percobaan ulang tidak menggandakan foto.
        for (path in photos.toList()) {
            val file = File(path)
            if (!file.exists()) {
                photos = photos - path
                continue
            }
            if (onServer >= ReportDraft.MAX_PHOTOS) {
                removedPhotos.firstOrNull()?.let { old ->
                    deleteServerPhoto(id, old)
                    onServer--
                }
            }
            val saved = app.api.uploadReportPhoto(id, file)
            onServer++
            photos = photos - path
            serverPhotos = serverPhotos + saved
            persist()
        }
        for (photo in removedPhotos.toList()) deleteServerPhoto(id, photo)
        if (kirim) app.api.submitReport(id)
        state[KEY_INIT] = true
        outcome = FormOutcome.Saved
    }

    private suspend fun deleteServerPhoto(id: Long, photo: ReportPhoto) {
        app.api.deleteReportPhoto(id, photo.id)
        removedPhotos = removedPhotos - photo
        persist()
    }

    // ---------- Simpan state ----------

    private fun persist() {
        state[KEY_DRAFT] = AppJson.encodeToString(ReportDraft.serializer(), draft)
        state[KEY_PHOTOS] = photos.joinToString("\n")
        state[KEY_SERVER_PHOTOS] = AppJson.encodeToString(ListSerializer(ReportPhoto.serializer()), serverPhotos)
        state[KEY_REMOVED_PHOTOS] = AppJson.encodeToString(ListSerializer(ReportPhoto.serializer()), removedPhotos)
        state[KEY_DIRTY] = dirty
        originalType?.let { state[KEY_ORIGINAL_TYPE] = it }
    }

    private fun restoreDraft(): ReportDraft =
        state.get<String>(KEY_DRAFT)?.let { json ->
            runCatching { AppJson.decodeFromString(ReportDraft.serializer(), json) }.getOrNull()
        } ?: ReportDraft()

    private fun restorePhotos(): List<String> =
        state.get<String>(KEY_PHOTOS)?.split('\n')?.filter { it.isNotBlank() }.orEmpty()

    private fun restoreServerPhotos(key: String): List<ReportPhoto> =
        state.get<String>(key)?.let { json ->
            runCatching { AppJson.decodeFromString(ListSerializer(ReportPhoto.serializer()), json) }.getOrNull()
        }.orEmpty()

    private companion object {
        const val KEY_DRAFT = "draft"
        const val KEY_PHOTOS = "photos"
        const val KEY_SERVER_PHOTOS = "savedPhotos"
        const val KEY_REMOVED_PHOTOS = "removedPhotos"
        const val KEY_ORIGINAL_TYPE = "originalType"
        const val KEY_INIT = "initialized"
        const val KEY_DIRTY = "dirty"
        const val KEY_CAMERA_URI = "cameraUri"
    }
}

private fun formViewModelFactory(
    app: AppContainer,
    context: Context,
    reportId: Long?,
    outboxId: String?,
): ViewModelProvider.Factory = object : ViewModelProvider.Factory {
    override fun <T : ViewModel> create(modelClass: Class<T>, extras: CreationExtras): T {
        @Suppress("UNCHECKED_CAST")
        return ReportFormViewModel(
            app = app,
            cacheDir = context.cacheDir,
            reportId = reportId,
            outboxId = outboxId,
            state = extras.createSavedStateHandle(),
        ) as T
    }
}

@Composable
fun ReportFormScreen(nav: Navigator, reportId: Long?, outboxId: String?) {
    val app = LocalApp.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val factory = remember(app, reportId, outboxId) {
        formViewModelFactory(app, context.applicationContext, reportId, outboxId)
    }
    val vm: ReportFormViewModel = viewModel(key = "report-form", factory = factory)
    var showDiscard by remember { mutableStateOf(false) }
    var mapOpen by remember { mutableStateOf(false) }

    LaunchedEffect(vm) { vm.load() }
    LaunchedEffect(vm.outcome) {
        when (val result = vm.outcome) {
            is FormOutcome.Sent -> {
                vm.consumeOutcome()
                Toast.makeText(context, "Laporan terkirim.", Toast.LENGTH_SHORT).show()
                nav.back()
                nav.report(result.reportId)
            }
            FormOutcome.Queued -> {
                vm.consumeOutcome()
                Toast.makeText(
                    context,
                    "Disimpan di antrian. Terkirim otomatis saat ada jaringan.",
                    Toast.LENGTH_LONG,
                ).show()
                nav.outbox()
            }
            FormOutcome.Saved -> {
                vm.consumeOutcome()
                Toast.makeText(context, "Perubahan laporan tersimpan.", Toast.LENGTH_SHORT).show()
                nav.back()
            }
            null -> Unit
        }
    }

    val gpsLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { granted ->
        if (granted.values.any { it } || app.location.hasPermission()) {
            scope.launch { vm.takeCurrentLocation() }
        } else {
            vm.showError("Izin lokasi ditolak. Isi koordinat manual atau pilih titik di peta.")
        }
    }
    val cameraLauncher = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { success ->
        val uri = vm.pendingCameraUri()
        if (success && uri != null) scope.launch { vm.addPhoto(uri) } else vm.clearCamera()
    }
    val galleryLauncher =
        rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(ReportDraft.MAX_PHOTOS)) { uris ->
            if (uris.isNotEmpty()) scope.launch { vm.addPhotos(uris) }
        }

    BackHandler(enabled = vm.dirty) { showDiscard = true }

    Column(Modifier.fillMaxSize()) {
        AppTopBar(
            title = when {
                reportId != null -> "Ubah Laporan"
                outboxId != null -> "Perbaiki Laporan"
                else -> "Laporan Baru"
            },
            onBack = { if (vm.dirty) showDiscard = true else nav.back() },
        )
        val loadError = vm.loadError
        when {
            vm.loading -> Box(
                Modifier.weight(1f).fillMaxWidth(),
                contentAlignment = Alignment.Center,
            ) { CircularProgressIndicator() }

            loadError != null -> Column(
                Modifier.weight(1f).fillMaxWidth().padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                MessageBox(loadError)
                OutlinedButton(
                    onClick = { scope.launch { vm.load(force = true) } },
                    modifier = Modifier.heightIn(min = 48.dp),
                ) { Text("Coba lagi") }
            }

            // Bukan LazyColumn: kartu yang keluar layar akan memuat ulang data referensinya.
            else -> Column(
                modifier = Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                ReportTypeCard(vm, locked = reportId != null)
                val type = vm.draft.reportType
                if (type != null) {
                    if (type == "harvest") {
                        MessageBox("Rincian panen hanya bisa diubah di versi web.", isError = false)
                    }
                    DetailCard(vm)
                    DateCard(vm)
                    LocationCard(
                        vm = vm,
                        onTakeGps = {
                            if (app.location.hasPermission()) {
                                scope.launch { vm.takeCurrentLocation() }
                            } else {
                                gpsLauncher.launch(LocationProvider.PERMISSIONS)
                            }
                        },
                        onOpenMap = { mapOpen = true },
                    )
                    PhotoCard(
                        vm = vm,
                        onCamera = { vm.startCamera()?.let { cameraLauncher.launch(it) } },
                        onGallery = { galleryLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) },
                    )
                    NotesCard(vm)
                    ActionCard(vm, editing = reportId != null)
                }
            }
        }
    }

    if (mapOpen) {
        val latitude = ReportDraft.parseNumber(vm.draft.latitude)
        val longitude = ReportDraft.parseNumber(vm.draft.longitude)
        MapPickerDialog(
            start = if (latitude != null && longitude != null) MapPoint(0, latitude, longitude) else null,
            onDismiss = { mapOpen = false },
            onConfirm = { lat, lng ->
                mapOpen = false
                scope.launch { vm.usePoint(lat, lng) }
            },
        )
    }

    if (showDiscard) {
        AlertDialog(
            onDismissRequest = { showDiscard = false },
            title = { Text("Buang isian?") },
            text = { Text("Isian laporan yang belum dikirim akan hilang.") },
            confirmButton = {
                TextButton({
                    showDiscard = false
                    nav.back()
                }) { Text("Buang") }
            },
            dismissButton = { TextButton({ showDiscard = false }) { Text("Lanjutkan") } },
        )
    }
}

@Composable
private fun ReportTypeCard(vm: ReportFormViewModel, locked: Boolean) {
    SectionCard(title = "Jenis laporan") {
        PickerField(
            label = "Jenis laporan *",
            options = vm.types.map { Option(it, Labels.type(it)) },
            selected = vm.draft.reportType,
            onSelect = vm::setType,
            // Server menolak perubahan jenis pada laporan yang sudah ada.
            enabled = !locked,
            error = vm.errors["report_type"],
            hint = if (locked) "Jenis laporan tidak dapat diubah." else null,
        )
        if (vm.draft.reportType == null) {
            Text(
                "Pilih jenis laporan untuk mulai mengisi rincian.",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}

@Composable
private fun DetailCard(vm: ReportFormViewModel) {
    val type = vm.draft.reportType ?: return
    val fields = ReportFields.of(type)
    if (fields.isEmpty()) return
    SectionCard(title = "Rincian ${Labels.type(type)}") {
        fields.forEach { field ->
            if (field.kind == FieldKind.HIDDEN) return@forEach
            key(field.key) { FieldInput(vm, type, field) }
        }
    }
}

@Composable
private fun FieldInput(vm: ReportFormViewModel, type: String, field: ReportField) {
    val app = LocalApp.current
    val errors = vm.errors
    val value = vm.draft[field.key]
    val label = if (field.required) "${field.label} *" else field.label
    when (field.kind) {
        FieldKind.TEXT -> FormInput(
            label = label,
            value = value,
            error = errors[field.key],
            maxLength = field.maxLength,
            onChange = { text -> vm.edit { draft -> draft.withDetail(field.key, text) } },
        )

        FieldKind.LONG_TEXT -> FormInput(
            label = label,
            value = value,
            error = errors[field.key],
            maxLength = field.maxLength,
            minLines = 3,
            onChange = { text -> vm.edit { draft -> draft.withDetail(field.key, text) } },
        )

        FieldKind.DECIMAL -> FormInput(
            label = label,
            value = value,
            error = errors[field.key],
            keyboardType = KeyboardType.Decimal,
            onChange = { text -> vm.edit { draft -> draft.withDetail(field.key, text) } },
        )

        FieldKind.INTEGER -> FormInput(
            label = label,
            value = value,
            error = errors[field.key],
            keyboardType = KeyboardType.Number,
            onChange = { text -> vm.edit { draft -> draft.withDetail(field.key, text) } },
        )

        FieldKind.KAMUS -> PickerField(
            label = label,
            options = app.kamus.options(ReportFields.kamusKey(type, field)).map { Option(it.kode, it.label) },
            selected = value.ifEmpty { null },
            onSelect = { code -> vm.edit { draft -> draft.withDetail(field.key, code) } },
            error = errors[field.key],
            hint = if (app.kamus.options(ReportFields.kamusKey(type, field)).isEmpty()) "Pilihan belum tersedia." else null,
        )

        FieldKind.OPT -> OptInput(vm, field, label)

        FieldKind.CROP -> CropInput(vm, field, label)

        FieldKind.CROP_PHASE -> CropPhaseInput(vm, field, label)

        FieldKind.HIDDEN -> Unit
    }
}

@Composable
private fun OptInput(vm: ReportFormViewModel, field: ReportField, label: String) {
    val app = LocalApp.current
    val loader = rememberLoader { app.reference.opts() }
    val options = loader.data.orEmpty()
    val selectedId = vm.draft[field.key].toLongOrNull()
    val selected = options.find { it.id == selectedId }
    PickerField(
        label = label,
        options = options.map { Option(it.id, it.name, optDescription(it)) },
        selected = selectedId,
        onSelect = { id -> vm.selectOpt(options.find { it.id == id }) },
        enabled = options.isNotEmpty() || loader.loading,
        error = vm.errors[field.key],
        hint = when {
            loader.loading -> "Memuat daftar OPT…"
            loader.error != null -> loader.error
            else -> null
        },
    )
    val reference = selected?.etlReference
    if (reference != null) {
        Text(
            "Ambang kendali: ${formatNumber(reference)} ${selected?.etlUnit.orEmpty()}".trim(),
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        val population = ReportDraft.parseNumber(vm.draft["population_intensity"])
        if (population != null && population >= reference) {
            MessageBox(
                "Populasi terukur mencapai atau melewati ambang kendali. Segera lakukan pengendalian.",
                isError = false,
            )
        }
    }
}

@Composable
private fun CropInput(vm: ReportFormViewModel, field: ReportField, label: String) {
    val app = LocalApp.current
    val loader = rememberLoader { app.reference.commodities() }
    val options = loader.data?.map { Option(it.code, it.name) }
        ?: (if (loader.loading) emptyList() else Labels.crops.filter { it.first in FALLBACK_CROPS }.map { Option(it.first, it.second) })
    PickerField(
        label = label,
        options = options,
        selected = vm.draft[field.key].ifEmpty { null },
        onSelect = { code ->
            vm.edit { draft ->
                draft.withDetail(field.key, code).withDetail("crop_phase", null)
            }
        },
        error = vm.errors[field.key],
    )
}

@Composable
private fun CropPhaseInput(vm: ReportFormViewModel, field: ReportField, label: String) {
    val app = LocalApp.current
    val crop = vm.draft["crop_type"].ifEmpty { "padi" }
    val loader = rememberLoader(crop) { app.reference.cropPhases(crop) }
    val options = (loader.data ?: CropPhases.fallback(crop)).map { Option(it.code, it.label) }
    PickerField(
        label = label,
        options = options,
        selected = vm.draft[field.key].ifEmpty { null },
        onSelect = { code -> vm.edit { draft -> draft.withDetail(field.key, code) } },
        error = vm.errors[field.key],
    )
}

@Composable
private fun DateCard(vm: ReportFormViewModel) {
    SectionCard(title = "Tanggal") {
        val reportDate = runCatching { LocalDate.parse(vm.draft.reportDate) }.getOrNull()
        DateField(
            label = "Tanggal laporan *",
            value = vm.draft.reportDate,
            onChange = { value -> vm.edit { draft -> draft.copy(reportDate = value) } },
            max = LocalDate.now(),
            error = vm.errors["report_date"],
        )
        DateField(
            label = "Tanggal kejadian",
            value = vm.draft.eventDate,
            onChange = { value -> vm.edit { draft -> draft.copy(eventDate = value) } },
            min = reportDate?.minusDays(ReportDraft.MAX_EVENT_AGE_DAYS),
            max = reportDate ?: LocalDate.now(),
            error = vm.errors["event_date"],
            hint = "Maksimal ${ReportDraft.MAX_EVENT_AGE_DAYS} hari sebelum tanggal laporan.",
        )
    }
}

@Composable
private fun LocationCard(vm: ReportFormViewModel, onTakeGps: () -> Unit, onOpenMap: () -> Unit) {
    val app = LocalApp.current
    val districtId = vm.draft.districtId
    val villageId = vm.draft.villageId
    val districtLoader = rememberLoader { app.reference.districts() }
    val villageLoader = rememberLoader(districtId) {
        districtId?.let { app.reference.villages(it) } ?: emptyList()
    }
    val slsLoader = rememberLoader(villageId) {
        villageId?.let { app.reference.sls(it) } ?: emptyList()
    }
    SectionCard(title = "Lokasi") {
        LoadFailure("Daftar kecamatan", districtLoader)
        PickerField(
            label = "Kecamatan *",
            options = districtLoader.data.orEmpty().map { Option(it.id, it.name) },
            selected = districtId,
            onSelect = vm::setDistrict,
            enabled = districtLoader.data != null,
            error = vm.errors["district_id"],
            hint = if (districtLoader.loading) "Memuat kecamatan…" else null,
        )
        PickerField(
            label = "Desa",
            options = villageLoader.data.orEmpty().map { Option(it.id, it.name) },
            selected = villageId,
            onSelect = vm::setVillage,
            enabled = districtId != null && villageLoader.data != null,
            hint = if (districtId != null && villageLoader.loading) "Memuat desa…" else null,
            clearable = true,
        )
        LoadFailure("Daftar desa", villageLoader)
        PickerField(
            label = "SLS",
            options = slsLoader.data.orEmpty().map { Option(it.id, "${it.displayCode} · ${it.name}") },
            selected = vm.draft.slsId,
            onSelect = vm::setSls,
            enabled = villageId != null && slsLoader.data != null,
            hint = if (villageId != null && slsLoader.loading) "Memuat SLS…" else null,
            clearable = true,
        )
        LoadFailure("Daftar SLS", slsLoader)
        FormInput(
            label = "Blok / nama lokasi",
            value = vm.draft.locationName,
            maxLength = 255,
            onChange = { value -> vm.edit { draft -> draft.copy(locationName = value) } },
        )
        FormInput(
            label = "Patokan",
            value = vm.draft.addressDetail,
            maxLength = 300,
            onChange = { value -> vm.edit { draft -> draft.copy(addressDetail = value) } },
        )
        OutlinedButton(
            onClick = onTakeGps,
            modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
            enabled = !vm.locating,
        ) {
            Icon(Icons.Filled.MyLocation, null)
            Spacer(Modifier.width(8.dp))
            Text(if (vm.locating) "Mencari lokasi…" else "Ambil lokasi sekarang")
        }
        OutlinedButton(
            onClick = onOpenMap,
            modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
        ) {
            Icon(Icons.Filled.Map, null)
            Spacer(Modifier.width(8.dp))
            Text("Pilih di peta")
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            FormInput(
                label = "Lintang",
                value = vm.draft.latitude,
                modifier = Modifier.weight(1f),
                error = vm.errors["latitude"],
                keyboardType = KeyboardType.Decimal,
                onChange = { value -> vm.edit { draft -> draft.copy(latitude = value) } },
            )
            FormInput(
                label = "Bujur",
                value = vm.draft.longitude,
                modifier = Modifier.weight(1f),
                error = vm.errors["longitude"],
                keyboardType = KeyboardType.Decimal,
                onChange = { value -> vm.edit { draft -> draft.copy(longitude = value) } },
            )
        }
        vm.warning?.let { MessageBox(it, isError = false) }
    }
}

/** Daftar wilayah gagal dimuat dan belum pernah tersimpan di perangkat. */
@Composable
private fun LoadFailure(label: String, loader: Loader<*>) {
    if (loader.error == null || loader.loading) return
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(
            "$label gagal dimuat.",
            Modifier.weight(1f),
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.error,
        )
        TextButton(loader::reload, Modifier.heightIn(min = 48.dp)) { Text("Muat ulang") }
    }
}

@Composable
private fun PhotoCard(vm: ReportFormViewModel, onCamera: () -> Unit, onGallery: () -> Unit) {
    SectionCard(title = "Foto bukti${if (vm.isNew) " *" else ""} (${vm.totalPhotos}/${ReportDraft.MAX_PHOTOS})") {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            OutlinedButton(
                onClick = onCamera,
                modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                enabled = vm.totalPhotos < ReportDraft.MAX_PHOTOS,
            ) {
                Icon(Icons.Filled.PhotoCamera, null)
                Spacer(Modifier.width(8.dp))
                Text("Kamera")
            }
            OutlinedButton(
                onClick = onGallery,
                modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                enabled = vm.totalPhotos < ReportDraft.MAX_PHOTOS,
            ) {
                Icon(Icons.Filled.PhotoLibrary, null)
                Spacer(Modifier.width(8.dp))
                Text("Galeri")
            }
        }
        if (vm.totalPhotos > 0) {
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(vm.serverPhotos, key = { it.id }) { photo ->
                    PhotoThumb(vm.photoUrl(photo), "Foto tersimpan", "Hapus foto tersimpan", !vm.busy) { vm.removeServerPhoto(photo) }
                }
                items(vm.photos, key = { it }) { path ->
                    PhotoThumb(File(path), "Foto laporan", "Hapus foto", !vm.busy) { vm.removePhoto(path) }
                }
            }
        }
        if (vm.removedPhotos.isNotEmpty()) {
            Text(
                "${vm.removedPhotos.size} foto lama akan dihapus saat laporan disimpan atau dikirim.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            TextButton(
                onClick = vm::restoreRemovedPhotos,
                enabled = !vm.busy && vm.totalPhotos + vm.removedPhotos.size <= ReportDraft.MAX_PHOTOS,
            ) { Text("Urungkan") }
        }
    }
}

@Composable
private fun PhotoThumb(model: Any, description: String, removeLabel: String, enabled: Boolean, onRemove: () -> Unit) {
    Box(Modifier.size(96.dp)) {
        AsyncImage(
            model = model,
            contentDescription = description,
            modifier = Modifier.fillMaxSize().clip(RoundedCornerShape(12.dp)),
            contentScale = ContentScale.Crop,
        )
        IconButton(
            onClick = onRemove,
            enabled = enabled,
            modifier = Modifier
                .align(Alignment.TopEnd)
                .background(MaterialTheme.colorScheme.surface.copy(alpha = 0.85f), CircleShape),
        ) { Icon(Icons.Filled.Close, removeLabel) }
    }
}

@Composable
private fun NotesCard(vm: ReportFormViewModel) {
    SectionCard(title = "Catatan") {
        FormInput(
            label = "Catatan tambahan",
            value = vm.draft.notes,
            minLines = 3,
            maxLength = 5000,
            onChange = { value -> vm.edit { draft -> draft.copy(notes = value) } },
        )
    }
}

@Composable
private fun ActionCard(vm: ReportFormViewModel, editing: Boolean) {
    Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        val error = vm.error
        if (error != null) MessageBox(error)
        vm.errors["photos"]?.let { MessageBox(it) }
        if (vm.showErrors) MessageBox("Beberapa isian belum lengkap atau tidak valid. Periksa tanda merah di atas.")
        PrimaryButton("Kirim Laporan", onClick = { vm.submit(kirim = true) }, loading = vm.busy)
        OutlinedButton(
            onClick = { vm.submit(kirim = false) },
            modifier = Modifier.fillMaxWidth().heightIn(min = 52.dp),
            enabled = !vm.busy,
        ) { Text(if (editing) "Simpan perubahan" else "Simpan sebagai draf") }
        if (!editing) {
            Text(
                "Laporan tersimpan di perangkat lalu dikirim otomatis saat ada jaringan.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}

/** Isian teks singkat dengan tipe papan ketik dan batas panjang. */
@Composable
private fun FormInput(
    label: String,
    value: String,
    onChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    error: String? = null,
    hint: String? = null,
    minLines: Int = 1,
    maxLength: Int = Int.MAX_VALUE,
    keyboardType: KeyboardType = KeyboardType.Text,
) {
    FormTextField(label, value, onChange, modifier, error, hint, minLines, maxLength, KeyboardOptions(keyboardType = keyboardType))
}

@Composable
private fun MapPickerDialog(
    start: MapPoint?,
    onDismiss: () -> Unit,
    onConfirm: (Double, Double) -> Unit,
) {
    var picked by remember { mutableStateOf<Pair<Double, Double>?>(null) }
    val center = start ?: JemberCenter
    Dialog(onDismissRequest = onDismiss, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.surface) {
            Column(Modifier.fillMaxSize().systemBarsPadding()) {
                Row(
                    Modifier.fillMaxWidth().padding(start = 16.dp, top = 8.dp, end = 8.dp, bottom = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("Pilih titik di peta", Modifier.weight(1f), style = MaterialTheme.typography.titleMedium)
                    IconButton(onDismiss) { Icon(Icons.Filled.Close, "Tutup") }
                }
                val point = picked
                OsmMap(
                    points = if (point != null) listOf(MapPoint(1, point.first, point.second)) else emptyList(),
                    modifier = Modifier.weight(1f).fillMaxWidth(),
                    center = center,
                    zoom = 15.0,
                    onTap = { latitude, longitude -> picked = latitude to longitude },
                )
                Column(
                    Modifier.fillMaxWidth().padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    if (point != null) {
                        Text(
                            "Titik terpilih: ${coordinate(point.first)}, ${coordinate(point.second)}",
                            style = MaterialTheme.typography.bodyMedium,
                        )
                    } else {
                        Text(
                            "Ketuk peta untuk memilih titik laporan.",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                    }
                    PrimaryButton(
                        "Gunakan titik ini",
                        onClick = { point?.let { onConfirm(it.first, it.second) } },
                        enabled = point != null,
                    )
                }
            }
        }
    }
}

private fun coordinate(value: Double): String = BigDecimal.valueOf(value).setScale(7, RoundingMode.HALF_UP).stripTrailingZeros().toPlainString()

private fun optDescription(opt: Opt): String {
    val category = Labels.optCategories.find { it.first == opt.category }?.second ?: opt.category
    return "${opt.code} · $category"
}

/** Batas kasar Kabupaten Jember (termasuk Pulau Nusa Barong) dengan sedikit kelonggaran. */
private val JEMBER_LAT = -8.75..-7.80
private val JEMBER_LNG = 113.15..114.15

/** Cadangan offline: hanya komoditas yang pasti ada di tabel referensi server (ubi tidak ada). */
private val FALLBACK_CROPS = setOf("padi", "jagung", "kedelai")
