package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.core.ApiClient
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.JemberCenter
import id.my.jagapadi.lapangan.ui.LoaderBox
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MapPoint
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.OsmMap
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.StatusChip
import id.my.jagapadi.lapangan.ui.formatDate
import id.my.jagapadi.lapangan.ui.rememberLoader

private const val MAX_PAGES = 10

private suspend fun loadLocatedReports(api: ApiClient): List<Report> {
    val reports = mutableListOf<Report>()
    var page = 1
    do {
        val result = api.reports(hasCoordinates = true, verifiedOnly = true, perPage = 100, page = page)
        reports += result.data
        page++
    } while (page <= minOf(result.meta.lastPage, MAX_PAGES))
    return reports.distinctBy { it.id }
}

@Composable
fun MapScreen(nav: Navigator) {
    val app = LocalApp.current
    val session by app.session.session.collectAsStateWithLifecycle()
    val loader = rememberLoader { loadLocatedReports(app.api) }
    var selectedId by rememberSaveable { mutableStateOf<Long?>(null) }

    Column(Modifier.fillMaxSize()) {
        AppTopBar(if (session?.user?.canSeeCrossUserReports == true) "Peta Laporan" else "Peta Laporan Saya", onBack = nav::back)
        LoaderBox(loader, Modifier.weight(1f)) { reports ->
            val points = remember(reports) {
                reports.mapNotNull { report ->
                    val latitude = report.latitude ?: return@mapNotNull null
                    val longitude = report.longitude ?: return@mapNotNull null
                    MapPoint(report.id, latitude, longitude, Labels.type(report.reportType))
                }
            }
            Box(Modifier.fillMaxSize()) {
                OsmMap(
                    points = points,
                    modifier = Modifier.fillMaxSize(),
                    center = points.firstOrNull() ?: JemberCenter,
                    onTap = { _, _ -> selectedId = null },
                    onMarkerTap = { selectedId = it.id },
                )
                if (points.isEmpty()) {
                    Box(Modifier.padding(16.dp)) {
                        MessageBox("Belum ada laporan yang memiliki titik koordinat.", isError = false)
                    }
                }
                reports.find { it.id == selectedId }?.let { report ->
                    SelectedReport(report, Modifier.align(Alignment.BottomCenter).padding(16.dp)) { nav.report(report.id) }
                }
            }
        }
    }
}

@Composable
private fun SelectedReport(report: Report, modifier: Modifier, onOpen: () -> Unit) {
    SectionCard(modifier) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(
                Labels.type(report.reportType),
                Modifier.weight(1f),
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.SemiBold,
            )
            StatusChip(report.status)
        }
        Text(
            listOfNotNull(report.village?.name, report.district?.name, formatDate(report.reportDate)).joinToString(" · "),
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        PrimaryButton("Lihat detail", onOpen)
    }
}
