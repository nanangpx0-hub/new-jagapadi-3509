package id.my.jagapadi.lapangan.ui

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import id.my.jagapadi.lapangan.R
import org.osmdroid.events.MapEventsReceiver
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.CustomZoomButtonsController
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.MapEventsOverlay
import org.osmdroid.views.overlay.Marker

data class MapPoint(val id: Long, val latitude: Double, val longitude: Double, val title: String = "")

/** Pusat Kabupaten Jember. */
val JemberCenter = MapPoint(0, -8.1845, 113.6681)

/**
 * Peta OpenStreetMap. [onTap] = ketuk area kosong (pilih titik); [onMarkerTap] = ketuk penanda.
 * Kamera hanya dipusatkan ulang saat [center] berubah.
 */
@Composable
fun OsmMap(
    points: List<MapPoint>,
    modifier: Modifier = Modifier,
    center: MapPoint = JemberCenter,
    zoom: Double = 11.0,
    onTap: ((Double, Double) -> Unit)? = null,
    onMarkerTap: (MapPoint) -> Unit = {},
) {
    val context = LocalContext.current
    val tap by rememberUpdatedState(onTap)
    val markerTap by rememberUpdatedState(onMarkerTap)
    val pin = remember { ContextCompat.getDrawable(context, R.drawable.ic_map_pin) }
    val map = remember {
        MapView(context).apply {
            setTileSource(TileSourceFactory.MAPNIK)
            setMultiTouchControls(true)
            zoomController.setVisibility(CustomZoomButtonsController.Visibility.SHOW_AND_FADEOUT)
            minZoomLevel = 5.0
            maxZoomLevel = 19.0
        }
    }
    DisposableEffect(map) {
        map.onResume()
        onDispose {
            map.onPause()
            map.onDetach()
        }
    }
    Box(modifier.clipToBounds()) {
        AndroidView(
            factory = { map },
            modifier = Modifier.matchParentSize(),
            update = { view ->
                if (view.tag != center) {
                    view.tag = center
                    view.controller.setZoom(zoom)
                    view.controller.setCenter(GeoPoint(center.latitude, center.longitude))
                }
                view.overlays.clear()
                view.overlays.add(
                    MapEventsOverlay(object : MapEventsReceiver {
                        override fun singleTapConfirmedHelper(p: GeoPoint): Boolean {
                            tap?.invoke(p.latitude, p.longitude)
                            return tap != null
                        }
                        override fun longPressHelper(p: GeoPoint) = false
                    }),
                )
                points.forEach { point ->
                    view.overlays.add(
                        Marker(view).apply {
                            position = GeoPoint(point.latitude, point.longitude)
                            setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                            icon = pin
                            title = point.title
                            setOnMarkerClickListener { _, _ ->
                                markerTap(point)
                                true
                            }
                        },
                    )
                }
                view.invalidate()
            },
        )
        Surface(Modifier.align(Alignment.BottomEnd), color = MaterialTheme.colorScheme.surface.copy(alpha = 0.85f)) {
            Text(
                "© Kontributor OpenStreetMap",
                Modifier.padding(horizontal = 6.dp, vertical = 2.dp),
                style = MaterialTheme.typography.labelSmall,
            )
        }
    }
}
