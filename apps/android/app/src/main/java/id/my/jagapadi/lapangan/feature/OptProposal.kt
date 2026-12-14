package id.my.jagapadi.lapangan.feature

import android.net.Uri
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.BugReport
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.OptProposal
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.EmptyState
import id.my.jagapadi.lapangan.ui.FormTextField
import id.my.jagapadi.lapangan.ui.LoaderBox
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.Option
import id.my.jagapadi.lapangan.ui.PickerField
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.StatusChip
import id.my.jagapadi.lapangan.ui.formatDate
import id.my.jagapadi.lapangan.ui.rememberLoader
import java.io.File
import java.io.IOException
import kotlinx.coroutines.launch

@Composable
fun OptProposalScreen(nav: Navigator) {
    val app = LocalApp.current
    var formOpen by rememberSaveable { mutableStateOf(false) }
    val loader = rememberLoader { app.api.optProposals() }

    BackHandler(enabled = formOpen) { formOpen = false }
    Column(Modifier.fillMaxSize()) {
        AppTopBar(if (formOpen) "Usulkan OPT Baru" else "Usulan OPT Saya", onBack = { if (formOpen) formOpen = false else nav.back() })
        if (formOpen) {
            ProposalForm(Modifier.weight(1f)) {
                formOpen = false
                loader.reload()
            }
        } else {
            LoaderBox(loader, Modifier.weight(1f)) { proposals ->
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item(key = "new") { PrimaryButton("Usulkan OPT baru", { formOpen = true }) }
                    if (proposals.isEmpty()) {
                        item(key = "empty") {
                            EmptyState(Icons.Filled.BugReport, "Belum ada usulan", "Temukan OPT yang belum ada di katalog? Usulkan beserta fotonya.")
                        }
                    }
                    items(proposals, key = { it.id }) { ProposalCard(it) }
                }
            }
        }
    }
}

@Composable
private fun ProposalCard(proposal: OptProposal) {
    val app = LocalApp.current
    SectionCard {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
            if (!proposal.photoUrl.isNullOrBlank()) {
                AsyncImage(
                    model = app.api.absoluteUrl(proposal.photoUrl),
                    contentDescription = "Foto ${proposal.name}",
                    modifier = Modifier.size(64.dp).clip(RoundedCornerShape(12.dp)),
                    contentScale = ContentScale.Crop,
                )
            }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(proposal.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                Text(
                    "${Labels.crop(proposal.targetCrop)} · ${formatDate(proposal.createdAt)}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                StatusChip(proposal.status)
            }
        }
        if (!proposal.reviewNotes.isNullOrBlank()) MessageBox("Catatan peninjau: ${proposal.reviewNotes}", isError = false)
    }
}

@Composable
private fun ProposalForm(modifier: Modifier, onSent: () -> Unit) {
    val app = LocalApp.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var name by rememberSaveable { mutableStateOf("") }
    var scientificName by rememberSaveable { mutableStateOf("") }
    var localName by rememberSaveable { mutableStateOf("") }
    var category by rememberSaveable { mutableStateOf("hama") }
    var crop by rememberSaveable { mutableStateOf("padi") }
    var attackSigns by rememberSaveable { mutableStateOf("") }
    var description by rememberSaveable { mutableStateOf("") }
    var photoPath by rememberSaveable { mutableStateOf<String?>(null) }
    var cameraUri by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    fun addPhoto(uri: Uri) {
        scope.launch {
            busy = true
            try {
                photoPath = app.photos.process(uri).file.path
                error = null
            } catch (e: IOException) {
                error = e.message ?: "Foto tidak dapat diproses."
            } finally {
                busy = false
            }
        }
    }

    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { saved ->
        val uri = cameraUri
        if (saved && uri != null) addPhoto(Uri.parse(uri))
    }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri?.let(::addPhoto) }

    fun send() {
        val photo = photoPath?.let(::File)?.takeIf { it.exists() }
        error = when {
            name.isBlank() -> "Nama OPT wajib diisi."
            photo == null -> "Foto OPT wajib dilampirkan."
            else -> null
        }
        if (error != null || photo == null) return
        scope.launch {
            busy = true
            try {
                app.api.createOptProposal(
                    mapOf(
                        "name" to name,
                        "scientific_name" to scientificName,
                        "local_name" to localName,
                        "category" to category,
                        "target_crop" to crop,
                        "attack_signs" to attackSigns,
                        "description" to description,
                    ),
                    photo,
                )
                Toast.makeText(context, "Usulan terkirim. Menunggu peninjauan admin.", Toast.LENGTH_LONG).show()
                onSent()
            } catch (e: ApiException) {
                error = e.message
            } finally {
                busy = false
            }
        }
    }

    Column(
        modifier.verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        SectionCard(title = "Identitas OPT") {
            FormTextField("Nama OPT *", name, { name = it }, maxLength = 150)
            FormTextField("Nama ilmiah", scientificName, { scientificName = it }, maxLength = 200)
            FormTextField("Nama lokal", localName, { localName = it }, maxLength = 150)
            PickerField("Kategori", Labels.optCategories.map { Option(it.first, it.second) }, category, { category = it ?: category })
            PickerField("Tanaman sasaran", Labels.crops.map { Option(it.first, it.second) }, crop, { crop = it ?: crop })
        }
        SectionCard(title = "Keterangan") {
            FormTextField("Gejala serangan", attackSigns, { attackSigns = it }, minLines = 3, maxLength = 5000)
            FormTextField("Deskripsi", description, { description = it }, minLines = 3, maxLength = 5000)
        }
        SectionCard(title = "Foto *") {
            photoPath?.let {
                AsyncImage(
                    model = File(it),
                    contentDescription = "Foto usulan OPT",
                    modifier = Modifier.fillMaxWidth().aspectRatio(4f / 3f).clip(RoundedCornerShape(12.dp)),
                    contentScale = ContentScale.Crop,
                )
            }
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                OutlinedButton(
                    onClick = {
                        val uri = app.photos.newCameraUri()
                        cameraUri = uri.toString()
                        camera.launch(uri)
                    },
                    modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                    enabled = !busy,
                ) { Text("Kamera") }
                OutlinedButton(
                    onClick = { gallery.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) },
                    modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                    enabled = !busy,
                ) { Text("Galeri") }
            }
        }
        error?.let { MessageBox(it) }
        PrimaryButton("Kirim usulan", ::send, loading = busy)
    }
}
