import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/api_client.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';
import '../ui/theme.dart';

class ReportListScreen extends StatefulWidget {
  const ReportListScreen({super.key, this.verificationMode = false});
  final bool verificationMode;

  @override
  State<ReportListScreen> createState() => _ReportListScreenState();
}

class _ReportListScreenState extends State<ReportListScreen> {
  final List<Report> _reports = [];
  final ScrollController _scrollController = ScrollController();
  int _page = 1;
  bool _hasMore = true;
  bool _isLoading = false;
  bool _refreshing = false;
  String? _error;

  String? _status;
  String? _type;
  String? _institution;
  bool _mineOnly = true;
  bool _fromCache = false;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    _load();
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scrollController.position.pixels >= _scrollController.position.maxScrollExtent - 200) {
      if (_hasMore && !_isLoading && !_refreshing) _load();
    }
  }

  bool get _canSeeCrossUser {
    final user = AppScope.of(context).session.user;
    return user?.canSeeCrossUserReports ?? false;
  }

  void _loadFromCache(AppContainer app, User user) {
    final cached = app.cache.filterReports(
      user.id,
      status: widget.verificationMode ? 'Submitted' : _status,
      type: _type,
      institution: _institution,
      mine: _canSeeCrossUser ? _mineOnly : true,
    );
    _reports
      ..clear()
      ..addAll(cached);
    _hasMore = false;
    _fromCache = true;
  }

  Future<void> _load({bool refresh = false}) async {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) return;
    if (refresh) {
      _page = 1;
      _reports.clear();
      _hasMore = true;
    }
    if (refresh) {
      setState(() => _refreshing = true);
    } else {
      setState(() => _isLoading = true);
    }
    _error = null;

    if (!app.isOnline) {
      if (mounted) {
        setState(() {
          _loadFromCache(app, user);
          _isLoading = false;
          _refreshing = false;
        });
      }
      return;
    }

    try {
      final result = await app.api.reports(
        status: widget.verificationMode ? 'Submitted' : _status,
        type: _type,
        institution: _institution,
        page: _page,
        mine: _canSeeCrossUser ? _mineOnly : true,
      );
      await app.cache.saveReports(user.id, result.data);
      if (context.mounted) {
        setState(() {
          if (refresh) _reports.clear();
          _reports.addAll(result.data);
          _page++;
          _hasMore = _reports.length < result.meta.total;
          _fromCache = false;
          _isLoading = false;
          _refreshing = false;
        });
      }
    } on ApiException catch (e) {
      if (context.mounted) {
        setState(() {
          if (e.isNetwork) {
            _loadFromCache(app, user);
          } else {
            _error = e.message;
          }
          _isLoading = false;
          _refreshing = false;
        });
      }
    } catch (_) {
      if (context.mounted) {
        setState(() {
          _loadFromCache(app, user);
          _isLoading = false;
          _refreshing = false;
        });
      }
    }
  }

  List<Widget> _buildFilters(BuildContext context, User user) {
    final scheme = Theme.of(context).colorScheme;
    final filters = <Widget>[];

    if (_canSeeCrossUser) {
      filters.add(FilterChip(
        label: const Text('Semua laporan'),
        selected: !_mineOnly,
        onSelected: (v) {
          setState(() => _mineOnly = !v);
          _load(refresh: true);
        },
      ));
      filters.add(FilterChip(
        label: const Text('Laporan saya'),
        selected: _mineOnly,
        onSelected: (v) {
          setState(() => _mineOnly = v);
          _load(refresh: true);
        },
      ));
      filters.add(const SizedBox(width: 8));
    }

    if (!widget.verificationMode) {
      filters.add(
        PickerField<String?>(
          label: 'Status',
          options: [
            PickerOption<String?>(null, 'Semua status'),
            ...Labels.statuses.map((e) => PickerOption<String?>(e, e)),
          ],
          selected: _status,
          onSelect: (v) {
            setState(() => _status = v);
            _load(refresh: true);
          },
        ),
      );
      filters.add(const SizedBox(width: 8));
    } else {
      filters.add(
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
          decoration: BoxDecoration(
            color: context.jagapadiColors.info.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: context.jagapadiColors.info.withValues(alpha: 0.4)),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.lock_outline, size: 16, color: Colors.grey),
              const SizedBox(width: 6),
              Text(
                'Menunggu Validasi (Submitted)',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: scheme.onSurface),
              ),
            ],
          ),
        ),
      );
      filters.add(const SizedBox(width: 8));
    }

    filters.add(
      PickerField<String?>(
        label: 'Instansi',
        options: [
          PickerOption<String?>(null, 'Semua'),
          PickerOption<String?>('bps', 'BPS'),
          PickerOption<String?>('dinas_tphp', 'Dinas TPHP'),
        ],
        selected: _institution,
        onSelect: (v) {
          setState(() => _institution = v);
          _load(refresh: true);
        },
      ),
    );
    filters.add(const SizedBox(width: 8));
    filters.add(
      PickerField<String?>(
        label: 'Jenis',
        options: [
          PickerOption<String?>(null, 'Semua jenis'),
          ...Labels.creatableTypes.map((e) => PickerOption<String?>(e, Labels.type(e))),
        ],
        selected: _type,
        onSelect: (v) {
          setState(() => _type = v);
          _load(refresh: true);
        },
      ),
    );

    return filters;
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final app = AppScope.of(context);
    final user = app.session.user;

    return Scaffold(
      appBar: AppTopBar(
        title: widget.verificationMode ? 'Validasi Laporan' : 'Laporan',
        onBack: context.canPop() ? () => context.pop() : null,
      ),
      body: RefreshIndicator(
        onRefresh: () => _load(refresh: true),
        child: CustomScrollView(
          slivers: [
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 8),
              sliver: SliverToBoxAdapter(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: _buildFilters(context, user!),
                    ),
                    const SizedBox(height: 16),
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton(
                        onPressed: () => _load(refresh: true),
                        child: const Text('Muat ulang'),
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
                    message:
                        'Menampilkan daftar laporan dari cache offline. Perubahan baru tersimpan di menu Antrian.',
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
            if (_reports.isEmpty && !_isLoading && !_refreshing)
              const SliverFillRemaining(
                child: EmptyState(
                  icon: Icons.description_outlined,
                  title: 'Tidak ada laporan',
                  message: 'Tidak ditemukan laporan sesuai filter yang dipilih.',
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                sliver: SliverList.builder(
                  itemCount: _reports.length + (_hasMore ? 1 : 0),
                  itemBuilder: (context, index) {
                    if (index == _reports.length) {
                      return const Padding(
                        padding: EdgeInsets.all(16),
                        child: Center(child: CircularProgressIndicator()),
                      );
                    }
                    final report = _reports[index];
                    return SectionCard(
                      onTap: () => context.push(AppRoutes.reportPath(report.id)),
                      child: Padding(
                        padding: const EdgeInsets.all(14),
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
                                          style: Theme.of(context)
                                              .textTheme
                                              .titleMedium
                                              ?.copyWith(fontWeight: FontWeight.w600),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      InstitutionBadge(institution: report.institution),
                                      const SizedBox(width: 8),
                                      StatusChip(status: report.status),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    Labels.type(report.reportType),
                                    style: Theme.of(context)
                                        .textTheme
                                        .bodyMedium
                                        ?.copyWith(color: scheme.onSurfaceVariant),
                                  ),
                                  const SizedBox(height: 4),
                                  Row(
                                    children: [
                                      Text(
                                        report.locationName ?? '',
                                        style: Theme.of(context)
                                            .textTheme
                                            .bodySmall
                                            ?.copyWith(color: scheme.onSurfaceVariant),
                                      ),
                                      if (report.reportDate != null && report.reportDate!.isNotEmpty) ...[
                                        const SizedBox(width: 8),
                                        Text(
                                          '· ${Formatters.formatDate(report.reportDate)}',
                                          style: Theme.of(context)
                                              .textTheme
                                              .bodySmall
                                              ?.copyWith(color: scheme.onSurfaceVariant),
                                        ),
                                      ],
                                    ],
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
      ),
    );
  }
}
