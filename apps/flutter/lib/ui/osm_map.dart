import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

const LatLng jemberCenter = LatLng(-8.1724, 113.7007);

class MapPoint {
  final int id;
  final double latitude;
  final double longitude;
  final String title;
  final String? subtitle;

  const MapPoint({
    required this.id,
    required this.latitude,
    required this.longitude,
    required this.title,
    this.subtitle,
  });
}

class OsmMap extends StatelessWidget {
  const OsmMap({
    super.key,
    required this.points,
    this.center,
    this.initialZoom = 12,
    this.onTap,
    this.onMarkerTap,
    this.height,
    this.interactive = true,
  });

  final List<MapPoint> points;
  final LatLng? center;
  final double initialZoom;
  final void Function(LatLng)? onTap;
  final void Function(MapPoint)? onMarkerTap;
  final double? height;
  final bool interactive;

  @override
  Widget build(BuildContext context) {
    final map = FlutterMap(
      options: MapOptions(
        initialCenter: center ?? jemberCenter,
        initialZoom: initialZoom,
        onTap: onTap == null ? null : (_, latLng) => onTap!(latLng),
        interactionOptions: InteractionOptions(
          flags: interactive ? InteractiveFlag.all : InteractiveFlag.none,
        ),
      ),
      children: [
        TileLayer(
          urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
          userAgentPackageName: 'id.my.jagapadi.lapangan.flutter',
        ),
        MarkerLayer(
          markers: [
            for (final point in points)
              Marker(
                point: LatLng(point.latitude, point.longitude),
                width: 48,
                height: 48,
                child: Semantics(
                  button: true,
                  label: '${point.title}${point.subtitle != null ? ' - ${point.subtitle}' : ''}',
                  child: GestureDetector(
                    onTap: () => onMarkerTap?.call(point),
                    child: Icon(
                      Icons.location_pin,
                      color: Theme.of(context).colorScheme.primary,
                      size: 40,
                    ),
                  ),
                ),
              ),
          ],
        ),
        const RichAttributionWidget(
          attributions: [
            TextSourceAttribution('OpenStreetMap contributors'),
          ],
        ),
      ],
    );

    if (height != null) {
      return SizedBox(height: height, child: map);
    }
    return map;
  }
}
