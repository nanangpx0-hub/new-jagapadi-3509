package id.my.jagapadi.lapangan

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.my.jagapadi.lapangan.ui.AppRoot
import id.my.jagapadi.lapangan.ui.JagapadiTheme
import id.my.jagapadi.lapangan.ui.LocalApp

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val container = (application as JagapadiApp).container
        setContent {
            val theme by container.session.theme.collectAsStateWithLifecycle()
            CompositionLocalProvider(LocalApp provides container) {
                JagapadiTheme(theme) { AppRoot() }
            }
        }
    }
}
