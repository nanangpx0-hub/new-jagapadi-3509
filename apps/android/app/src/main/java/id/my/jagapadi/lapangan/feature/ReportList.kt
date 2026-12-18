package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Description
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.EmptyState
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.Option
import id.my.jagapadi.lapangan.ui.PickerField
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.StatusChip
import id.my.jagapadi.lapangan.ui.formatDate
import kotlinx.coroutines.launch

private val typeOptions: List<Option<String?>> = listOf(Option<String?>(null, "Semua jenis")) +
    listOf("pest", "irrigation", "fertilizer", "harvest", "weather", "equipment").map { Option<String?>(it, Labels.type(it)) }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReportListScreen(nav: Navigator, initialStatus: String? = null) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val listState = rememberLazyListState()

    val session by app.session.session.collectAsStateWithLifecycle()
    val canVerify = session?.user?.canVerify == true
    val canSeeCrossUserReports = session?.user?.canSeeCrossUserReports == true

    var statusFilter by rememberSaveable { mutableStateOf(initialStatus) }
    var mineOnly by rememberSaveable { mutableStateOf(false) }
    var typeFilter by rememberSaveable { mutableStateOf<String?>(null) }
    var items by remember { mutableStateOf<List<Report>>(emptyList()) }
    var page by remember { mutableIntStateOf(1) }
    var lastPage by remember { mutableIntStateOf(1) }
    var loading by remember { mutableStateOf(false) }
    var refreshing by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var requestKey by remember { mutableIntStateOf(0) }

    fun load(targetPage: Int, refresh: Boolean, force: Boolean = false) {
        if (loading && !force) return
        val key = requestKey
        scope.launch {
            loading = true
            if (refresh) refreshing = true
            if (targetPage == 1 && !refresh) error = null
            try {
                val result = app.api.reports(status = statusFilter, type = typeFilter, page = targetPage, perPage = 20, mine = mineOnly)
                if (key != requestKey) return@launch
                val merged = if (targetPage == 1) result.data else (items + result.data)
                items = merged.distinctBy { it.id }
                page = result.meta.currentPage
                lastPage = result.meta.lastPage
                error = null
            } catch (e: ApiException) {
                if (key != requestKey) return@launch
                error = e.message
            } finally {
                if (key == requestKey) {
                    loading = false
                    refreshing = false
                }
            }
        }
    }

    fun resetAndLoad() {
        requestKey += 1
        loading = false
        refreshing = false
        items = emptyList()
        page = 1
        lastPage = 1
        error = null
        load(targetPage = 1, refresh = false, force = true)
    }

    LaunchedEffect(statusFilter, typeFilter, mineOnly) {
        resetAndLoad()
    }

    // Muat halaman berikut saat mendekati akhir daftar.
    val lastVisible = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
    LaunchedEffect(lastVisible, items.size, loading, page, lastPage, error) {
        if (!loading && error == null && page < lastPage && items.isNotEmpty() && lastVisible >= items.size - 4) {
            load(targetPage = page + 1, refresh = false)
        }
    }

    Column(Modifier.fillMaxSize()) {
        if (initialStatus == null) AppTopBar("Laporan") else AppTopBar("Validasi Laporan", onBack = nav::back)
        PullToRefreshBox(
            isRefreshing = refreshing,
            onRefresh = {
                requestKey += 1
                loading = false
                load(targetPage = 1, refresh = true, force = true)
            },
            modifier = Modifier.fillMaxSize(),
        ) {
            LazyColumn(
                state = listState,
                modifier = Modifier.fillMaxSize(),
                contentPadding = PaddingValues(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (canSeeCrossUserReports) {
                    item(key = "owner-filter") {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            FilterChip(selected = !mineOnly, onClick = { mineOnly = false }, label = { Text("Semua laporan") })
                            FilterChip(selected = mineOnly, onClick = { mineOnly = true }, label = { Text("Laporan saya") })
                        }
                    }
                }

                item(key = "status-filter") {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text("Status", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            item(key = "all") {
                                FilterChip(
                                    selected = statusFilter == null,
                                    onClick = { statusFilter = null },
                                    label = { Text("Semua") },
                                )
                            }
                            items(Labels.statuses, key = { it }) { status ->
                                FilterChip(
                                    selected = statusFilter == status,
                                    onClick = { statusFilter = status },
                                    label = { Text(Labels.status(status)) },
                                )
                            }
                        }
                    }
                }

                item(key = "type-filter") {
                    PickerField(
                        label = "Jenis laporan",
                        options = typeOptions,
                        selected = typeFilter,
                        onSelect = { typeFilter = it },
                        clearable = true,
                    )
                }

                if (error != null && items.isEmpty() && !loading) {
                    item(key = "first-error") {
                        EmptyState(
                            icon = Icons.Filled.Description,
                            title = "Gagal memuat laporan",
                            message = error,
                            actionLabel = "Coba lagi",
                            onAction = { resetAndLoad() },
                        )
                    }
                } else if (items.isEmpty() && loading) {
                    item(key = "loading") {
                        Box(Modifier.fillMaxWidth().padding(vertical = 32.dp), contentAlignment = Alignment.Center) {
                            CircularProgressIndicator()
                        }
                    }
                } else if (items.isEmpty() && !loading) {
                    item(key = "empty") {
                        EmptyState(
                            icon = Icons.Filled.Description,
                            title = "Belum ada laporan",
                            message = "Laporan yang sesuai filter akan muncul di sini.",
                        )
                    }
                } else {
                    items(items, key = { it.id }) { report ->
                        ReportCard(report = report, showReporter = canVerify, onClick = { nav.report(report.id) })
                    }

                    if (error != null && items.isNotEmpty()) {
                        item(key = "next-error") {
                            Column(
                                Modifier.fillMaxWidth().padding(vertical = 8.dp),
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.spacedBy(4.dp),
                            ) {
                                Text(error ?: "Gagal memuat.", color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium)
                                TextButton(onClick = { load(targetPage = page + 1, refresh = false) }) { Text("Coba lagi") }
                            }
                        }
                    } else if (loading && items.isNotEmpty()) {
                        item(key = "loading-more") {
                            Box(Modifier.fillMaxWidth().padding(vertical = 12.dp), contentAlignment = Alignment.Center) {
                                CircularProgressIndicator()
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ReportCard(report: Report, showReporter: Boolean, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Text(Labels.type(report.reportType), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            StatusChip(report.status)
        }
        report.reportNumber?.let {
            Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        val location = listOfNotNull(report.village?.name, report.district?.name).joinToString(", ").ifBlank { null }
        if (location != null) {
            Text(location, style = MaterialTheme.typography.bodyMedium)
        }
        Text(formatDate(report.reportDate ?: report.eventDate), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        val reporter = report.user?.name
        if (showReporter && reporter != null) {
            Text("Pelapor: $reporter", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        reportSummary(report)?.let {
            Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

private fun reportSummary(report: Report): String? {
    if (report.reportType != "pest") return null
    val detail = report.pestDetail ?: return null
    val optName = detail.opt?.name ?: return null
    val intensity = detail.intensityLevel?.let { code ->
        when (code) {
            "ringan" -> "Ringan"
            "sedang" -> "Sedang"
            "berat" -> "Berat"
            "puso" -> "Puso"
            else -> code
        }
    }
    return listOfNotNull(optName, intensity).joinToString(" · ").ifBlank { null }
}
