package id.my.jagapadi.lapangan.ui

import android.app.Activity
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalView
import androidx.core.view.WindowCompat
import id.my.jagapadi.lapangan.AppContainer

val LocalApp = staticCompositionLocalOf<AppContainer> { error("AppContainer belum disediakan") }

@Immutable
data class ChipColors(val background: Color, val content: Color)

/** Warna di luar skema Material: header brand dan chip status laporan. */
@Immutable
data class ExtraColors(
    val header: Color,
    val onHeader: Color,
    val accent: Color,
    val draft: ChipColors,
    val sent: ChipColors,
    val verified: ChipColors,
    val rejected: ChipColors,
    val archived: ChipColors,
    val warning: ChipColors,
)

private val LightExtra = ExtraColors(
    header = Color(0xFF133D2B),
    onHeader = Color.White,
    accent = Color(0xFFE9B44C),
    draft = ChipColors(Color(0xFFF1F5F9), Color(0xFF475569)),
    sent = ChipColors(Color(0xFFBFDBFE), Color(0xFF1E40AF)),
    verified = ChipColors(Color(0xFFA7F3D0), Color(0xFF065F46)),
    rejected = ChipColors(Color(0xFFFECACA), Color(0xFF991B1B)),
    archived = ChipColors(Color(0xFFE2E8F0), Color(0xFF4B5563)),
    warning = ChipColors(Color(0xFFFDE68A), Color(0xFF92400E)),
)
private val DarkExtra = ExtraColors(
    header = Color(0xFF0C1B12),
    onHeader = Color(0xFFE9EEE9),
    accent = Color(0xFFE9B44C),
    draft = ChipColors(Color(0xFF2A3238), Color(0xFFCBD5E1)),
    sent = ChipColors(Color(0xFF1B2F47), Color(0xFF93C5FD)),
    verified = ChipColors(Color(0xFF173A26), Color(0xFF86EFAC)),
    rejected = ChipColors(Color(0xFF452222), Color(0xFFFCA5A5)),
    archived = ChipColors(Color(0xFF2A3238), Color(0xFFB8C2BB)),
    warning = ChipColors(Color(0xFF423513), Color(0xFFFDE68A)),
)

private val Sawah = lightColorScheme(
    primary = Color(0xFF1E5B3E), onPrimary = Color.White,
    primaryContainer = Color(0xFFE7F4EA), onPrimaryContainer = Color(0xFF14532D),
    secondary = Color(0xFF175438), onSecondary = Color.White,
    secondaryContainer = Color(0xFFD5EBDC), onSecondaryContainer = Color(0xFF14532D),
    tertiary = Color(0xFF92400E), onTertiary = Color.White,
    tertiaryContainer = Color(0xFFFCF3D9), onTertiaryContainer = Color(0xFF78350F),
    background = Color(0xFFF2F7F0), onBackground = Color(0xFF1B2A21),
    surface = Color.White, onSurface = Color(0xFF1B2A21),
    surfaceVariant = Color(0xFFF7FAF5), onSurfaceVariant = Color(0xFF4A5A50),
    surfaceContainerLowest = Color.White, surfaceContainerLow = Color.White,
    surfaceContainer = Color.White, surfaceContainerHigh = Color(0xFFF7FAF5),
    surfaceContainerHighest = Color(0xFFEDF3EB),
    outline = Color(0xFF6F8376), outlineVariant = Color(0xFFDDE5DC),
    error = Color(0xFFB91C1C), onError = Color.White,
    errorContainer = Color(0xFFFEE2E2), onErrorContainer = Color(0xFF991B1B),
)
private val White = Sawah.copy(
    background = Color(0xFFF8FAFC),
    surfaceVariant = Color(0xFFF1F5F9),
    outlineVariant = Color(0xFFE2E8F0),
)
private val Dark = darkColorScheme(
    primary = Color(0xFF6FCF97), onPrimary = Color(0xFF06301B),
    primaryContainer = Color(0xFF1E5B3E), onPrimaryContainer = Color(0xFFD5F5E1),
    secondary = Color(0xFF86EFAC), onSecondary = Color(0xFF06301B),
    secondaryContainer = Color(0xFF1E4430), onSecondaryContainer = Color(0xFFD5F5E1),
    tertiary = Color(0xFFE9B44C), onTertiary = Color(0xFF3A2800),
    tertiaryContainer = Color(0xFF423513), onTertiaryContainer = Color(0xFFFDE68A),
    background = Color(0xFF101A14), onBackground = Color(0xFFE9EEE9),
    surface = Color(0xFF17241C), onSurface = Color(0xFFE9EEE9),
    surfaceVariant = Color(0xFF1D2D23), onSurfaceVariant = Color(0xFFA9B8AD),
    surfaceContainerLowest = Color(0xFF101A14), surfaceContainerLow = Color(0xFF17241C),
    surfaceContainer = Color(0xFF17241C), surfaceContainerHigh = Color(0xFF1D2D23),
    surfaceContainerHighest = Color(0xFF24362A),
    outline = Color(0xFF6B8073), outlineVariant = Color(0xFF2A3B2F),
    error = Color(0xFFFCA5A5), onError = Color(0xFF450A0A),
    errorContainer = Color(0xFF452222), onErrorContainer = Color(0xFFFCA5A5),
)

private val LocalExtra = staticCompositionLocalOf { LightExtra }

/** Akses: `MaterialTheme.extra.header`. */
val MaterialTheme.extra: ExtraColors
    @Composable get() = LocalExtra.current

/** [name]: sawah | white | dark */
@Composable
fun JagapadiTheme(name: String, content: @Composable () -> Unit) {
    val dark = name == "dark"
    val view = LocalView.current
    SideEffect {
        val window = (view.context as? Activity)?.window ?: return@SideEffect
        WindowCompat.getInsetsController(window, view).apply {
            isAppearanceLightStatusBars = false // header selalu hijau tua
            isAppearanceLightNavigationBars = !dark
        }
    }
    CompositionLocalProvider(LocalExtra provides if (dark) DarkExtra else LightExtra) {
        MaterialTheme(
            colorScheme = when (name) {
                "dark" -> Dark
                "white" -> White
                else -> Sawah
            },
            content = content,
        )
    }
}
