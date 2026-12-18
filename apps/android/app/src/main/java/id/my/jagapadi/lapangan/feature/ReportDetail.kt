package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Send
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import coil.compose.AsyncImage
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.CropPhases
import id.my.jagapadi.lapangan.core.Followup
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.core.ReportDraft
import id.my.jagapadi.lapangan.core.StatusHistory
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.DateField
import id.my.jagapadi.lapangan.ui.FormTextField
import id.my.jagapadi.lapangan.ui.InfoRow
import id.my.jagapadi.lapangan.ui.LoaderBox
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MapPoint
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.Option
import id.my.jagapadi.lapangan.ui.OsmMap
import id.my.jagapadi.lapangan.ui.PickerField
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.StatusChip
import id.my.jagapadi.lapangan.ui.formatDate
import id.my.jagapadi.lapangan.ui.formatDateTime
import id.my.jagapadi.lapangan.ui.formatNumber
import id.my.jagapadi.lapangan.ui.rememberLoader
import java.time.LocalDate
import kotlinx.coroutines.launch
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReportDetailScreen(nav: Navigator, reportId: Long) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val session by app.session.session.collectAsStateWithLifecycle()
    val loader = rememberLoader(reportId) { app.api.report(reportId) }

    var hasResumed by remember(reportId) { mutableStateOf(false) }
    LifecycleResumeEffect(reportId) {
        if (hasResumed) {
            loader.reload()
        } else {
            hasResumed = true
        }
        onPauseOrDispose { }
    }

    var actionError by remember { mutableStateOf<String?>(null) }
    var actionBusy by remember { mutableStateOf(false) }
    var showDeleteConfirm by remember { mutableStateOf(false) }
    var showRejectDialog by rememberSaveable { mutableStateOf(false) }
    var showFollowupSheet by rememberSaveable { mutableStateOf(false) }
    var previewPhoto by remember { mutableStateOf<String?>(null) }

    /** Jalankan aksi validasi lalu muat ulang; galat server (mis. sudah divalidasi orang lain) ditampilkan. */
    fun review(action: suspend () -> Unit) {
        if (actionBusy) return
        actionBusy = true
        scope.launch {
            try {
                action()
                actionError = null
                showRejectDialog = false
                loader.reload()
            } catch (e: ApiException) {
                actionError = e.message
            } finally {
                actionBusy = false
            }
        }
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar("Detail Laporan", onBack = nav::back)
        LoaderBox(loader, Modifier.weight(1f)) { report ->
            val user = session?.user
            val isOwner = user != null && report.isOwnedBy(user)
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                ReportStatusSection(report, showReporter = !isOwner)

                if (report.status == "Ditolak" && !report.verificationNotes.isNullOrBlank()) {
                    MessageBox("Catatan verifikasi: ${report.verificationNotes}", isError = true)
                }

                if (report.photos.isNotEmpty()) {
                    PhotoSection(
                        photos = report.photos.map { app.api.photoUrl(it.filePath) },
                        onOpen = { previewPhoto = it },
                    )
                }

                DetailSection(report = report, kamusLabel = { key, code -> app.kamus.label(key, code) })
                LocationSection(report)
                TimeSection(report)

                if (!report.notes.isNullOrBlank()) {
                    SectionCard(title = "Catatan") {
                        Text(report.notes ?: "", style = MaterialTheme.typography.bodyLarge)
                    }
                }

                if (report.statusHistories.isNotEmpty()) {
                    HistorySection(report.statusHistories)
                }

                if (report.followups.isNotEmpty()) {
                    FollowupSection(report.followups, kamusLabel = { key, code -> app.kamus.label(key, code) })
                }

                if (!showFollowupSheet && !showRejectDialog) actionError?.let { MessageBox(it) }
                if (user != null && report.canBeVerifiedBy(user)) {
                    ReviewSection(
                        busy = actionBusy,
                        onVerify = { notes -> review { app.api.verifyReport(report.id, notes) } },
                        onReject = {
                            actionError = null
                            showRejectDialog = true
                        },
                    )
                }
                // Edit, kirim, hapus, dan tindak lanjut hanya untuk pemilik laporan.
                if (isOwner) ActionSection(
                    report = report,
                    busy = actionBusy,
                    onEdit = { nav.editReport(report.id) },
                    onSubmit = {
                        if (actionBusy) return@ActionSection
                        if (report.photos.isEmpty()) {
                            actionError = "Laporan belum memiliki foto. Lengkapi foto melalui Edit sebelum mengirim."
                            nav.editReport(report.id)
                            return@ActionSection
                        }
                        actionBusy = true
                        scope.launch {
                            try {
                                app.api.submitReport(report.id)
                                actionError = null
                                loader.reload()
                            } catch (e: ApiException) {
                                actionError = e.message
                            } finally {
                                actionBusy = false
                            }
                        }
                    },
                    onDelete = { showDeleteConfirm = true },
                    onAddFollowup = {
                        actionError = null
                        showFollowupSheet = true
                    },
                )
            }
        }
    }

    val report = loader.data
    if (showDeleteConfirm && report != null) {
        AlertDialog(
            onDismissRequest = { if (!actionBusy) showDeleteConfirm = false },
            title = { Text("Hapus laporan?") },
            text = { Text("Laporan draf ini akan dihapus dari server. Tindakan ini tidak dapat dibatalkan.") },
            confirmButton = {
                TextButton(
                    onClick = {
                        if (actionBusy) return@TextButton
                        actionBusy = true
                        scope.launch {
                            try {
                                app.api.deleteReport(report.id)
                                actionError = null
                                showDeleteConfirm = false
                                nav.back()
                            } catch (e: ApiException) {
                                actionError = e.message
                            } finally {
                                actionBusy = false
                            }
                        }
                    },
                    enabled = !actionBusy,
                ) { Text("Hapus") }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteConfirm = false }, enabled = !actionBusy) { Text("Batal") }
            },
        )
    }

    if (showRejectDialog && report != null) {
        RejectDialog(
            busy = actionBusy,
            serverError = actionError,
            onDismiss = { if (!actionBusy) showRejectDialog = false },
            onReject = { reason -> review { app.api.rejectReport(report.id, reason) } },
        )
    }

    if (showFollowupSheet && report != null) {
        FollowupSheet(
            busy = actionBusy,
            serverError = actionError,
            onDismiss = { if (!actionBusy) showFollowupSheet = false },
            controlMethodOptions = app.kamus.options("followup.control_method").map { Option(it.kode, it.label) },
            outcomeOptions = app.kamus.options("followup.outcome_status").map { Option(it.kode, it.label) },
            onSubmit = { actionDate, controlMethod, outcomeStatus, controlledAreaHa, chemicals, notes ->
                if (actionBusy) return@FollowupSheet
                actionBusy = true
                scope.launch {
                    try {
                        val payload = buildJsonObject {
                            put("action_date", actionDate)
                            put("control_method", controlMethod)
                            put("outcome_status", outcomeStatus)
                            controlledAreaHa?.let { put("controlled_area_ha", it) }
                            if (!chemicals.isNullOrBlank()) put("chemicals_or_agents_used", chemicals.trim())
                            if (!notes.isNullOrBlank()) put("notes", notes.trim())
                        }
                        app.api.addFollowup(report.id, payload)
                        actionError = null
                        showFollowupSheet = false
                        loader.reload()
                    } catch (e: ApiException) {
                        actionError = e.message
                    } finally {
                        actionBusy = false
                    }
                }
            },
        )
    }

    val photoUrl = previewPhoto
    if (photoUrl != null) {
        Dialog(
            onDismissRequest = { previewPhoto = null },
            properties = DialogProperties(usePlatformDefaultWidth = false),
        ) {
            Box(
                Modifier.fillMaxSize().background(MaterialTheme.colorScheme.scrim.copy(alpha = 0.92f))
                    .clickable { previewPhoto = null },
                contentAlignment = Alignment.Center,
            ) {
                AsyncImage(
                    model = photoUrl,
                    contentDescription = "Foto laporan layar penuh",
                    modifier = Modifier.fillMaxWidth().padding(16.dp),
                    contentScale = ContentScale.Fit,
                )
            }
        }
    }
}

@Composable
private fun ReportStatusSection(report: Report, showReporter: Boolean) {
    SectionCard(title = "Status Laporan") {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(Labels.type(report.reportType), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.SemiBold)
                Text(report.reportNumber ?: "Belum ada nomor laporan", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            StatusChip(report.status)
        }
        if (showReporter) InfoRow("Pelapor", report.user?.name)
    }
}

@Composable
private fun PhotoSection(photos: List<String>, onOpen: (String) -> Unit) {
    SectionCard(title = "Foto Bukti") {
        LazyRow(horizontalArrangement = Arrangement.spacedBy(10.dp), contentPadding = PaddingValues(horizontal = 2.dp)) {
            items(photos, key = { it }) { url ->
                AsyncImage(
                    model = url,
                    contentDescription = "Foto laporan",
                    modifier = Modifier.size(120.dp).clip(RoundedCornerShape(12.dp))
                        .background(MaterialTheme.colorScheme.surfaceVariant)
                        .clickable { onOpen(url) },
                    contentScale = ContentScale.Crop,
                )
            }
        }
        Text("Ketuk foto untuk memperbesar.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun DetailSection(report: Report, kamusLabel: (String, String?) -> String) {
    val rows = detailRows(report, kamusLabel)
    if (rows.isEmpty()) return
    SectionCard(title = "Rincian ${Labels.type(report.reportType)}") {
        rows.forEach { (label, value) -> InfoRow(label, value) }
    }
}

private fun detailRows(report: Report, kamusLabel: (String, String?) -> String): List<Pair<String, String?>> {
    return when (report.reportType) {
        "pest" -> {
            val d = report.pestDetail ?: return emptyList()
            listOf(
                "OPT" to (d.opt?.name ?: d.optId?.let { "ID $it" }),
                "Nama ilmiah OPT" to d.opt?.scientificName,
                "Komoditas" to Labels.crop(d.cropType),
                "Umur tanaman (hari)" to d.cropAgeDays?.toString(),
                "Fase tanaman" to (CropPhases.fallback(d.cropType.orEmpty()).find { it.code == d.cropPhase }?.label ?: d.cropPhase),
                "Intensitas serangan" to kamusLabel("pest_detail.intensity_level", d.intensityLevel),
                "Luas terserang (ha)" to formatNumber(d.affectedAreaHa, "ha"),
                "Luas populasi (ha)" to formatNumber(d.threatenedAreaHa, "ha"),
                "Populasi terukur" to formatNumber(d.populationIntensity, d.etlUnit.orEmpty()),
                "Di atas ETL" to when (d.isAboveEtl) {
                    true -> "Ya"
                    false -> "Tidak"
                    null -> null
                },
                "Rekomendasi pengendalian" to d.controlRecommendation,
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        "irrigation" -> {
            val d = report.irrigationDetail ?: return emptyList()
            listOf(
                "Nama daerah irigasi / saluran" to d.irrigationAreaName,
                "Jenis saluran" to kamusLabel("irrigation_detail.channel_type", d.channelType),
                "Kondisi fisik" to kamusLabel("irrigation_detail.physical_condition", d.physicalCondition),
                "Status debit air" to kamusLabel("irrigation_detail.water_discharge_status", d.waterDischargeStatus),
                "Luas layanan (ha)" to formatNumber(d.serviceAreaHa, "ha"),
                "Status penanganan" to kamusLabel("irrigation_detail.repair_status", d.repairStatus),
                "Tindakan / keterangan" to d.actionTaken,
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        "fertilizer" -> {
            val d = report.fertilizerDetail ?: return emptyList()
            listOf(
                "Jenis pupuk" to kamusLabel("fertilizer_detail.fertilizer_type", d.fertilizerType),
                "Ketersediaan" to kamusLabel("fertilizer_detail.availability_status", d.availabilityStatus),
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        "harvest" -> {
            val d = report.harvestDetail ?: return emptyList()
            listOf(
                "Komoditas" to (Labels.crop(d.commodity).takeIf { !d.commodity.isNullOrBlank() } ?: d.commodity),
                "Varietas" to d.variety,
                "Luas panen (ha)" to formatNumber(d.harvestAreaHa, "ha"),
                "Volume panen" to formatNumber(d.harvestVolume, d.volumeUnit.orEmpty()),
                "Satuan volume" to d.volumeUnit,
                "Harga petani (Rp/kg)" to formatNumber(d.farmerPricePerKg, ""),
                "Jenis hasil" to d.yieldType,
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        "weather" -> {
            val d = report.weatherDetail ?: return emptyList()
            listOf(
                "Kondisi cuaca" to kamusLabel("weather_detail.weather_condition", d.weatherCondition),
                "Suhu (°C)" to formatNumber(d.temperatureC, "°C"),
                "Kelembapan (%)" to formatNumber(d.humidityPct, "%"),
                "Curah hujan (mm)" to formatNumber(d.rainfallMm, "mm"),
                "Kecepatan angin (km/jam)" to formatNumber(d.windSpeedKmh, "km/jam"),
                "Arah angin" to d.windDirection,
                "Luas terdampak (ha)" to formatNumber(d.impactedAreaHa, "ha"),
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        "equipment" -> {
            val d = report.equipmentDetail ?: return emptyList()
            listOf(
                "Kategori alsintan" to kamusLabel("equipment_detail.equipment_category", d.equipmentCategory),
                "Nama alat/sarana" to d.equipmentName,
                "Jumlah unit" to d.unitCount?.toString(),
                "Kondisi" to kamusLabel("equipment_detail.condition_status", d.conditionStatus),
                "Kelompok pemilik" to d.ownershipGroup,
            ).filter { !it.second.isNullOrBlank() && it.second != "—" }
        }
        else -> emptyList()
    }
}

@Composable
private fun LocationSection(report: Report) {
    val lat = report.latitude
    val lng = report.longitude
    val hasCoord = lat != null && lng != null
    SectionCard(title = "Lokasi") {
        InfoRow("Kecamatan", report.district?.name)
        InfoRow("Desa", report.village?.name)
        val slsLabel = report.sls?.let { "${it.displayCode} · ${it.name}" }
        InfoRow("SLS", slsLabel)
        InfoRow("Blok / Patokan", report.locationName)
        InfoRow("Alamat / Keterangan lokasi", report.addressDetail)
        val coordText = if (hasCoord) "${lat}, ${lng}" else null
        InfoRow("Koordinat", coordText)
        if (report.isCoordinateMismatch) {
            MessageBox("Koordinat berada di luar batas kecamatan/desa yang dipilih. Periksa kembali lokasi laporan.", isError = false)
        }
        if (hasCoord && lat != null && lng != null) {
            OsmMap(
                points = listOf(MapPoint(report.id, lat, lng, Labels.type(report.reportType))),
                modifier = Modifier.fillMaxWidth().height(200.dp).clip(RoundedCornerShape(12.dp)),
                center = MapPoint(report.id, lat, lng),
                zoom = 15.0,
            )
        }
    }
}

@Composable
private fun TimeSection(report: Report) {
    SectionCard(title = "Waktu") {
        InfoRow("Tanggal laporan", formatDate(report.reportDate))
        InfoRow("Tanggal kejadian", formatDate(report.eventDate))
    }
}

@Composable
private fun HistorySection(histories: List<StatusHistory>) {
    SectionCard(title = "Riwayat Status") {
        histories.forEach { item ->
            Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    StatusChip(item.toStatus)
                    Text(formatDateTime(item.createdAt), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                val actor = item.actor?.name
                if (!actor.isNullOrBlank()) {
                    Text("Oleh: $actor", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                if (!item.notes.isNullOrBlank()) {
                    Text(item.notes ?: "", style = MaterialTheme.typography.bodyMedium)
                }
            }
        }
    }
}

@Composable
private fun FollowupSection(followups: List<Followup>, kamusLabel: (String, String?) -> String) {
    SectionCard(title = "Tindak Lanjut") {
        followups.forEach { item ->
            Column(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(formatDate(item.actionDate), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                InfoRow("Cara pengendalian", kamusLabel("followup.control_method", item.controlMethod))
                InfoRow("Hasil", kamusLabel("followup.outcome_status", item.outcomeStatus))
                InfoRow("Luas dikendalikan (ha)", formatNumber(item.controlledAreaHa, "ha"))
                InfoRow("Bahan/agen", item.chemicals)
                InfoRow("Catatan", item.notes)
                InfoRow("Petugas", item.user?.name)
            }
        }
    }
}

@Composable
private fun ReviewSection(busy: Boolean, onVerify: (String) -> Unit, onReject: () -> Unit) {
    var notes by rememberSaveable { mutableStateOf("") }
    SectionCard(title = "Validasi Laporan") {
        FormTextField(
            label = "Catatan verifikasi (opsional)",
            value = notes,
            onValueChange = { notes = it },
            minLines = 2,
            maxLength = 1000,
        )
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
            OutlinedButton(
                onClick = onReject,
                enabled = !busy,
                modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
            ) { Text("Tolak") }
            Button(
                onClick = { onVerify(notes) },
                enabled = !busy,
                modifier = Modifier.weight(1f).heightIn(min = 48.dp),
            ) {
                if (busy) {
                    CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
                } else {
                    Icon(Icons.Filled.CheckCircle, contentDescription = null)
                    Text("  Verifikasi")
                }
            }
        }
    }
}

@Composable
private fun RejectDialog(busy: Boolean, serverError: String?, onDismiss: () -> Unit, onReject: (String) -> Unit) {
    var reason by rememberSaveable { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Tolak laporan?") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                serverError?.let { MessageBox(it) }
                FormTextField(
                    label = "Alasan penolakan *",
                    value = reason,
                    onValueChange = { reason = it },
                    hint = "Minimal 5 karakter. Alasan ini dibaca pelapor.",
                    minLines = 3,
                    maxLength = 1000,
                )
            }
        },
        confirmButton = {
            TextButton(onClick = { onReject(reason) }, enabled = !busy && reason.trim().length >= 5) { Text("Tolak") }
        },
        dismissButton = {
            TextButton(onClick = onDismiss, enabled = !busy) { Text("Batal") }
        },
    )
}

@Composable
private fun ActionSection(
    report: Report,
    busy: Boolean,
    onEdit: () -> Unit,
    onSubmit: () -> Unit,
    onDelete: () -> Unit,
    onAddFollowup: () -> Unit,
) {
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (report.isEditable) {
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                OutlinedButton(
                    onClick = onEdit,
                    enabled = !busy,
                    modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                ) {
                    Icon(Icons.Filled.Edit, contentDescription = null)
                    Text("  Edit")
                }
                Button(
                    onClick = onSubmit,
                    enabled = !busy,
                    modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                ) {
                    if (busy) {
                        CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
                    } else {
                        Icon(Icons.Filled.Send, contentDescription = null)
                        Text("  Kirim")
                    }
                }
            }
        }

        if (report.status == "Draf") {
            OutlinedButton(
                onClick = onDelete,
                enabled = !busy,
                modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
            ) {
                Icon(Icons.Filled.Delete, contentDescription = null)
                Text("  Hapus")
            }
        }

        if (report.reportType == "pest" && report.status == "Diverifikasi") {
            PrimaryButton(
                text = "Tambah tindak lanjut",
                onClick = onAddFollowup,
                enabled = !busy,
                loading = false,
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun FollowupSheet(
    busy: Boolean,
    serverError: String?,
    onDismiss: () -> Unit,
    controlMethodOptions: List<Option<String>>,
    outcomeOptions: List<Option<String>>,
    onSubmit: (String, String, String, Double?, String?, String?) -> Unit,
) {
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    var actionDate by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var controlMethod by rememberSaveable { mutableStateOf<String?>(null) }
    var outcomeStatus by rememberSaveable { mutableStateOf<String?>(null) }
    var controlledAreaHa by rememberSaveable { mutableStateOf("") }
    var chemicals by rememberSaveable { mutableStateOf("") }
    var notes by rememberSaveable { mutableStateOf("") }
    var localError by remember { mutableStateOf<String?>(null) }

    ModalBottomSheet(onDismissRequest = onDismiss, sheetState = sheetState) {
        Column(
            Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 24.dp).verticalScroll(rememberScrollState()),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text("Tambah Tindak Lanjut", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.SemiBold)
            // Pesan validasi hanya tampil selama masalahnya masih ada.
            val pendingError = localError?.let {
                when {
                    actionDate.isBlank() -> "Tanggal tindakan wajib diisi."
                    controlMethod.isNullOrBlank() -> "Cara pengendalian wajib dipilih."
                    outcomeStatus.isNullOrBlank() -> "Hasil wajib dipilih."
                    controlledAreaHa.isNotBlank() &&
                        ReportDraft.parseNumber(controlledAreaHa).let { it == null || it < 0 || it > 9999.99 } ->
                        "Luas dikendalikan harus angka 0 sampai 9.999,99."
                    else -> null
                }
            }
            (pendingError ?: serverError)?.let { MessageBox(it) }

            DateField(
                label = "Tanggal tindakan *",
                value = actionDate,
                onChange = { actionDate = it },
            )

            PickerField(
                label = "Cara pengendalian *",
                options = controlMethodOptions,
                selected = controlMethod,
                onSelect = { controlMethod = it },
                error = if (localError != null && controlMethod.isNullOrBlank()) "Wajib dipilih." else null,
            )

            PickerField(
                label = "Hasil *",
                options = outcomeOptions,
                selected = outcomeStatus,
                onSelect = { outcomeStatus = it },
                error = if (localError != null && outcomeStatus.isNullOrBlank()) "Wajib dipilih." else null,
            )

            FormTextField(
                label = "Luas dikendalikan (ha)",
                value = controlledAreaHa,
                onValueChange = { controlledAreaHa = it },
                hint = "Contoh: 1,5",
            )

            FormTextField(
                label = "Bahan / agen",
                value = chemicals,
                onValueChange = { chemicals = it },
                maxLength = 255,
            )

            FormTextField(
                label = "Catatan",
                value = notes,
                onValueChange = { notes = it },
                minLines = 3,
                maxLength = 1000,
            )

            PrimaryButton(
                text = "Simpan tindak lanjut",
                onClick = {
                    val method = controlMethod
                    val outcome = outcomeStatus
                    val area = ReportDraft.parseNumber(controlledAreaHa)
                    when {
                        actionDate.isBlank() -> localError = "Tanggal tindakan wajib diisi."
                        method.isNullOrBlank() -> localError = "Cara pengendalian wajib dipilih."
                        outcome.isNullOrBlank() -> localError = "Hasil wajib dipilih."
                        controlledAreaHa.isNotBlank() && (area == null || area < 0 || area > 9999.99) ->
                            localError = "Luas dikendalikan harus angka 0 sampai 9.999,99."
                        else -> {
                            localError = null
                            onSubmit(actionDate, method, outcome, area, chemicals, notes)
                        }
                    }
                },
                loading = busy,
                enabled = !busy,
            )
        }
    }
}
