package id.my.jagapadi.lapangan.ui

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.PressInteraction
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.ArrowDropDown
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.CloudOff
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonColors
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Labels
import java.text.DecimalFormat
import java.text.DecimalFormatSymbols
import java.time.Instant
import java.time.LocalDate
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.ZoneOffset
import java.time.format.DateTimeFormatter
import java.util.Locale

// ---------- Pemuatan data ----------

/** State hasil muat: [data] lama tetap ada saat reload agar layar tidak berkedip. */
class Loader<T> internal constructor() {
    var data by mutableStateOf<T?>(null)
        internal set
    var error by mutableStateOf<String?>(null)
        internal set
    var loading by mutableStateOf(true)
        internal set
    internal var version by mutableIntStateOf(0)

    fun reload() {
        version++
    }
}

/** Jalankan [block] saat tampil / [keys] berubah / reload(). Galat API masuk ke [Loader.error]. */
@Composable
fun <T> rememberLoader(vararg keys: Any?, block: suspend () -> T): Loader<T> {
    val loader = remember(*keys) { Loader<T>() }
    val current by rememberUpdatedState(block)
    LaunchedEffect(loader, loader.version) {
        loader.loading = true
        try {
            loader.data = current()
            loader.error = null
        } catch (e: ApiException) {
            loader.error = e.message
        } finally {
            loader.loading = false
        }
    }
    return loader
}

/** Tampilkan memuat / galat + "Coba lagi" / isi. */
@Composable
fun <T : Any> LoaderBox(loader: Loader<T>, modifier: Modifier = Modifier, content: @Composable (T) -> Unit) {
    val data = loader.data
    when {
        data != null -> Column(modifier) {
            if (loader.loading) LinearProgressIndicator(Modifier.fillMaxWidth())
            loader.error?.let { MessageBox("$it Menampilkan data terakhir.", isError = false) }
            content(data)
        }
        loader.error != null && !loader.loading ->
            EmptyState(Icons.Filled.CloudOff, "Gagal memuat", loader.error, modifier, "Coba lagi", loader::reload)
        else -> Box(modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
    }
}

@Composable
fun EmptyState(
    icon: ImageVector,
    title: String,
    message: String? = null,
    modifier: Modifier = Modifier,
    actionLabel: String? = null,
    onAction: () -> Unit = {},
) {
    Column(
        modifier.fillMaxWidth().padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Icon(icon, null, Modifier.size(48.dp), tint = MaterialTheme.colorScheme.outline)
        Text(title, style = MaterialTheme.typography.titleMedium, textAlign = TextAlign.Center)
        if (message != null) {
            Text(
                message,
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
            )
        }
        if (actionLabel != null) Button(onAction) { Text(actionLabel) }
    }
}

// ---------- Tata letak ----------

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AppTopBar(title: String, onBack: (() -> Unit)? = null, actions: @Composable RowScope.() -> Unit = {}) {
    val extra = MaterialTheme.extra
    TopAppBar(
        title = { Text(title, maxLines = 1, overflow = TextOverflow.Ellipsis, fontWeight = FontWeight.SemiBold) },
        navigationIcon = {
            if (onBack != null) IconButton(onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Kembali") }
        },
        actions = actions,
        colors = TopAppBarDefaults.topAppBarColors(
            containerColor = extra.header,
            titleContentColor = extra.onHeader,
            navigationIconContentColor = extra.onHeader,
            actionIconContentColor = extra.onHeader,
        ),
    )
}

@Composable
fun SectionCard(
    modifier: Modifier = Modifier,
    title: String? = null,
    onClick: (() -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    val shape = RoundedCornerShape(16.dp)
    val colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
    val border = BorderStroke(1.dp, MaterialTheme.colorScheme.outlineVariant)
    val body: @Composable ColumnScope.() -> Unit = {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            if (title != null) Text(title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            content()
        }
    }
    if (onClick != null) {
        Card(onClick, modifier.fillMaxWidth(), shape = shape, colors = colors, border = border, content = body)
    } else {
        Card(modifier.fillMaxWidth(), shape = shape, colors = colors, border = border, content = body)
    }
}

/** Baris label–nilai pada layar detail; nilai kosong tampil "—". */
@Composable
fun InfoRow(label: String, value: String?) {
    Column(Modifier.fillMaxWidth()) {
        Text(label, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(if (value.isNullOrBlank()) "—" else value, style = MaterialTheme.typography.bodyLarge)
    }
}

@Composable
fun Chip(text: String, colors: ChipColors) {
    Text(
        text,
        Modifier.background(colors.background, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 4.dp),
        color = colors.content,
        style = MaterialTheme.typography.labelMedium,
        fontWeight = FontWeight.SemiBold,
        maxLines = 1,
    )
}

/** [status]: kode dari API (Draf, Submitted, ...); juga untuk status usulan OPT. */
@Composable
fun StatusChip(status: String) {
    val extra = MaterialTheme.extra
    Chip(
        Labels.status(status),
        when (status) {
            "Submitted" -> extra.sent
            "Diverifikasi", "Disetujui" -> extra.verified
            "Ditolak" -> extra.rejected
            "Menunggu" -> extra.warning
            "Diarsipkan" -> extra.archived
            else -> extra.draft
        },
    )
}

/** Kotak pesan galat (merah) atau peringatan (kuning). */
@Composable
fun MessageBox(message: String, isError: Boolean = true) {
    val colors = if (isError) MaterialTheme.extra.rejected else MaterialTheme.extra.warning
    Text(
        message,
        Modifier.fillMaxWidth().background(colors.background, RoundedCornerShape(12.dp)).padding(12.dp),
        color = colors.content,
        style = MaterialTheme.typography.bodyMedium,
    )
}

/** Tombol utama lebar penuh 52 dp dengan indikator proses. */
@Composable
fun PrimaryButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    loading: Boolean = false,
    enabled: Boolean = true,
    colors: ButtonColors = ButtonDefaults.buttonColors(),
) {
    Button(
        onClick,
        modifier.fillMaxWidth().heightIn(min = 52.dp),
        enabled = enabled && !loading,
        shape = RoundedCornerShape(12.dp),
        colors = colors,
    ) {
        if (loading) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Text(text)
    }
}

// ---------- Isian ----------

data class Option<T>(val value: T, val label: String, val description: String? = null)

/** Isian teks standar; [error] tampil merah di bawahnya. */
@Composable
fun FormTextField(
    label: String,
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    error: String? = null,
    hint: String? = null,
    minLines: Int = 1,
    maxLength: Int = Int.MAX_VALUE,
    keyboardOptions: KeyboardOptions = KeyboardOptions.Default,
) {
    OutlinedTextField(
        value = value,
        onValueChange = { onValueChange(it.take(maxLength)) },
        modifier = modifier.fillMaxWidth(),
        label = { Text(label) },
        isError = error != null,
        supportingText = (error ?: hint)?.let { text -> { Text(text) } },
        minLines = minLines,
        singleLine = minLines == 1,
        keyboardOptions = keyboardOptions,
        shape = RoundedCornerShape(12.dp),
    )
}

@Composable
private fun ReadOnlyField(
    label: String,
    text: String,
    icon: ImageVector,
    enabled: Boolean,
    error: String?,
    hint: String?,
    onClick: () -> Unit,
) {
    val interaction = remember { MutableInteractionSource() }
    val click by rememberUpdatedState(onClick)
    LaunchedEffect(interaction) {
        interaction.interactions.collect { if (it is PressInteraction.Release) click() }
    }
    OutlinedTextField(
        value = text,
        onValueChange = {},
        modifier = Modifier.fillMaxWidth(),
        enabled = enabled,
        readOnly = true,
        label = { Text(label) },
        isError = error != null,
        supportingText = (error ?: hint)?.let { value -> { Text(value) } },
        trailingIcon = { Icon(icon, null) },
        interactionSource = interaction,
        shape = RoundedCornerShape(12.dp),
    )
}

/**
 * Dropdown untuk semua pilihan: membuka lembar bawah, dengan kotak cari bila pilihannya lebih dari 8.
 * Kecamatan, desa, SLS, OPT, dan kode kamus semuanya memakai ini.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun <T> PickerField(
    label: String,
    options: List<Option<T>>,
    selected: T?,
    onSelect: (T?) -> Unit,
    enabled: Boolean = true,
    error: String? = null,
    hint: String? = null,
    clearable: Boolean = false,
) {
    var open by remember { mutableStateOf(false) }
    val text = options.find { it.value == selected }?.label.orEmpty()
    ReadOnlyField(label, text, Icons.Filled.ArrowDropDown, enabled, error, hint) { open = true }
    if (!open) return
    var query by remember { mutableStateOf("") }
    val shown = remember(options, query) {
        val words = query.lowercase().split(' ').filter { it.isNotBlank() }
        options.filter { option ->
            val haystack = "${option.label} ${option.description.orEmpty()}".lowercase()
            words.all { it in haystack }
        }
    }
    ModalBottomSheet({ open = false }, sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)) {
        Column(Modifier.fillMaxWidth().then(if (options.size > 8) Modifier.fillMaxHeight(0.85f) else Modifier)) {
            Text(
                label,
                Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
                style = MaterialTheme.typography.titleLarge,
                fontWeight = FontWeight.SemiBold,
            )
            if (options.size > 8) {
                OutlinedTextField(
                    query,
                    { query = it },
                    Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 8.dp),
                    placeholder = { Text("Cari…") },
                    leadingIcon = { Icon(Icons.Filled.Search, null) },
                    singleLine = true,
                    shape = RoundedCornerShape(12.dp),
                )
            }
            LazyColumn {
                if (clearable && selected != null) {
                    item {
                        PickerRow("Kosongkan pilihan", null, false) {
                            onSelect(null)
                            open = false
                        }
                    }
                }
                items(shown) { option ->
                    PickerRow(option.label, option.description, option.value == selected) {
                        onSelect(option.value)
                        open = false
                    }
                }
                if (shown.isEmpty()) item { Text("Tidak ada pilihan yang cocok.", Modifier.padding(20.dp)) }
            }
        }
    }
}

@Composable
private fun PickerRow(label: String, description: String?, selected: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clickable(onClick = onClick)
            .background(if (selected) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surface)
            .heightIn(min = 56.dp).padding(horizontal = 20.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(
                label,
                style = MaterialTheme.typography.bodyLarge,
                color = if (selected) MaterialTheme.colorScheme.onPrimaryContainer else MaterialTheme.colorScheme.onSurface,
            )
            if (!description.isNullOrBlank()) {
                Text(description, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
        if (selected) Icon(Icons.Filled.Check, "Terpilih", tint = MaterialTheme.colorScheme.onPrimaryContainer)
    }
    HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
}

/** [value]/[onChange] memakai format API `yyyy-MM-dd`. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DateField(
    label: String,
    value: String?,
    onChange: (String) -> Unit,
    min: LocalDate? = null,
    max: LocalDate = LocalDate.now(),
    error: String? = null,
    hint: String? = null,
) {
    var open by remember { mutableStateOf(false) }
    ReadOnlyField(label, value?.let(::formatDate).orEmpty(), Icons.Filled.CalendarMonth, true, error, hint) { open = true }
    if (!open) return
    val state = rememberDatePickerState(
        initialSelectedDateMillis = value?.let { runCatching { LocalDate.parse(it) }.getOrNull() }
            ?.atStartOfDay(ZoneOffset.UTC)?.toInstant()?.toEpochMilli(),
        selectableDates = object : SelectableDates {
            override fun isSelectableDate(utcTimeMillis: Long): Boolean {
                val date = Instant.ofEpochMilli(utcTimeMillis).atZone(ZoneOffset.UTC).toLocalDate()
                return !date.isAfter(max) && (min == null || !date.isBefore(min))
            }
        },
    )
    DatePickerDialog(
        onDismissRequest = { open = false },
        confirmButton = {
            TextButton({
                state.selectedDateMillis?.let {
                    onChange(Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString())
                }
                open = false
            }) { Text("Pilih") }
        },
        dismissButton = { TextButton({ open = false }) { Text("Batal") } },
    ) { DatePicker(state) }
}

// ---------- Format ----------

private val Indonesian: Locale = Locale.forLanguageTag("id-ID")
private val Jakarta: ZoneId = ZoneId.of("Asia/Jakarta")

/** "2026-12-12" atau ISO lengkap -> "12 Des 2026". */
fun formatDate(value: String?): String = runCatching {
    LocalDate.parse(value!!.take(10)).format(DateTimeFormatter.ofPattern("d MMM yyyy", Indonesian))
}.getOrDefault(value ?: "—")

/** ISO dengan zona -> "12 Des 2026 14.05" WIB. */
fun formatDateTime(value: String?): String = runCatching {
    OffsetDateTime.parse(value!!).atZoneSameInstant(Jakarta).format(DateTimeFormatter.ofPattern("d MMM yyyy HH.mm", Indonesian))
}.getOrElse { formatDate(value) }

/** 1.50 -> "1,5"; null -> "—". */
fun formatNumber(value: Double?, unit: String = ""): String {
    if (value == null) return "—"
    return "${DecimalFormat("#,##0.####", DecimalFormatSymbols(Indonesian)).format(value)} $unit".trim()
}
