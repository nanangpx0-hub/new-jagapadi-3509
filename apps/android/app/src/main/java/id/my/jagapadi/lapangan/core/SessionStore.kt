package id.my.jagapadi.lapangan.core

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.core.content.edit
import id.my.jagapadi.lapangan.BuildConfig
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow

data class Session(val token: String, val user: User)

/** Sesi login: token dienkripsi dengan kunci Android Keystore; profil & preferensi disimpan biasa. */
class SessionStore(context: Context) {
    private val prefs = context.getSharedPreferences("session", Context.MODE_PRIVATE)
    private val _session = MutableStateFlow(load())
    val session: StateFlow<Session?> = _session.asStateFlow()
    private val _theme = MutableStateFlow(prefs.getString("theme", null) ?: "sawah")

    /** sawah | white | dark */
    val theme: StateFlow<String> = _theme.asStateFlow()

    /** Alamat server; hanya build debug yang boleh menggantinya. */
    var baseUrl: String
        get() = if (BuildConfig.DEBUG) prefs.getString("base_url", null) ?: BuildConfig.DEFAULT_BASE_URL else BuildConfig.DEFAULT_BASE_URL
        set(value) = prefs.edit { putString("base_url", value.trim().trimEnd('/')) }

    fun save(token: String, user: User) {
        prefs.edit {
            putString("token", encrypt(token))
            putString("user", AppJson.encodeToString(User.serializer(), user))
        }
        _session.value = Session(token, user)
    }

    fun updateUser(user: User) {
        _session.value?.let { save(it.token, user) }
    }

    fun clear() {
        prefs.edit { remove("token"); remove("user") }
        _session.value = null
    }

    /** Abaikan 401 dari permintaan lama bila pengguna sudah login ulang dengan token baru. */
    fun expire(tokenUsed: String) {
        if (_session.value?.token == tokenUsed) clear()
    }

    fun setTheme(value: String) {
        prefs.edit { putString("theme", value) }
        _theme.value = value
    }

    private fun load(): Session? = runCatching {
        val token = prefs.getString("token", null)
        val user = prefs.getString("user", null)
        if (token == null || user == null) null else Session(decrypt(token), AppJson.decodeFromString(User.serializer(), user))
    }.getOrNull()

    private fun key(): SecretKey {
        val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (store.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").run {
            init(
                KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                    .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                    .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                    .build(),
            )
            generateKey()
        }
    }

    private fun encrypt(text: String): String {
        val cipher = Cipher.getInstance(TRANSFORM).apply { init(Cipher.ENCRYPT_MODE, key()) }
        val data = cipher.iv + cipher.doFinal(text.toByteArray())
        return Base64.encodeToString(data, Base64.NO_WRAP)
    }

    private fun decrypt(text: String): String {
        val data = Base64.decode(text, Base64.NO_WRAP)
        val cipher = Cipher.getInstance(TRANSFORM)
        cipher.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, data, 0, 12))
        return String(cipher.doFinal(data, 12, data.size - 12))
    }

    private companion object {
        const val ALIAS = "jagapadi-session"
        const val TRANSFORM = "AES/GCM/NoPadding"
    }
}
