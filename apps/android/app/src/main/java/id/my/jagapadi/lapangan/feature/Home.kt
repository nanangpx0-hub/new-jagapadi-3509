package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AddCircleOutline
import androidx.compose.material.icons.filled.CloudUpload
import androidx.compose.material.icons.filled.Map
import androidx.compose.material.icons.filled.MenuBook
import androidx.compose.material.icons.filled.FactCheck
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.core.ReportMetrics
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.StatusChip
import id.my.jagapadi.lapangan.ui.formatDate

@Composable
fun HomeScreen(nav: Navigator) {
    val app = LocalApp.current
    val session by app.session.session.collectAsStateWithLifecycle()
    val revision by app.outbox.revision.collectAsStateWithLifecycle()
    val user = session?.user
    var unread by remember { mutableIntStateOf(0) }
    var pending by remember { mutableIntStateOf(0) }
    var metrics by remember { mutableStateOf<ReportMetrics?>(null) }
    var toVerify by remember { mutableStateOf<Int?>(null) }
    var latest by remember { mutableStateOf<List<Report>>(emptyList()) }

    // revision: angka & daftar ikut segar setelah antrian terkirim.
    LaunchedEffect(user?.id, revision) {
        if (user == null) return@LaunchedEffect
        try {
            unread = app.api.notifications().unreadCount
        } catch (e: ApiException) {
            unread = 0
        }
        try {
            metrics = app.api.metrics(mine = true)
        } catch (e: ApiException) {
            metrics = null
        }
        try {
            latest = app.api.reports(perPage = 5, mine = true).data.take(3)
        } catch (e: ApiException) {
            latest = emptyList()
        }
        toVerify = if (!user.canVerify) null else try {
            app.api.metrics().submitted
        } catch (e: ApiException) {
            null
        }
    }
    LaunchedEffect(user?.id, revision) {
        val ownerId = user?.id ?: return@LaunchedEffect
        pending = app.outbox.list(ownerId).size
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar(
            "JAGAPADI Lapangan",
            actions = {
                IconButton({ nav.notifications() }) {
                    BadgedBox({ if (unread > 0) Badge { Text("$unread") } }) {
                        Icon(Icons.Filled.Notifications, "Notifikasi")
                    }
                }
            },
        )
        Column(
            Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text(
                "Halo, ${user?.name.orEmpty()}",
                style = MaterialTheme.typography.headlineSmall,
                fontWeight = FontWeight.SemiBold,
            )
            user?.assignedDistrict?.let { district ->
                Text(
                    "Kecamatan tugas: ${district.name}",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            PrimaryButton("Buat Laporan", { nav.newReport() })
            if (user?.canVerify == true) {
                SectionCard(onClick = { nav.verification() }) {
                    Row(
                        Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(Icons.Filled.FactCheck, null, tint = MaterialTheme.colorScheme.primary)
                        Column {
                            Text("Validasi Laporan", style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold)
                            Text(
                                toVerify?.let { "$it laporan menunggu validasi" } ?: "Periksa laporan yang masuk",
                                style = MaterialTheme.typography.bodyMedium,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                        }
                    }
                }
                Text("Laporan saya", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            }
            metrics?.let { data ->
                if (data.ditolak > 0) {
                    MessageBox("${data.ditolak} laporan ditolak perlu diperbaiki.", isError = false)
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    MetricTile(Modifier.weight(1f), "Total", data.total)
                    MetricTile(Modifier.weight(1f), "Dikirim", data.submitted)
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    MetricTile(Modifier.weight(1f), "Diverifikasi", data.diverifikasi)
                    MetricTile(Modifier.weight(1f), "Ditolak", data.ditolak)
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    MetricTile(Modifier.weight(1f), "Draf", data.draf)
                    Spacer(Modifier.weight(1f))
                }
            }
            if (pending > 0) {
                SectionCard(onClick = { nav.outbox() }) {
                    Row(
                        Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(Icons.Filled.CloudUpload, null, tint = MaterialTheme.colorScheme.primary)
                        Text("$pending laporan menunggu terkirim", style = MaterialTheme.typography.bodyLarge)
                    }
                }
            }
            SectionCard(title = "Pintasan") {
                ShortcutRow(Icons.Filled.MenuBook, "Katalog OPT") { nav.opts() }
                ShortcutRow(Icons.Filled.AddCircleOutline, "Usulan OPT") { nav.proposals() }
                ShortcutRow(Icons.Filled.Map, if (user?.canSeeCrossUserReports == true) "Peta Laporan" else "Peta Laporan Saya") { nav.map() }
            }
            if (latest.isNotEmpty()) {
                Text(
                    "Laporan terbaru",
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.SemiBold,
                )
                latest.forEach { report ->
                    LatestReportCard(report) { nav.report(report.id) }
                }
            }
        }
    }
}

@Composable
private fun MetricTile(modifier: Modifier, label: String, value: Int) {
    SectionCard(modifier) {
        Text(
            "$value",
            style = MaterialTheme.typography.headlineSmall,
            fontWeight = FontWeight.Bold,
            color = MaterialTheme.colorScheme.primary,
        )
        Text(
            label,
            style = MaterialTheme.typography.labelMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}

@Composable
private fun ShortcutRow(icon: ImageVector, label: String, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().heightIn(min = 48.dp).clickable(onClick = onClick),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Icon(icon, null, tint = MaterialTheme.colorScheme.primary)
        Text(label, style = MaterialTheme.typography.bodyLarge)
    }
}

@Composable
private fun LatestReportCard(report: Report, onClick: () -> Unit) {
    val location = listOfNotNull(report.district?.name, report.village?.name).joinToString(", ")
        .ifBlank { report.locationName.orEmpty() }
    SectionCard(onClick = onClick) {
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Text(
                Labels.type(report.reportType),
                Modifier.weight(1f),
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.SemiBold,
            )
            StatusChip(report.status)
        }
        if (location.isNotBlank()) {
            Text(
                location,
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
        Text(
            formatDate(report.reportDate ?: report.eventDate),
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}
