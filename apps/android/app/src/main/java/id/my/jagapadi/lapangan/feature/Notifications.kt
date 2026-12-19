package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.NotificationsNone
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.AppNotification
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.EmptyState
import id.my.jagapadi.lapangan.ui.LoaderBox
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.extra
import id.my.jagapadi.lapangan.ui.formatDateTime
import id.my.jagapadi.lapangan.ui.rememberLoader
import kotlinx.coroutines.launch

@Composable
fun NotificationsScreen(nav: Navigator) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader("notifications") { app.api.notifications() }
    var marking by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val unread = loader.data?.unreadCount ?: 0

    fun markAllRead() {
        if (marking) return
        marking = true
        error = null
        scope.launch {
            try {
                app.api.readAllNotifications()
            } catch (e: ApiException) {
                error = e.message
            } finally {
                marking = false
                loader.reload()
            }
        }
    }

    fun open(item: AppNotification) {
        scope.launch {
            try {
                app.api.readNotification(item.id)
            } catch (e: ApiException) {
                // Penanda baca bersifat best effort; laporan tetap dibuka.
            }
            val reportId = item.reportId
            if (reportId != null) nav.report(reportId) else loader.reload()
        }
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar(
            "Notifikasi",
            onBack = nav::back,
            actions = {
                if (unread > 0) {
                    TextButton(
                        onClick = { markAllRead() },
                        enabled = !marking,
                        colors = ButtonDefaults.textButtonColors(contentColor = MaterialTheme.extra.onHeader),
                    ) {
                        Text("Tandai semua dibaca")
                    }
                }
            },
        )
        LoaderBox(loader, Modifier.weight(1f)) { list ->
            if (list.data.isEmpty()) {
                EmptyState(Icons.Filled.NotificationsNone, "Belum ada notifikasi")
            } else {
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    error?.let { message ->
                        item { MessageBox(message) }
                    }
                    items(list.data, key = { it.id }) { item ->
                        NotificationCard(item, item.readAt == null) { open(item) }
                    }
                }
            }
        }
    }
}

@Composable
private fun NotificationCard(item: AppNotification, unread: Boolean, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalAlignment = Alignment.Top,
        ) {
            if (unread) {
                Spacer(
                    Modifier.padding(top = 6.dp).size(8.dp)
                        .background(MaterialTheme.colorScheme.primary, CircleShape),
                )
            }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(
                    item.title,
                    style = MaterialTheme.typography.titleSmall,
                    fontWeight = if (unread) FontWeight.Bold else FontWeight.Normal,
                )
                item.body?.takeIf { it.isNotBlank() }?.let { body ->
                    Text(
                        body,
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        fontWeight = if (unread) FontWeight.Medium else FontWeight.Normal,
                    )
                }
                item.createdAt?.let { createdAt ->
                    Text(
                        formatDateTime(createdAt),
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
            }
        }
    }
}
