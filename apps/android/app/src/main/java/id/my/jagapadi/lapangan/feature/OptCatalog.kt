package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.BugReport
import androidx.compose.material.icons.filled.SearchOff
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Opt
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.Chip
import id.my.jagapadi.lapangan.ui.EmptyState
import id.my.jagapadi.lapangan.ui.FormTextField
import id.my.jagapadi.lapangan.ui.InfoRow
import id.my.jagapadi.lapangan.ui.LoaderBox
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.extra
import id.my.jagapadi.lapangan.ui.formatNumber
import id.my.jagapadi.lapangan.ui.rememberLoader

private fun categoryLabel(code: String) = Labels.optCategories.find { it.first == code }?.second ?: code

@Composable
fun OptListScreen(nav: Navigator) {
    val app = LocalApp.current
    val loader = rememberLoader { app.reference.opts() }
    var query by rememberSaveable { mutableStateOf("") }
    var category by rememberSaveable { mutableStateOf<String?>(null) }
    var crop by rememberSaveable { mutableStateOf<String?>(null) }

    Column(Modifier.fillMaxSize()) {
        AppTopBar("Katalog OPT", onBack = nav::back) {
            TextButton(
                onClick = nav::proposals,
                colors = ButtonDefaults.textButtonColors(contentColor = MaterialTheme.extra.onHeader),
            ) { Text("Usulkan") }
        }
        LoaderBox(loader, Modifier.weight(1f)) { opts ->
            val shown = remember(opts, query, category, crop) {
                val text = query.trim().lowercase()
                opts.filter { opt ->
                    (category == null || opt.category == category) &&
                        (crop == null || opt.targetCrop == crop) &&
                        (text.isEmpty() || listOf(opt.name, opt.scientificName, opt.localName, opt.code)
                            .any { it != null && text in it.lowercase() })
                }
            }
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item(key = "filter") {
                    Column {
                        FormTextField("Cari nama atau kode OPT", query, { query = it })
                        FilterRow(Labels.optCategories, category) { category = it }
                        FilterRow(Labels.crops, crop) { crop = it }
                    }
                }
                if (shown.isEmpty()) {
                    item(key = "empty") { EmptyState(Icons.Filled.SearchOff, "OPT tidak ditemukan", "Ubah kata kunci atau filter.") }
                }
                items(shown, key = { it.id }) { opt -> OptCard(opt) { nav.opt(opt.id) } }
            }
        }
    }
}

/** Ketuk chip terpilih untuk membatalkan filter. */
@Composable
private fun FilterRow(options: List<Pair<String, String>>, selected: String?, onSelect: (String?) -> Unit) {
    LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        items(options, key = { it.first }) { (value, label) ->
            FilterChip(
                selected = selected == value,
                onClick = { onSelect(if (selected == value) null else value) },
                label = { Text(label) },
            )
        }
    }
}

@Composable
private fun OptCard(opt: Opt, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
            OptPhoto(opt, Modifier.size(72.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(opt.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                ScientificName(opt)
                Text(
                    "${categoryLabel(opt.category)} · ${Labels.crop(opt.targetCrop)}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                DangerChip(opt.dangerLevel)
            }
        }
    }
}

@Composable
private fun ScientificName(opt: Opt) {
    if (opt.scientificName.isNullOrBlank()) return
    Text(
        opt.scientificName,
        style = MaterialTheme.typography.bodyMedium,
        fontStyle = FontStyle.Italic,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
    )
}

@Composable
private fun DangerChip(level: String?) {
    if (level.isNullOrBlank()) return
    val extra = MaterialTheme.extra
    Chip(
        "Bahaya $level",
        when (level) {
            "Tinggi" -> extra.rejected
            "Sedang" -> extra.warning
            else -> extra.verified
        },
    )
}

@Composable
private fun OptPhoto(opt: Opt, modifier: Modifier) {
    val app = LocalApp.current
    Box(
        modifier.clip(RoundedCornerShape(12.dp)).background(MaterialTheme.colorScheme.surfaceContainerHighest),
        contentAlignment = Alignment.Center,
    ) {
        // Ikon di belakang foto: tetap terlihat bila foto tidak ada atau gagal dimuat (offline).
        Icon(Icons.Filled.BugReport, null, tint = MaterialTheme.colorScheme.outline)
        if (!opt.photoUrl.isNullOrBlank()) {
            AsyncImage(
                model = app.api.absoluteUrl(opt.photoUrl),
                contentDescription = "Foto ${opt.name}",
                modifier = Modifier.matchParentSize(),
                contentScale = ContentScale.Crop,
            )
        }
    }
}

@Composable
fun OptDetailScreen(nav: Navigator, optId: Long) {
    val app = LocalApp.current
    val loader = rememberLoader(optId) { app.reference.opts() }
    Column(Modifier.fillMaxSize()) {
        AppTopBar("Detail OPT", onBack = nav::back)
        LoaderBox(loader, Modifier.weight(1f)) { opts ->
            val opt = opts.find { it.id == optId }
            if (opt == null) EmptyState(Icons.Filled.SearchOff, "OPT tidak ditemukan") else OptDetail(opt)
        }
    }
}

@Composable
private fun OptDetail(opt: Opt) {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        if (!opt.photoUrl.isNullOrBlank()) {
            OptPhoto(opt, Modifier.fillMaxWidth().aspectRatio(4f / 3f))
            val credit = listOfNotNull(opt.photoCredit, opt.photoLicense).filter { it.isNotBlank() }.joinToString(" · ")
            if (credit.isNotEmpty()) {
                Text("Foto: $credit", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
        SectionCard {
            Text(opt.name, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.SemiBold)
            ScientificName(opt)
            DangerChip(opt.dangerLevel)
            InfoRow("Kode", opt.code)
            if (!opt.localName.isNullOrBlank()) InfoRow("Nama lokal", opt.localName)
            InfoRow("Kategori", categoryLabel(opt.category))
            InfoRow("Tanaman sasaran", Labels.crop(opt.targetCrop))
            if (opt.etlReference != null) InfoRow("Ambang kendali", formatNumber(opt.etlReference, opt.etlUnit.orEmpty()))
        }
        TextSection("Gejala serangan", opt.attackSigns)
        TextSection("Deskripsi", opt.description)
        TextSection("Pengendalian", opt.management)
    }
}

@Composable
private fun TextSection(title: String, text: String?) {
    if (text.isNullOrBlank()) return
    SectionCard(title = title) { Text(text, style = MaterialTheme.typography.bodyLarge) }
}
