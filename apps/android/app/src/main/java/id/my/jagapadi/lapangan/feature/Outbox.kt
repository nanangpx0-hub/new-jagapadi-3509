package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CloudDone
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.OutboxItem
import id.my.jagapadi.lapangan.core.OutboxStatus
import id.my.jagapadi.lapangan.core.SendResult
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.EmptyState
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.LocalApp
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale
import kotlinx.coroutines.launch

@Composable
fun OutboxScreen(nav: Navigator) {
    val app = LocalApp.current
    val session by app.session.session.collectAsStateWithLifecycle()
    val userId = session?.user?.id ?: return
    val revision by app.outbox.revision.collectAsStateWithLifecycle()
    val syncing by app.syncer.syncing.collectAsStateWithLifecycle()
    var items by remember { mutableStateOf<List<OutboxItem>>(emptyList()) }
    var actionError by remember { mutableStateOf<String?>(null) }
    var busyId by remember { mutableStateOf<String?>(null) }
    var confirmDeleteId by rememberSaveable { mutableStateOf<String?>(null) }
    var loaded by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(revision, userId) {
        items = app.outbox.list(userId)
        loaded = true
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar("Antrian")
        when {
            !loaded -> {
                Column(Modifier.weight(1f).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text("Memuat antrian...", style = MaterialTheme.typography.bodyMedium)
                }
            }

            items.isEmpty() -> EmptyState(
                Icons.Filled.CloudDone,
                "Semua laporan sudah terkirim",
                "Laporan yang menunggu jaringan akan muncul di sini.",
                Modifier.weight(1f),
            )

            else -> {
                LazyColumn(
                    modifier = Modifier.weight(1f),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item(key = "sync-all") {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            PrimaryButton(
                                text = "Kirim semua sekarang",
                                onClick = {
                                    scope.launch {
                                        busyId = "__all__"
                                        actionError = null
                                        try {
                                            val hasPending = app.syncer.syncAll(userId)
                                            if (hasPending) {
                                                actionError = "Sebagian laporan belum berhasil terkirim. Coba lagi saat jaringan stabil."
                                            }
                                        } finally {
                                            busyId = null
                                        }
                                    }
                                },
                                loading = syncing && busyId == "__all__",
                                enabled = busyId == null && !syncing,
                            )
                            actionError?.let { MessageBox(it) }
                        }
                    }
                    items(items, key = { it.id }) { item ->
                        OutboxCard(
                            item = item,
                            busy = busyId == item.id || (syncing && busyId == "__all__"),
                            enabled = busyId == null && !syncing,
                            onRetry = {
                                scope.launch {
                                    busyId = item.id
                                    actionError = null
                                    try {
                                        when (val result = app.syncer.sendNow(item.id)) {
                                            is SendResult.Sent -> actionError = null
                                            is SendResult.Deferred -> actionError = result.message
                                            is SendResult.Rejected -> actionError = result.message
                                        }
                                    } finally {
                                        busyId = null
                                    }
                                }
                            },
                            onEdit = { nav.editOutbox(item.id) },
                            onDelete = { confirmDeleteId = item.id },
                        )
                    }
                }
            }
        }
    }

    val deleteId = confirmDeleteId
    if (deleteId != null) {
        AlertDialog(
            onDismissRequest = { confirmDeleteId = null },
            title = { Text("Hapus laporan antrian?") },
            text = { Text("Laporan yang dihapus dari antrian tidak akan terkirim ke server.") },
            confirmButton = {
                TextButton(onClick = {
                    confirmDeleteId = null
                    scope.launch {
                        busyId = deleteId
                        actionError = null
                        try {
                            app.syncer.discard(deleteId)
                        } finally {
                            busyId = null
                        }
                    }
                }) { Text("Hapus") }
            },
            dismissButton = {
                TextButton(onClick = { confirmDeleteId = null }) { Text("Batal") }
            },
        )
    }
}

@Composable
private fun OutboxCard(
    item: OutboxItem,
    busy: Boolean,
    enabled: Boolean,
    onRetry: () -> Unit,
    onEdit: () -> Unit,
    onDelete: () -> Unit,
) {
    val actionLabel = if (item.field("action") == "draft") "Draf" else "Kirim"
    val statusLabel = when (item.status) {
        OutboxStatus.QUEUED -> "Menunggu jaringan"
        OutboxStatus.FAILED -> "Perlu diperbaiki"
    }
    SectionCard(title = Labels.type(item.field("report_type"))) {
        Text(actionLabel, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
        Text(statusLabel, style = MaterialTheme.typography.bodyMedium)
        Text("Dibuat: ${formatOutboxTime(item.createdAt)}", style = MaterialTheme.typography.bodySmall)
        Text("Foto: ${item.photoNames.size}", style = MaterialTheme.typography.bodySmall)
        if (!item.lastError.isNullOrBlank()) {
            MessageBox(item.lastError, isError = item.status == OutboxStatus.FAILED)
        }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
            TextButton(onClick = onRetry, enabled = enabled && !busy) { Text(if (busy) "Memproses…" else "Coba lagi") }
            TextButton(onClick = onEdit, enabled = enabled && !busy) { Text("Perbaiki") }
            TextButton(onClick = onDelete, enabled = enabled && !busy) { Text("Hapus") }
        }
    }
}

private fun formatOutboxTime(epochMillis: Long): String = runCatching {
    Instant.ofEpochMilli(epochMillis)
        .atZone(ZoneId.of("Asia/Jakarta"))
        .format(DateTimeFormatter.ofPattern("d MMM yyyy HH.mm", Locale.forLanguageTag("id-ID")))
}.getOrDefault(epochMillis.toString())
