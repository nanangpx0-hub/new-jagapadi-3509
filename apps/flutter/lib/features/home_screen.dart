import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/api_client.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  User? _user;
  ReportMetrics? _metrics;
  List<Report> _recent = [];
  int _unreadCount = 0;
  bool _isLoading = true;
  bool _fromCache = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  void _applyCache(AppContainer app, User user) {
    _metrics = app.cache.getMetrics(user.id);
    _recent = app.cache.filterReports(user.id, mine: true).take(3).toList();
    _unreadCount = app.cache.getNotifications(user.id)?.unreadCount ?? 0;
    _fromCache = true;
  }

  Future<void> _load() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) {
      if (context.mounted) context.go(AppRoutes.login);
      return;
    }
    setState(() {
      _user = user;
      _isLoading = true;
      _error = null;
    });

    if (!app.isOnline) {
      if (mounted) {
        setState(() {
          _applyCache(app, user);
          _isLoading = false;
        });
      }
      return;
    }

    try {
      final metrics = await app.api.metrics(mine: true);
      final recent = (await app.api.reports(mine: true, page: 1, perPage: 3)).data;
      final notifications = await app.api.notifications();
      await app.cache.saveMetrics(user.id, metrics);
      await app.cache.saveReports(user.id, recent);
      await app.cache.saveNotifications(user.id, notifications);
      if (context.mounted) {
        setState(() {
          _metrics = metrics;
          _recent = recent;
          _unreadCount = notifications.unreadCount;
          _fromCache = false;
          _isLoading = false;
        });
      }
    } on ApiException catch (e) {
      if (context.mounted) {
        setState(() {
          if (e.isNetwork) {
            _applyCache(app, user);
          } else {
            _error = e.message;
          }
          _isLoading = false;
        });
      }
    } catch (_) {
      if (context.mounted) {
        setState(() {
          _applyCache(app, user);
          _isLoading = false;
        });
      }
    }
  }

  Future<void> _syncNow() async {
    final app = AppScope.of(context);
    if (!app.isOnline || app.isSyncingOffline) return;
    await app.syncAllOfflineData();
    if (!mounted) return;
    await _load();
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Sinkronisasi data offline selesai.')),
    );
  }

  int get _pendingCount {
    final app = AppScope.of(context);
    final user = _user;
    if (user == null) return 0;
    return app.outbox.queuedCountForOwner(user.id) + app.outbox.failedCountForOwner(user.id);
  }

  Widget _notificationIcon(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Stack(
      clipBehavior: Clip.none,
      children: [
        IconButton(
          icon: const Icon(Icons.notifications_outlined),
          onPressed: () => context.push(AppRoutes.notifications),
          tooltip: 'Notifikasi',
        ),
        if (_unreadCount > 0)
          Positioned(
            right: 6,
            top: 6,
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: scheme.error,
                shape: BoxShape.circle,
                border: Border.all(color: scheme.surface, width: 2),
              ),
              constraints: const BoxConstraints(minWidth: 20, minHeight: 20),
              child: Text(
                '$_unreadCount',
                style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
                textAlign: TextAlign.center,
              ),
            ),
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final scheme = Theme.of(context).colorScheme;
    final user = _user;
    if (_isLoading && user == null) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (user == null) return const SizedBox.shrink();

    return RefreshIndicator(
      onRefresh: _load,
      child: CustomScrollView(
        slivers: [
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              'Halo, ${user.name}',
                              style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                            ),
                            const SizedBox(height: 4),
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(user.institution, style: Theme.of(context).textTheme.bodyMedium),
                                const SizedBox(width: 6),
                                InstitutionBadge(institution: user.institution),
                              ],
                            ),
                            if (user.assignedDistrict != null && user.assignedDistrict!.name.isNotEmpty) ...[
                              const SizedBox(height: 6),
                              Text(
                                'Kecamatan tugas: ${user.assignedDistrict!.name}',
                                style: Theme.of(context).textTheme.labelMedium?.copyWith(color: scheme.onSurfaceVariant),
                              ),
                            ],
                          ],
                        ),
                      ),
                      if (app.isOnline)
                        IconButton(
                          icon: app.isSyncingOffline
                              ? const SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : const Icon(Icons.sync),
                          onPressed: app.isSyncingOffline ? null : _syncNow,
                          tooltip: 'Sinkronkan data offline',
                        ),
                      _notificationIcon(context),
                    ],
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    width: double.infinity,
                    child: PrimaryButton(
                      label: 'Buat Laporan',
                      onPressed: () => context.push(AppRoutes.formPath()),
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (_fromCache)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: MessageBox(
                  message: app.lastOfflineSyncAt != null
                      ? 'Menampilkan data offline (sinkron terakhir: ${Formatters.formatDate(app.lastOfflineSyncAt!.toIso8601String())}).'
                      : 'Menampilkan data offline tersimpan di perangkat.',
                ),
              ),
            ),
          if (_fromCache) const SliverToBoxAdapter(child: SizedBox(height: 12)),
          if (_error != null)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: MessageBox(message: _error!),
              ),
            ),
          if (_error != null) const SliverToBoxAdapter(child: SizedBox(height: 16)),
          if (user.canVerify)
            SliverPadding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              sliver: SliverToBoxAdapter(
                child: SectionCard(
                  title: 'Validasi Laporan',
                  onTap: () => context.push(AppRoutes.verification),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${_metrics?.submitted ?? 0} laporan menunggu validasi',
                          style: Theme.of(context).textTheme.bodyMedium,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Icon(Icons.chevron_right, size: 20, color: scheme.onSurfaceVariant),
                    ],
                  ),
                ),
              ),
            ),
          if (user.canVerify) const SliverToBoxAdapter(child: SizedBox(height: 16)),
          if (_pendingCount > 0)
            SliverPadding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              sliver: SliverToBoxAdapter(
                child: SectionCard(
                  title: 'Antrian Laporan',
                  onTap: () => context.go(AppRoutes.outbox),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text(
                          '$_pendingCount laporan dalam antrian pengiriman',
                          style: Theme.of(context).textTheme.bodyMedium,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Icon(Icons.chevron_right, size: 20, color: scheme.onSurfaceVariant),
                    ],
                  ),
                ),
              ),
            ),
          const SliverToBoxAdapter(child: SizedBox(height: 24)),
          SliverPadding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            sliver: SliverToBoxAdapter(
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Pintasan',
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SliverToBoxAdapter(child: SizedBox(height: 12)),
          SliverPadding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            sliver: SliverToBoxAdapter(
              child: Wrap(
                spacing: 10,
                runSpacing: 10,
                children: [
                  _ShortcutButton(
                    label: 'Katalog OPT',
                    icon: Icons.category,
                    onTap: () => context.push(AppRoutes.opts),
                  ),
                  _ShortcutButton(
                    label: 'Usulan OPT',
                    icon: Icons.add_circle_outline,
                    onTap: () => context.push(AppRoutes.proposals),
                  ),
                  _ShortcutButton(
                    label: 'Peta Laporan',
                    icon: Icons.map,
                    onTap: () => context.push(AppRoutes.map),
                  ),
                ],
              ),
            ),
          ),
          const SliverToBoxAdapter(child: SizedBox(height: 24)),
          SliverPadding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            sliver: SliverToBoxAdapter(
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Laporan Terbaru Saya',
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                  TextButton(onPressed: () => context.push(AppRoutes.reports), child: const Text('Lihat semua')),
                ],
              ),
            ),
          ),
          const SliverToBoxAdapter(child: SizedBox(height: 12)),
          if (_recent.isEmpty)
            const SliverToBoxAdapter(
              child: EmptyState(
                icon: Icons.description_outlined,
                title: 'Belum ada laporan',
                message: 'Buat laporan pertama Anda dengan menekan tombol Buat Laporan.',
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              sliver: SliverList.builder(
                itemCount: _recent.length,
                itemBuilder: (context, index) {
                  final report = _recent[index];
                  return SectionCard(
                    onTap: () => context.push(AppRoutes.reportPath(report.id)),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Row(
                                  children: [
                                    Expanded(
                                      child: Text(
                                        report.reportNumber ?? 'Laporan #${report.id}',
                                        style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600),
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    StatusChip(status: report.status),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  Labels.type(report.reportType),
                                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  Formatters.formatDate(report.reportDate),
                                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          const SliverToBoxAdapter(child: SizedBox(height: 24)),
        ],
      ),
    );
  }
}

class _ShortcutButton extends StatelessWidget {
  const _ShortcutButton({required this.label, required this.icon, required this.onTap});

  final String label;
  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return OutlinedButton.icon(
      onPressed: onTap,
      icon: Icon(icon, size: 18),
      label: Text(label),
      style: OutlinedButton.styleFrom(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
        side: BorderSide(color: scheme.outline),
      ),
    );
  }
}
