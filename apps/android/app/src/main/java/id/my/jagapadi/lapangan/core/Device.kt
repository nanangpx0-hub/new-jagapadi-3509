package id.my.jagapadi.lapangan.core

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.location.Location
import android.location.LocationManager
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.CancellationSignal
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.core.location.LocationManagerCompat
import androidx.exifinterface.media.ExifInterface
import java.io.ByteArrayOutputStream
import java.io.File
import java.io.IOException
import java.util.UUID
import kotlin.coroutines.resume
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.channels.awaitClose
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.callbackFlow
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import kotlinx.coroutines.withTimeoutOrNull

/** Foto siap unggah (JPEG < 300 KB, sisi terpanjang 1280 px) beserta metadata EXIF aslinya. */
data class ProcessedPhoto(val file: File, val latitude: Double?, val longitude: Double?, val takenDate: String?)

class PhotoProcessor(private val context: Context) {
    /** URI tujuan untuk ActivityResultContracts.TakePicture (tidak perlu izin CAMERA). */
    fun newCameraUri(): Uri {
        val file = File(File(context.cacheDir, "camera").apply { mkdirs() }, "${UUID.randomUUID()}.jpg")
        return FileProvider.getUriForFile(context, "${context.packageName}.files", file)
    }

    /** @throws IOException bila berkas bukan gambar yang bisa dibaca. */
    suspend fun process(uri: Uri): ProcessedPhoto = withContext(Dispatchers.IO) {
        val exif = runCatching { context.contentResolver.openInputStream(uri)?.use { ExifInterface(it) } }.getOrNull()
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        open(uri).use { BitmapFactory.decodeStream(it, null, bounds) }
        val longest = maxOf(bounds.outWidth, bounds.outHeight)
        if (longest <= 0) throw IOException("Berkas bukan foto yang didukung.")
        var sample = 1
        while (longest / (sample * 2) >= MAX_SIDE) sample *= 2
        val raw = open(uri).use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }
            ?: throw IOException("Foto tidak dapat dibaca.")
        val scale = minOf(1f, MAX_SIDE.toFloat() / maxOf(raw.width, raw.height))
        val matrix = Matrix().apply {
            postScale(scale, scale)
            postRotate((exif?.rotationDegrees ?: 0).toFloat())
        }
        val bitmap = Bitmap.createBitmap(raw, 0, 0, raw.width, raw.height, matrix, true)
        var quality = 85
        var bytes: ByteArray
        do {
            bytes = ByteArrayOutputStream().also { bitmap.compress(Bitmap.CompressFormat.JPEG, quality, it) }.toByteArray()
            quality -= 10
        } while (bytes.size > MAX_BYTES && quality >= 35)
        val outDir = File(context.cacheDir, "photos").apply { mkdirs() }
        val file = File(outDir, "${UUID.randomUUID()}.jpg").apply { writeBytes(bytes) }
        val gps = exif?.latLong
        val date = exif?.getAttribute(ExifInterface.TAG_DATETIME_ORIGINAL)?.take(10)?.replace(':', '-')
            ?.takeIf { it.matches(Regex("\\d{4}-\\d{2}-\\d{2}")) }
        ProcessedPhoto(file, gps?.getOrNull(0), gps?.getOrNull(1), date)
    }

    private fun open(uri: Uri) = context.contentResolver.openInputStream(uri) ?: throw IOException("Foto tidak dapat dibuka.")

    private companion object {
        const val MAX_SIDE = 1280
        const val MAX_BYTES = 300_000
    }
}

class LocationProvider(private val context: Context) {
    private val manager = context.getSystemService(LocationManager::class.java)

    fun hasPermission(): Boolean = PERMISSIONS.any {
        ContextCompat.checkSelfPermission(context, it) == PackageManager.PERMISSION_GRANTED
    }

    fun isEnabled(): Boolean = LocationManagerCompat.isLocationEnabled(manager)

    /** Titik saat ini, atau null bila sekitar 30 detik tidak didapat. Panggil hanya setelah [hasPermission]. */
    suspend fun current(): Location? =
        request(LocationManager.GPS_PROVIDER, 20_000) ?: request(LocationManager.NETWORK_PROVIDER, 10_000)

    @SuppressLint("MissingPermission")
    private suspend fun request(provider: String, timeoutMs: Long): Location? {
        if (!runCatching { manager.isProviderEnabled(provider) }.getOrDefault(false)) return null
        return withTimeoutOrNull(timeoutMs) {
            suspendCancellableCoroutine { cont ->
                val signal = CancellationSignal()
                cont.invokeOnCancellation { signal.cancel() }
                try {
                    LocationManagerCompat.getCurrentLocation(manager, provider, signal, ContextCompat.getMainExecutor(context)) { location ->
                        if (cont.isActive) cont.resume(location)
                    }
                } catch (e: SecurityException) {
                    // Izin hanya "perkiraan": GPS ditolak, pemanggil lanjut ke penyedia jaringan.
                    if (cont.isActive) cont.resume(null)
                }
            }
        }
    }

    companion object {
        val PERMISSIONS = arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)
    }
}

/** true selama ada jaringan berkemampuan internet. */
fun Context.onlineFlow(): Flow<Boolean> = callbackFlow {
    val manager = getSystemService(ConnectivityManager::class.java)
    fun hasInternet(caps: NetworkCapabilities?) = caps?.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) == true
    trySend(hasInternet(manager.getNetworkCapabilities(manager.activeNetwork)))
    val callback = object : ConnectivityManager.NetworkCallback() {
        override fun onCapabilitiesChanged(network: Network, networkCapabilities: NetworkCapabilities) {
            trySend(hasInternet(networkCapabilities))
        }
        override fun onLost(network: Network) {
            trySend(false)
        }
    }
    manager.registerDefaultNetworkCallback(callback)
    awaitClose { manager.unregisterNetworkCallback(callback) }
}.distinctUntilChanged()
