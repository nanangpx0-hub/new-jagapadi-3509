import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';

class OptCatalogScreen extends StatefulWidget {
  const OptCatalogScreen({super.key});

  @override
  State<OptCatalogScreen> createState() => _OptCatalogScreenState();
}

class _OptCatalogScreenState extends State<OptCatalogScreen> {
  final TextEditingController _searchController = TextEditingController();
  List<Opt> _opts = const [];
  List<Commodity> _commodities = const [];
  bool _loading = true;
  String _category = 'semua';
  String _commodity = 'semua';
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    _load();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final app = AppScope.of(context);
    setState(() => _loading = true);
    try {
      final opts = await app.reference.opts();
      if (!mounted) return;
      setState(() {
        _opts = opts;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
    try {
      final commodities = await app.reference.commodities();
      if (!mounted) return;
      setState(() => _commodities = commodities);
    } catch (_) {
      // Daftar komoditas tetap memakai referensi statis.
    }
  }

  List<Opt> get _filtered {
    final query = _searchController.text.trim().toLowerCase();
    return _opts.where((opt) {
      if (_category != 'semua' && opt.category != _category) return false;
      if (_commodity != 'semua' && opt.targetCrop != _commodity) return false;
      if (query.isEmpty) return true;
      final haystack = [
        opt.name,
        opt.localName ?? '',
        opt.scientificName ?? '',
        opt.code,
      ].join(' ').toLowerCase();
      return haystack.contains(query);
    }).toList();
  }

  Map<String, String> get _commodityOptions {
    final options = <String, String>{'semua': 'Semua komoditas'};
    for (final crop in Labels.crops) {
      options[crop.key] = crop.value;
    }
    for (final commodity in _commodities) {
      if (!options.containsKey(commodity.code)) {
        options[commodity.code] = commodity.name;
      }
    }
    return options;
  }

  @override
  Widget build(BuildContext context) {
    final items = _filtered;
    final commodityOptions = _commodityOptions;

    return Scaffold(
      appBar: AppTopBar(title: 'Katalog OPT'),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: TextField(
              controller: _searchController,
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(
                hintText: 'Cari nama, nama ilmiah, atau kode OPT...',
                prefixIcon: const Icon(Icons.search),
                suffixIcon: _searchController.text.isEmpty
                    ? null
                    : IconButton(
                        icon: const Icon(Icons.clear),
                        tooltip: 'Hapus pencarian',
                        onPressed: () {
                          _searchController.clear();
                          setState(() {});
                        },
                      ),
              ),
              onChanged: (_) => setState(() {}),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: _FilterDropdown(
                    label: 'Kategori',
                    value: _category,
                    items: <String, String>{
                      'semua': 'Semua kategori',
                      for (final category in Labels.optCategories) category.key: category.value,
                    },
                    onChanged: (value) => setState(() => _category = value),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: _FilterDropdown(
                    label: 'Komoditas',
                    value: _commodity,
                    items: commodityOptions,
                    onChanged: (value) => setState(() => _commodity = value),
                  ),
                ),
              ],
            ),
          ),
          if (_loading)
            const Expanded(
              child: Center(child: CircularProgressIndicator()),
            )
          else if (items.isEmpty)
            const Expanded(
              child: EmptyState(
                icon: Icons.search_off,
                title: 'Tidak ada OPT',
                message: 'Coba ubah kata kunci atau filter kategori/komoditas.',
              ),
            )
          else
            Expanded(
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
                itemCount: items.length,
                separatorBuilder: (context, index) => const SizedBox(height: 8),
                itemBuilder: (context, index) => _OptCard(opt: items[index]),
              ),
            ),
        ],
      ),
    );
  }
}

class _FilterDropdown extends StatelessWidget {
  const _FilterDropdown({
    required this.label,
    required this.value,
    required this.items,
    required this.onChanged,
  });

  final String label;
  final String value;
  final Map<String, String> items;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: Theme.of(context).textTheme.labelMedium),
        DropdownButton<String>(
          value: value,
          isExpanded: true,
          isDense: true,
          items: items.entries
              .map((entry) => DropdownMenuItem<String>(
                    value: entry.key,
                    child: Text(entry.value, overflow: TextOverflow.ellipsis),
                  ))
              .toList(),
          onChanged: (value) {
            if (value != null) onChanged(value);
          },
        ),
      ],
    );
  }
}

class _OptCard extends StatelessWidget {
  const _OptCard({required this.opt});

  final Opt opt;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      child: InkWell(
        onTap: () => context.push(AppRoutes.optPath(opt.id)),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      opt.name,
                      style: Theme.of(context).textTheme.titleMedium,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  const SizedBox(width: 8),
                  StatusChip(status: opt.category == '' ? 'Draf' : opt.category),
                ],
              ),
              const SizedBox(height: 6),
              if (opt.localName != null && opt.localName!.isNotEmpty)
                Text('Nama lokal: ${opt.localName}'),
              if (opt.scientificName != null && opt.scientificName!.isNotEmpty)
                Text(
                  'Nama ilmiah: ${opt.scientificName}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: scheme.onSurfaceVariant,
                  ),
                ),
              if (opt.targetCrop.isNotEmpty)
                Text('Komoditas: ${Labels.crop(opt.targetCrop)}'),
              if (opt.dangerLevel != null && opt.dangerLevel!.isNotEmpty)
                Text('Tingkat bahaya: ${opt.dangerLevel}'),
              if (opt.etlReference != null)
                Text(
                  'ETL: ${Formatters.formatNumber(opt.etlReference)}${opt.etlUnit != null && opt.etlUnit!.isNotEmpty ? ' ${opt.etlUnit}' : ''}',
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class OptDetailScreen extends StatefulWidget {
  const OptDetailScreen({super.key, required this.optId});

  final int optId;

  @override
  State<OptDetailScreen> createState() => _OptDetailScreenState();
}

class _OptDetailScreenState extends State<OptDetailScreen> {
  Opt? _opt;
  bool _loading = true;
  String? _error;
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
    try {
      final opts = await app.reference.opts();
      if (!mounted) return;
      Opt? found;
      for (final opt in opts) {
        if (opt.id == widget.optId) {
          found = opt;
          break;
        }
      }
      setState(() {
        _opt = found;
        _loading = false;
        if (found == null) _error = 'Data OPT tidak ditemukan.';
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = 'Gagal memuat data OPT.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final opt = _opt;
    return Scaffold(
      appBar: AppTopBar(
        title: opt?.name ?? 'Detail OPT',
        onBack: () => context.pop(),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        OutlinedButton(
                          onPressed: () {
                            setState(() {
                              _loading = true;
                              _error = null;
                            });
                            _load();
                          },
                          child: const Text('Muat ulang'),
                        ),
                      ],
                    ),
                  ),
                )
              : opt == null
                  ? const Center(child: Text('Data OPT tidak ditemukan.'))
                  : ListView(
                      padding: const EdgeInsets.all(16),
                      children: [
                        if (opt.photoUrl != null && opt.photoUrl!.isNotEmpty)
                          ClipRRect(
                            borderRadius: BorderRadius.circular(16),
                            child: Image.network(
                              AppScope.of(context).api.absoluteUrl(opt.photoUrl!),
                              height: 240,
                              width: double.infinity,
                              fit: BoxFit.cover,
                              errorBuilder: (context, error, stackTrace) => Container(
                                height: 240,
                                alignment: Alignment.center,
                                color: Theme.of(context).colorScheme.surfaceContainerHighest,
                                child: const Text('Foto tidak tersedia'),
                              ),
                            ),
                          ),
                        if (opt.photoUrl != null && opt.photoUrl!.isNotEmpty)
                          const SizedBox(height: 12),
                        if (opt.dangerLevel != null && opt.dangerLevel!.isNotEmpty)
                          Row(
                            children: [
                              StatusChip(status: opt.dangerLevel!),
                              const SizedBox(width: 8),
                              StatusChip(status: opt.category == '' ? 'Draf' : opt.category),
                            ],
                          ),
                        if (opt.dangerLevel != null && opt.dangerLevel!.isNotEmpty)
                          const SizedBox(height: 12),
                        SectionCard(
                          title: 'Identitas',
                          child: Column(
                            children: [
                              InfoRow(label: 'Nama', value: opt.name),
                              InfoRow(label: 'Kode', value: opt.code),
                              InfoRow(label: 'Nama ilmiah', value: opt.scientificName),
                              InfoRow(label: 'Nama lokal', value: opt.localName),
                              InfoRow(label: 'Kategori', value: opt.category),
                              InfoRow(label: 'Komoditas target', value: Labels.crop(opt.targetCrop)),
                              InfoRow(label: 'Tingkat bahaya', value: opt.dangerLevel),
                              InfoRow(
                                label: 'ETL',
                                value: opt.etlReference == null
                                    ? null
                                    : '${Formatters.formatNumber(opt.etlReference)}${opt.etlUnit != null && opt.etlUnit!.isNotEmpty ? ' ${opt.etlUnit}' : ''}',
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                        SectionCard(
                          title: 'Deskripsi',
                          child: Text(
                            opt.description?.trim().isNotEmpty == true
                                ? opt.description!
                                : 'Tidak ada deskripsi.',
                          ),
                        ),
                        const SizedBox(height: 12),
                        SectionCard(
                          title: 'Gejala serangan',
                          child: Text(
                            opt.attackSigns?.trim().isNotEmpty == true
                                ? opt.attackSigns!
                                : 'Tidak ada data gejala.',
                          ),
                        ),
                        const SizedBox(height: 12),
                        SectionCard(
                          title: 'Pengendalian',
                          child: Text(
                            opt.management?.trim().isNotEmpty == true
                                ? opt.management!
                                : 'Tidak ada data pengendalian.',
                          ),
                        ),
                        if (opt.photoCredit != null && opt.photoCredit!.isNotEmpty) ...[
                          const SizedBox(height: 12),
                          Text(
                            'Kredit foto: ${opt.photoCredit}',
                            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                              color: Theme.of(context).colorScheme.onSurfaceVariant,
                            ),
                          ),
                        ],
                        if (opt.photoLicense != null && opt.photoLicense!.isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text(
                            'Lisensi: ${opt.photoLicense}',
                            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                              color: Theme.of(context).colorScheme.onSurfaceVariant,
                            ),
                          ),
                        ],
                      ],
                    ),
    );
  }
}