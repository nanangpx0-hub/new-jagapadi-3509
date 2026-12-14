package id.my.jagapadi.lapangan.feature

import android.widget.Toast
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import id.my.jagapadi.lapangan.BuildConfig
import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.ui.AppTopBar
import id.my.jagapadi.lapangan.ui.FormTextField
import id.my.jagapadi.lapangan.ui.LocalApp
import id.my.jagapadi.lapangan.ui.MessageBox
import id.my.jagapadi.lapangan.ui.PrimaryButton
import id.my.jagapadi.lapangan.ui.SectionCard
import id.my.jagapadi.lapangan.ui.extra
import kotlinx.coroutines.launch

@Composable
fun LoginScreen() {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var email by rememberSaveable { mutableStateOf("") }
    // Kata sandi sengaja tidak disimpan di rememberSaveable.
    var password by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var serverOpen by rememberSaveable { mutableStateOf(false) }
    var baseUrl by rememberSaveable { mutableStateOf(app.session.baseUrl) }

    fun submit() {
        if (busy) return
        if (email.isBlank() || password.isBlank()) {
            error = "Email dan kata sandi wajib diisi."
            return
        }
        if (BuildConfig.DEBUG && baseUrl.isNotBlank()) app.session.baseUrl = baseUrl
        error = null
        busy = true
        scope.launch {
            try {
                app.signIn(email, password)
            } catch (e: ApiException) {
                error = e.message
            } finally {
                busy = false
            }
        }
    }

    Box(
        Modifier.fillMaxSize().background(MaterialTheme.extra.header).systemBarsPadding().imePadding(),
        contentAlignment = Alignment.Center,
    ) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(24.dp),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Card(
                Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
            ) {
                Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(
                        "JAGAPADI Lapangan",
                        style = MaterialTheme.typography.headlineSmall,
                        fontWeight = FontWeight.Bold,
                    )
                    Text(
                        "Pelaporan petugas pertanian Kabupaten Jember",
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                    FormTextField(
                        "Email",
                        email,
                        { email = it },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                    )
                    PasswordField("Kata sandi", password, { password = it })
                    error?.let { MessageBox(it) }
                    PrimaryButton("Masuk", { submit() }, loading = busy)
                    if (BuildConfig.DEBUG) {
                        TextButton({ serverOpen = !serverOpen }, Modifier.heightIn(min = 48.dp)) {
                            Text("Alamat server: ${app.session.baseUrl}")
                        }
                        if (serverOpen) {
                            FormTextField(
                                "Alamat server",
                                baseUrl,
                                { baseUrl = it },
                                hint = "Contoh: http://127.0.0.1:5173",
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun ChangePasswordScreen(forced: Boolean, onDone: () -> Unit) {
    val app = LocalApp.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var old by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var oldError by remember { mutableStateOf<String?>(null) }
    var newError by remember { mutableStateOf<String?>(null) }
    var confirmError by remember { mutableStateOf<String?>(null) }

    fun submit() {
        if (busy) return
        oldError = null
        newError = null
        confirmError = null
        var valid = true
        if (old.isBlank()) {
            oldError = "Kata sandi lama wajib diisi."
            valid = false
        }
        if (new.length < 8) {
            newError = "Kata sandi baru minimal 8 karakter."
            valid = false
        } else if (new == old) {
            newError = "Kata sandi baru harus berbeda dari kata sandi lama."
            valid = false
        }
        if (confirm != new) {
            confirmError = "Ulangi kata sandi baru dengan benar."
            valid = false
        }
        if (!valid) return
        error = null
        busy = true
        scope.launch {
            try {
                app.api.changePassword(old, new)
                app.session.session.value?.user?.let { app.session.updateUser(it.copy(mustChangePassword = false)) }
                Toast.makeText(context, "Kata sandi diganti.", Toast.LENGTH_SHORT).show()
                onDone()
            } catch (e: ApiException) {
                error = e.message
            } finally {
                busy = false
            }
        }
    }

    Column(Modifier.fillMaxSize()) {
        AppTopBar("Ganti Kata Sandi", onBack = if (forced) null else onDone)
        Column(
            Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            if (forced) MessageBox("Demi keamanan, ganti kata sandi sementara Anda dulu.", isError = false)
            SectionCard {
                PasswordField("Kata sandi lama", old, { old = it; oldError = null }, oldError)
                PasswordField(
                    "Kata sandi baru",
                    new,
                    { new = it; newError = null },
                    newError,
                    hint = "Minimal 8 karakter",
                )
                PasswordField(
                    "Ulangi kata sandi baru",
                    confirm,
                    { confirm = it; confirmError = null },
                    confirmError,
                )
            }
            error?.let { MessageBox(it) }
            PrimaryButton("Simpan", { submit() }, loading = busy)
            if (forced) {
                TextButton(
                    onClick = { if (!busy) scope.launch { app.signOut() } },
                    enabled = !busy,
                    modifier = Modifier.heightIn(min = 48.dp),
                ) {
                    Text("Keluar")
                }
            }
        }
    }
}

/** Isian kata sandi dengan tombol lihat/sembunyikan. */
@Composable
private fun PasswordField(
    label: String,
    value: String,
    onValueChange: (String) -> Unit,
    error: String? = null,
    hint: String? = null,
) {
    var visible by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = Modifier.fillMaxWidth(),
        label = { Text(label) },
        isError = error != null,
        supportingText = (error ?: hint)?.let { text -> { Text(text) } },
        singleLine = true,
        visualTransformation = if (visible) VisualTransformation.None else PasswordVisualTransformation(),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
        trailingIcon = {
            IconButton({ visible = !visible }) {
                Icon(
                    if (visible) Icons.Filled.VisibilityOff else Icons.Filled.Visibility,
                    if (visible) "Sembunyikan kata sandi" else "Lihat kata sandi",
                )
            }
        },
        shape = RoundedCornerShape(12.dp),
    )
}
