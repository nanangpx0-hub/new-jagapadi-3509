import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';
import '../ui/osm_map.dart';
import '../ui/theme.dart';

class MapReportsScreen extends StatefulWidget {
  const MapReportsScreen({super.key});

  @override
  State<MapReportsScreen> createState() => _MapReportsScreenState();
}

class _MapReportsScreenState extends State<MapReportsScreen> {
  static const int _maxPages = 10;
  static const int _perPage = 100;

  List<Report> _reports = const [];
  bool _loading = true;
  bool _fromCache = false;
  String? _error;
  bool _truncated = false;
  Report? _selected;
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    _load();
  }

  Future<void> _load() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = 'Sesi tidak valid.';
      });
      return;
    }

    final canSeeCrossUser = user.canSeeCrossUserReports;
    final mine = !canSeeCrossUser;
    final reports = <Report>[];
    var truncated = false;

    setState(() {
      _loading = true;
      _error = null;
      _selected = null;
    });

    if (!app.isOnline) {
      if (!mounted) return;
      setState(() {
        _reports = app.cache.getMapReports(user.id);
        _fromCache = true;
        _truncated = false;
        _loading = false;
      });
      return;
    }

    try {
      for (var page = 1; page <= _maxPages; page++) {
        final result = await app.api.reports(
          verifiedOnly: true,
          mine: mine,
          page: page,
          perPage: _perPage,
        );
        reports.addAll(result.data);
        if (result.data.isEmpty || page >= result.meta.lastPage) break;
        if (page == _maxPages && page < result.meta.lastPage) {
          truncated = true;
        }
      }
      if (reports.length >= _maxPages * _perPage) truncated = true;
      await app.cache.saveMapReports(user.id, reports);

      if (!mounted) return;
      setState(() {
        _reports = reports;
        _fromCache = false;
        _loading = false;
        _truncated = truncated;
      });
    } catch (_) {
      if (!mounted) return;
      final cached = app.cache.getMapReports(user.id);
      setState(() {
        _reports = cached;
        _fromCache = cached.isNotEmpty;
        _loading = false;
        if (cached.isEmpty) {
          _error = 'Gagal memuat laporan terverifikasi.';
        }
      });
    }
  }

  List<MapPoint> get _points => _reports
      .where((report) => report.latitude != null && report.longitude != null)
      .map(
        (report) => MapPoint(
          id: report.id,
          latitude: report.latitude!,
          longitude: report.longitude!,
          title: report.reportNumber ?? 'Laporan ${report.id}',
          subtitle: report.district?.name ?? Labels.type(report.reportType),
        ),
      )
      .toList();

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final user = app.session.user;
    final canSeeCrossUser = user?.canSeeCrossUserReports ?? false;
    final points = _points;

    return Scaffold(
      appBar: AppTopBar(
        title: canSeeCrossUser ? 'Peta Laporan' : 'Peta Laporan Saya',
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!app.isOnline || _fromCache)
            Container(
              width: double.infinity,
              color: context.jagapadiColors.warning.withValues(alpha: 0.14),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    Icons.cloud_off,
                    size: 18,
                    color: context.jagapadiColors.warning,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Mode offline: menampilkan titik laporan dari cache lokal. Ubin peta OSM memerlukan koneksi internet untuk area yang belum terbuka.',
                      style: TextStyle(
                        color: context.jagapadiColors.warning,
                        fontSize: 12,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          if (_truncated)
            Container(
              width: double.infinity,
              color: context.jagapadiColors.warning.withValues(alpha: 0.14),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    Icons.info_outline,
                    size: 18,
                    color: context.jagapadiColors.warning,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Hasil dibatasi maksimal 10 halaman (1.000 laporan). '
                      'Tampilkan laporan tambahan dengan mempersempit lingkup pencarian.',
                      style: TextStyle(
                        color: context.jagapadiColors.warning,
                        fontSize: 12,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          if (_loading)
            const Expanded(child: Center(child: CircularProgressIndicator()))
          else if (_error != null)
            Expanded(
              child: Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!, textAlign: TextAlign.center),
                      const SizedBox(height: 12),
                      OutlinedButton(
                        onPressed: _load,
                        child: const Text('Muat ulang'),
                      ),
                    ],
                  ),
                ),
              ),
            )
          else if (_reports.isEmpty)
            const Expanded(
              child: EmptyState(
                icon: Icons.map_outlined,
                title: 'Belum ada laporan',
                message: 'Tidak ada laporan terverifikasi yang sesuai.',
              ),
            )
          else
            Expanded(
              child: Column(
                children: [
                  Expanded(
                    child: OsmMap(
                      points: points,
                      onMarkerTap: (point) {
                        final report = _reports.where((r) => r.id == point.id).firstOrNull;
                        if (report != null && mounted) {
                          setState(() => _selected = report);
                        }
                      },
                    ),
                  ),
                  if (_selected != null)
                    _SelectedReportCard(
                      report: _selected!,
                      onOpen: () => context.push(AppRoutes.reportPath(_selected!.id)),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _SelectedReportCard extends StatelessWidget {
  const _SelectedReportCard({required this.report, required this.onOpen});

  final Report report;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      margin: const EdgeInsets.fromLTRB(12, 0, 12, 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    report.reportNumber ?? 'Laporan #${report.id}',
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: 8),
                StatusChip(status: report.status),
              ],
            ),
            const SizedBox(height: 6),
            Text(Labels.type(report.reportType)),
            if (report.district?.name.isNotEmpty ?? false)
              Text('Wilayah: ${report.district?.name ?? ''}'),
            if (report.locationName != null && report.locationName!.isNotEmpty)
              Text('Lokasi: ${report.locationName}'),
            if (report.notes != null && report.notes!.isNotEmpty)
              Text(
                'Keterangan: ${report.notes}',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: scheme.onSurfaceVariant,
                ),
              ),
            const SizedBox(height: 10),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: onOpen,
                child: const Text('Lihat Detail'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}