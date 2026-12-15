package id.my.jagapadi.lapangan.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ListAlt
import androidx.compose.material.icons.filled.AddCircle
import androidx.compose.material.icons.filled.CloudUpload
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.onlineFlow
import id.my.jagapadi.lapangan.feature.AccountScreen
import id.my.jagapadi.lapangan.feature.ChangePasswordScreen
import id.my.jagapadi.lapangan.feature.HomeScreen
import id.my.jagapadi.lapangan.feature.LoginScreen
import id.my.jagapadi.lapangan.feature.MapScreen
import id.my.jagapadi.lapangan.feature.NotificationsScreen
import id.my.jagapadi.lapangan.feature.OptDetailScreen
import id.my.jagapadi.lapangan.feature.OptListScreen
import id.my.jagapadi.lapangan.feature.OptProposalScreen
import id.my.jagapadi.lapangan.feature.OutboxScreen
import id.my.jagapadi.lapangan.feature.ReportDetailScreen
import id.my.jagapadi.lapangan.feature.ReportFormScreen
import id.my.jagapadi.lapangan.feature.ReportListScreen

private const val HOME = "home"
private const val REPORTS = "reports"
private const val FORM = "form"
private const val OUTBOX = "outbox"
private const val ACCOUNT = "account"

/** Semua perpindahan layar; layar tidak perlu tahu string rute. */
class Navigator(private val controller: NavHostController) {
    fun back() {
        controller.popBackStack()
    }

    /** Pindah tab; form/detail di atasnya ditutup. */
    fun home() = tab(HOME)
    fun reports() = tab(REPORTS)
    fun outbox() = tab(OUTBOX)
    fun account() = tab(ACCOUNT)

    fun report(id: Long) = go("report/$id")

    /** Laporan baru. */
    fun newReport() = go(FORM)
    fun editReport(id: Long) = go("$FORM?reportId=$id")

    /** Perbaiki laporan yang masih di antrian perangkat. */
    fun editOutbox(id: String) = go("$FORM?outboxId=$id")
    fun opts() = go("opts")
    fun opt(id: Long) = go("opt/$id")
    fun proposals() = go("proposals")
    fun map() = go("map")

    /** Antrean validasi pengawas. */
    fun verification() = go("verification")
    fun notifications() = go("notifications")
    fun changePassword() = go("change-password")

    private fun go(route: String) = controller.navigate(route) { launchSingleTop = true }

    private fun tab(route: String) = controller.navigate(route) {
        popUpTo(HOME)
        launchSingleTop = true
    }
}

private class Tab(val route: String, val label: String, val icon: ImageVector, val open: Navigator.() -> Unit)

private val tabs = listOf(
    Tab(HOME, "Beranda", Icons.Filled.Home) { home() },
    Tab(REPORTS, "Laporan", Icons.AutoMirrored.Filled.ListAlt) { reports() },
    Tab(FORM, "Lapor", Icons.Filled.AddCircle) { newReport() },
    Tab(OUTBOX, "Antrian", Icons.Filled.CloudUpload) { outbox() },
    Tab(ACCOUNT, "Akun", Icons.Filled.Person) { account() },
)

@Composable
fun AppRoot() {
    val app = LocalApp.current
    val context = LocalContext.current
    val session by app.session.session.collectAsStateWithLifecycle()
    val online by remember { context.onlineFlow() }.collectAsStateWithLifecycle(initialValue = true)
    val user = session?.user
    Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
        when {
            user == null -> LoginScreen()
            user.mustChangePassword -> ChangePasswordScreen(forced = true, onDone = {})
            else -> {
                LaunchedEffect(user.id, online) {
                    if (!online) return@LaunchedEffect
                    app.scheduleSync()
                    try {
                        app.session.updateUser(app.api.me())
                    } catch (e: ApiException) {
                        // Profil tersimpan tetap dipakai; 401 sudah menutup sesi.
                    }
                    app.reference.prefetch()
                }
                key(user.id) { MainScaffold(user.id, online) }
            }
        }
    }
}

@Composable
private fun MainScaffold(userId: Long, online: Boolean) {
    val app = LocalApp.current
    val controller = rememberNavController()
    val nav = remember(controller) { Navigator(controller) }
    val entry by controller.currentBackStackEntryAsState()
    val route = entry?.destination?.route
    val showTabs = tabs.any { it.route == route }
    val revision by app.outbox.revision.collectAsStateWithLifecycle()
    var pending by remember { mutableIntStateOf(0) }
    LaunchedEffect(revision) { pending = app.outbox.list(userId).size }

    Scaffold(
        containerColor = MaterialTheme.colorScheme.background,
        contentWindowInsets = WindowInsets(0),
        bottomBar = {
            Column(if (showTabs) Modifier else Modifier.windowInsetsPadding(WindowInsets.navigationBars)) {
                if (!online) {
                    Text(
                        "Tidak ada jaringan. Laporan baru disimpan di antrian.",
                        Modifier.fillMaxWidth().background(MaterialTheme.extra.warning.background).padding(8.dp),
                        color = MaterialTheme.extra.warning.content,
                        style = MaterialTheme.typography.labelMedium,
                        textAlign = TextAlign.Center,
                    )
                }
                if (showTabs) {
                    NavigationBar {
                        tabs.forEach { tab ->
                            NavigationBarItem(
                                selected = route == tab.route,
                                onClick = { tab.open(nav) },
                                label = { Text(tab.label, maxLines = 1) },
                                icon = {
                                    BadgedBox({ if (tab.route == OUTBOX && pending > 0) Badge { Text("$pending") } }) {
                                        Icon(tab.icon, null)
                                    }
                                },
                            )
                        }
                    }
                }
            }
        },
    ) { padding ->
        NavHost(
            controller,
            HOME,
            Modifier.fillMaxSize().padding(padding).consumeWindowInsets(padding).imePadding(),
        ) {
            composable(HOME) { HomeScreen(nav) }
            composable(REPORTS) { ReportListScreen(nav) }
            composable("report/{id}", listOf(navArgument("id") { type = NavType.LongType })) {
                ReportDetailScreen(nav, it.arguments!!.getLong("id"))
            }
            composable(
                "$FORM?reportId={reportId}&outboxId={outboxId}",
                listOf(
                    navArgument("reportId") {
                        type = NavType.LongType
                        defaultValue = 0L
                    },
                    navArgument("outboxId") {
                        type = NavType.StringType
                        nullable = true
                    },
                ),
            ) {
                val args = it.arguments!!
                ReportFormScreen(nav, args.getLong("reportId").takeIf { id -> id > 0 }, args.getString("outboxId"))
            }
            composable(OUTBOX) { OutboxScreen(nav) }
            composable(ACCOUNT) { AccountScreen(nav) }
            composable("opts") { OptListScreen(nav) }
            composable("opt/{id}", listOf(navArgument("id") { type = NavType.LongType })) {
                OptDetailScreen(nav, it.arguments!!.getLong("id"))
            }
            composable("proposals") { OptProposalScreen(nav) }
            composable("map") { MapScreen(nav) }
            composable("verification") { ReportListScreen(nav, initialStatus = "Submitted") }
            composable("notifications") { NotificationsScreen(nav) }
            composable("change-password") { ChangePasswordScreen(forced = false, onDone = nav::back) }
        }
    }
}
