package id.my.jagapadi.lapangan.feature

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.BuildConfig
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.InfoRow
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.Navigator
import id.my.jagapadi.lapangan.ui.SectionCard
import kotlinx.coroutines.launch

private val themeOptions = listOf(
    "sawah" to "Hijau Sawah",
    "white" to "Putih",
    "dark" to "Gelap",
)

@Composable
fun AccountScreen(nav: Navigator) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val session by app.session.session.collectAsStateWithLifecycle()
    val theme by app.session.theme.collectAsStateWithLifecycle()
    val revision by app.outbox.revision.collectAsStateWithLifecycle()
    val user = session?.user
    var pending by remember { mutableIntStateOf(0) }
    var confirmSignOut by remember { mutableStateOf(false) }

    LaunchedEffect(user?.id, revision) {
        pending = user?.let { app.outbox.list(it.id).size } ?: 0
    }

    val chooseTheme: (String) -> Unit = { value ->
        app.session.setTheme(value)
        scope.launch {
            try {
                app.api.setTheme(value)
            } catch (e: ApiException) {
                // Preferensi lokal sudah tersimpan; server disinkronkan saat terbuka lain kali.
            }
        }
    }
    val signOut: () -> Unit = {
        confirmSignOut = false
        scope.launch { app.signOut() }
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar("Akun")
        Column(
            Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            SectionCard(title = "Profil") {
                InfoRow("Nama", user?.name)
                InfoRow("Email", user?.email)
                InfoRow("Instansi", Labels.institution(user?.institution))
                InfoRow("NIP", user?.nip)
                InfoRow("Telepon", user?.phone)
                InfoRow("Kecamatan tugas", user?.assignedDistrict?.name)
            }
            SectionCard(title = "Tema") {
                themeOptions.forEach { (value, label) ->
                    Row(
                        Modifier.fillMaxWidth().heightIn(min = 48.dp).clickable { chooseTheme(value) },
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        RadioButton(selected = theme == value, onClick = { chooseTheme(value) })
                        Text(label, style = MaterialTheme.typography.bodyLarge)
                    }
                }
            }
            SectionCard(title = "Keamanan") {
                OutlinedButton(
                    onClick = { nav.changePassword() },
                    modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                ) {
                    Text("Ganti kata sandi")
                }
            }
            SectionCard(title = "Sesi") {
                OutlinedButton(
                    onClick = { confirmSignOut = true },
                    modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                ) {
                    Text("Keluar")
                }
            }
            Text(
                "Versi ${BuildConfig.VERSION_NAME}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }

    if (confirmSignOut) {
        AlertDialog(
            onDismissRequest = { confirmSignOut = false },
            title = { Text("Keluar dari akun?") },
            text = {
                Text(
                    if (pending > 0) {
                        "$pending laporan belum terkirim. Laporan tetap tersimpan di HP ini dan terkirim setelah Anda masuk lagi."
                    } else {
                        "Anda akan keluar dari akun ini."
                    },
                )
            },
            confirmButton = {
                TextButton({ signOut() }) { Text("Keluar") }
            },
            dismissButton = {
                TextButton({ confirmSignOut = false }) { Text("Batal") }
            },
        )
    }
}
