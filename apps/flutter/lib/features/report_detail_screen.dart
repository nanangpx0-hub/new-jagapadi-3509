import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../core/app_container.dart';
import '../core/api_client.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';
import '../ui/theme.dart';
import '../ui/osm_map.dart';

class ReportDetailScreen extends StatefulWidget {
  const ReportDetailScreen({super.key, required this.reportId});
  final int reportId;

  @override
  State<ReportDetailScreen> createState() => _ReportDetailScreenState();
}

class _ReportDetailScreenState extends State<ReportDetailScreen> {
  Report? _report;
  bool _isLoading = true;
  bool _fromCache = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    setState(() {
      _isLoading = true;
      _error = null;
    });

    if (!app.isOnline && user != null) {
      final cached = app.cache.getReportDetail(user.id, widget.reportId);
      if (mounted) {
        setState(() {
          _report = cached;
          _fromCache = cached != null;
          _error = cached == null
              ? 'Detail laporan ini belum tersimpan di cache offline. Sambungkan internet untuk membukanya.'
              : null;
          _isLoading = false;
        });
      }
      return;
    }

    try {
      final report = await app.api.report(widget.reportId);
      if (user != null) {
        await app.cache.saveReportDetail(user.id, report);
      }
      if (mounted) {
        setState(() {
          _report = report;
          _fromCache = false;
          _isLoading = false;
        });
      }
    } on ApiException catch (e) {
      if (mounted) {
        final cached = (e.isNetwork && user != null)
            ? app.cache.getReportDetail(user.id, widget.reportId)
            : null;
        setState(() {
          if (cached != null) {
            _report = cached;
            _fromCache = true;
            _error = null;
          } else {
            _error = e.message;
          }
          _isLoading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        final cached = user != null
            ? app.cache.getReportDetail(user.id, widget.reportId)
            : null;
        setState(() {
          if (cached != null) {
            _report = cached;
            _fromCache = true;
            _error = null;
          } else {
            _error = 'Gagal memuat detail laporan.';
          }
          _isLoading = false;
        });
      }
    }
  }

  Future<void> _refresh() async {
    await _load();
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  Future<void> _queueVerify(AppContainer app, Report report, String noteText) async {
    final user = app.session.user;
    await app.enqueueAction(
      actionType: OutboxActionType.verifyReport,
      payload: {
        'report_id': report.id,
        'report_number': report.reportNumber,
        'notes': noteText,
      },
    );
    if (user != null) {
      await app.cache.updateReportStatusLocally(
        user.id,
        report.id,
        'Diverifikasi',
        verificationNotes: noteText.isEmpty ? null : noteText,
      );
    }
    if (!mounted) return;
    setState(() {
      _report = report.copyWith(
        status: 'Diverifikasi',
        verificationNotes: noteText.isEmpty ? report.verificationNotes : noteText,
      );
      _fromCache = true;
      _isLoading = false;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Offline: verifikasi disimpan ke Antrian dan akan dikirim otomatis saat online.'),
      ),
    );
  }

  Future<void> _verify({String? notes}) async {
    final app = AppScope.of(context);
    final report = _report;
    if (report == null) return;
    final noteText = notes ?? '';
    setState(() => _isLoading = true);
    if (!app.isOnline) {
      await _queueVerify(app, report, noteText);
      return;
    }
    try {
      await app.api.verifyReport(report.id, noteText);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Laporan diverifikasi.')));
        await _refresh();
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await _queueVerify(app, report, noteText);
      } else {
        _showError(e.message);
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _queueReject(AppContainer app, Report report, String reason) async {
    final user = app.session.user;
    await app.enqueueAction(
      actionType: OutboxActionType.rejectReport,
      payload: {
        'report_id': report.id,
        'report_number': report.reportNumber,
        'reason': reason,
      },
    );
    if (user != null) {
      await app.cache.updateReportStatusLocally(
        user.id,
        report.id,
        'Ditolak',
        verificationNotes: reason,
      );
    }
    if (!mounted) return;
    setState(() {
      _report = report.copyWith(status: 'Ditolak', verificationNotes: reason);
      _fromCache = true;
      _isLoading = false;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Offline: penolakan disimpan ke Antrian dan akan dikirim otomatis saat online.'),
      ),
    );
  }

  Future<void> _reject() async {
    final app = AppScope.of(context);
    final report = _report;
    if (report == null) return;
    final reasonController = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Tolak Laporan'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('Alasan penolakan wajib diisi minimal 5 karakter.'),
            const SizedBox(height: 12),
            TextField(
              controller: reasonController,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Alasan', hintText: 'Masukkan alasan penolakan...'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('Batal')),
          FilledButton(
            onPressed: () {
              if (reasonController.text.trim().length < 5) return;
              Navigator.pop(dialogContext, true);
            },
            child: const Text('Tolak'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    final reason = reasonController.text.trim();
    setState(() => _isLoading = true);
    if (!app.isOnline) {
      await _queueReject(app, report, reason);
      return;
    }
    try {
      await app.api.rejectReport(report.id, reason);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Laporan ditolak.')));
        await _refresh();
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await _queueReject(app, report, reason);
      } else {
        _showError(e.message);
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _queueSubmit(AppContainer app, Report report) async {
    final user = app.session.user;
    await app.enqueueAction(
      actionType: OutboxActionType.submitReport,
      payload: {
        'report_id': report.id,
        'report_number': report.reportNumber,
      },
    );
    if (user != null) {
      await app.cache.updateReportStatusLocally(user.id, report.id, 'Submitted');
    }
    if (!mounted) return;
    setState(() {
      _report = report.copyWith(status: 'Submitted');
      _fromCache = true;
      _isLoading = false;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Offline: pengiriman laporan masuk ke Antrian dan akan dikirim saat online.'),
      ),
    );
  }

  Future<void> _submit() async {
    final app = AppScope.of(context);
    final report = _report;
    if (report == null) return;
    setState(() => _isLoading = true);
    if (!app.isOnline) {
      await _queueSubmit(app, report);
      return;
    }
    try {
      await app.api.submitReport(report.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Laporan dikirim.')));
        await _refresh();
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await _queueSubmit(app, report);
      } else {
        _showError(e.message);
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _queueDelete(AppContainer app, Report report) async {
    final user = app.session.user;
    await app.enqueueAction(
      actionType: OutboxActionType.deleteReport,
      payload: {
        'report_id': report.id,
        'report_number': report.reportNumber,
      },
    );
    if (user != null) {
      await app.cache.removeReport(user.id, report.id);
    }
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Offline: penghapusan laporan masuk ke Antrian dan akan diproses saat online.'),
      ),
    );
    if (context.canPop()) context.pop(true);
  }

  Future<void> _delete() async {
    final app = AppScope.of(context);
    final report = _report;
    if (report == null) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus Laporan'),
        content: const Text('Yakin ingin menghapus laporan ini? Tindakan tidak dapat dibatalkan.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('Batal')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Theme.of(context).colorScheme.error),
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    setState(() => _isLoading = true);
    if (!app.isOnline) {
      await _queueDelete(app, report);
      return;
    }
    try {
      await app.api.deleteReport(report.id);
      final user = app.session.user;
      if (user != null) await app.cache.removeReport(user.id, report.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Laporan dihapus.')));
        context.pop(true);
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await _queueDelete(app, report);
      } else {
        _showError(e.message);
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  void _openPhotoPreview(String url) {
    showDialog(
      context: context,
      builder: (dialogContext) => Dialog(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              children: [
                Image.network(
                  url,
                  fit: BoxFit.contain,
                  width: double.infinity,
                  height: 260,
                  errorBuilder: (context, error, stackTrace) => Container(
                    height: 260,
                    alignment: Alignment.center,
                    color: Theme.of(context).colorScheme.surfaceContainerHighest,
                    child: const Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(Icons.image_not_supported_outlined, size: 36),
                        SizedBox(height: 8),
                        Text('Foto membutuhkan koneksi internet'),
                      ],
                    ),
                  ),
                ),
                Positioned(
                  top: 8,
                  right: 8,
                  child: IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () => Navigator.pop(dialogContext),
                    tooltip: 'Tutup',
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Tutup')),
          ],
        ),
      ),
    );
  }

  List<Widget> _buildDomainRows(BuildContext context, Report report) {
    final app = AppScope.of(context);
    final rows = <Widget>[];

    void add(String label, String? value) {
      if (value != null && value.isNotEmpty) rows.add(InfoRow(label: label, value: value));
    }

    switch (report.reportType) {
      case 'pest':
        final p = report.pestDetail;
        if (p != null) {
          add('OPT', p.opt?.name);
          add('Komoditas', report.commodity);
          add('Fase tanaman', p.cropPhase);
          add('Umur tanaman', p.cropAgeDays == null ? null : '${p.cropAgeDays} hari');
          add('Populasi terukur', p.populationIntensity == null ? null : Formatters.formatNumber(p.populationIntensity));
          add('Intensitas serangan', app.kamus.label('pest_detail.intensity_level', p.intensityLevel));
          add('Luas terserang (ha)', p.affectedAreaHa == null ? null : Formatters.formatNumber(p.affectedAreaHa));
          add('Luas populasi (ha)', p.threatenedAreaHa == null ? null : Formatters.formatNumber(p.threatenedAreaHa));
          add('Unit ETL', p.etlUnit);
          add('Di atas ETL', p.isAboveEtl == null ? null : (p.isAboveEtl! ? 'Ya' : 'Tidak'));
          add('Rekomendasi kontrol', p.controlRecommendation);
        }
      case 'irrigation':
        final i = report.irrigationDetail;
        if (i != null) {
          add('Daerah irigasi / saluran', i.irrigationAreaName);
          add('Jenis saluran', app.kamus.label('irrigation_detail.channel_type', i.channelType));
          add('Kondisi fisik', app.kamus.label('irrigation_detail.physical_condition', i.physicalCondition));
          add('Status debit air', app.kamus.label('irrigation_detail.water_discharge_status', i.waterDischargeStatus));
          add('Luas layanan (ha)', i.serviceAreaHa == null ? null : Formatters.formatNumber(i.serviceAreaHa));
          add('Status penanganan', app.kamus.label('irrigation_detail.repair_status', i.repairStatus));
          add('Tindakan', i.actionTaken);
        }
      case 'fertilizer':
        final f = report.fertilizerDetail;
        if (f != null) {
          add('Jenis pupuk', app.kamus.label('fertilizer_detail.fertilizer_type', f.fertilizerType));
          add('Ketersediaan', app.kamus.label('fertilizer_detail.availability_status', f.availabilityStatus));
        }
      case 'harvest':
        final h = report.harvestDetail;
        if (h != null) {
          add('Komoditas', h.commodity);
          add('Varietas', h.variety);
          add('Luas panen (ha)', h.harvestAreaHa == null ? null : Formatters.formatNumber(h.harvestAreaHa));
          add('Volume panen', h.harvestVolume == null ? null : Formatters.formatNumber(h.harvestVolume));
          add('Satuan volume', h.volumeUnit);
          add('Harga petani per kg', h.farmerPricePerKg == null ? null : Formatters.formatNumber(h.farmerPricePerKg));
          add('Tipe hasil', h.yieldType);
        }
      case 'weather':
        final w = report.weatherDetail;
        if (w != null) {
          add('Kondisi cuaca', app.kamus.label('weather_detail.weather_condition', w.weatherCondition));
          add('Suhu (°C)', w.temperatureC == null ? null : Formatters.formatNumber(w.temperatureC));
          add('Kelembapan (%)', w.humidityPct == null ? null : Formatters.formatNumber(w.humidityPct));
          add('Curah hujan (mm)', w.rainfallMm == null ? null : Formatters.formatNumber(w.rainfallMm));
          add('Kecepatan angin (km/jam)', w.windSpeedKmh == null ? null : Formatters.formatNumber(w.windSpeedKmh));
          add('Arah angin', w.windDirection);
          add('Luas terdampak (ha)', w.impactedAreaHa == null ? null : Formatters.formatNumber(w.impactedAreaHa));
        }
      case 'equipment':
        final e = report.equipmentDetail;
        if (e != null) {
          add('Kategori alsintan', app.kamus.label('equipment_detail.equipment_category', e.equipmentCategory));
          add('Nama alat / sarana', e.equipmentName);
          add('Jumlah unit', e.unitCount == null ? null : '${e.unitCount}');
          add('Kondisi', app.kamus.label('equipment_detail.condition_status', e.conditionStatus));
          add('Kelompok pemilik', e.ownershipGroup);
        }
    }
    return rows;
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final app = AppScope.of(context);
    final user = app.session.user;

    if (_isLoading && _report == null) {
      return Scaffold(appBar: AppTopBar(title: 'Detail Laporan', onBack: () => context.pop()), body: const Center(child: CircularProgressIndicator()));
    }
    if (_report == null) {
      return Scaffold(
        appBar: AppTopBar(title: 'Detail Laporan', onBack: () => context.pop()),
        body: Center(child: MessageBox(message: _error ?? 'Gagal memuat detail laporan.')),
      );
    }
    final report = _report!;

    return Scaffold(
      appBar: AppTopBar(title: 'Detail Laporan', onBack: () => context.pop()),
      body: RefreshIndicator(
        onRefresh: _refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
          children: [
            if (_fromCache) ...[
              const MessageBox(
                message: 'Menampilkan detail laporan dari cache offline. Aksi baru akan masuk ke menu Antrian.',
              ),
              const SizedBox(height: 12),
            ],
            Row(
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
                              style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                            ),
                          ),
                          StatusChip(status: report.status),
                          InstitutionBadge(institution: report.institution),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        Labels.type(report.reportType),
                        style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: scheme.onSurfaceVariant),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        Formatters.formatDate(report.reportDate),
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                      if (report.locationName != null && report.locationName!.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(
                          report.locationName!,
                          style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            if (report.photos.isNotEmpty) ...[
              Text('Foto', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              SizedBox(
                height: 110,
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  itemCount: report.photos.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 8),
                  itemBuilder: (context, index) {
                    final photo = report.photos[index];
                    return GestureDetector(
                      onTap: () => _openPhotoPreview(app.api.photoUrl(photo.filePath)),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: Image.network(
                          app.api.photoUrl(photo.filePath),
                          width: 140,
                          height: 110,
                          fit: BoxFit.cover,
                          errorBuilder: (context, error, stackTrace) => Container(
                            width: 140,
                            height: 110,
                            alignment: Alignment.center,
                            color: Theme.of(context).colorScheme.surfaceContainerHighest,
                            child: const Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(Icons.image_not_supported_outlined, size: 22),
                                SizedBox(height: 4),
                                Text('Offline', style: TextStyle(fontSize: 11)),
                              ],
                            ),
                          ),
                        ),
                      ),
                    );
                  },
                ),
              ),
              const SizedBox(height: 16),
            ],
            if (report.latitude != null && report.longitude != null) ...[
              Text('Lokasi', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              OsmMap(
                points: [
                  MapPoint(
                    id: report.id,
                    latitude: report.latitude!,
                    longitude: report.longitude!,
                    title: report.reportNumber ?? 'Laporan #${report.id}',
                  )
                ],
                center: LatLng(report.latitude!, report.longitude!),
                interactive: false,
                height: 200,
              ),
              const SizedBox(height: 16),
            ],
            SectionCard(
              title: 'Rincian',
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: _buildDomainRows(context, report),
              ),
            ),
            const SizedBox(height: 16),
            if (report.notes != null && report.notes!.isNotEmpty) ...[
              InfoRow(label: 'Catatan', value: report.notes),
              const SizedBox(height: 16),
            ],
            if (report.statusHistories.isNotEmpty) ...[
              Text('Riwayat Status', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              ...report.statusHistories.map((h) => Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      width: 118,
                      child: Text(
                        'Status',
                        style: Theme.of(context).textTheme.labelMedium?.copyWith(color: scheme.onSurfaceVariant),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Row(
                            children: [
                              StatusChip(status: h.toStatus),
                              if (h.notes != null && h.notes!.isNotEmpty) ...[
                                const SizedBox(width: 8),
                                Flexible(child: Text(h.notes!, style: Theme.of(context).textTheme.bodySmall)),
                              ],
                            ],
                          ),
                          const SizedBox(height: 2),
                          Text(
                            '${h.createdAt != null ? Formatters.formatDateTimeWib(h.createdAt) : ''}${h.actor != null ? ' · ${h.actor!.name}' : ''}',
                            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              )),
              const SizedBox(height: 16),
            ],
            if (report.followups.isNotEmpty) ...[
              Text('Tindak Lanjut', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              ...report.followups.map((f) => Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(f.actionDate, style: Theme.of(context).textTheme.bodyMedium),
                    const SizedBox(height: 2),
                    Row(
                      children: [
                        Text('${f.controlMethod} ${f.chemicals != null && f.chemicals!.isNotEmpty ? '(${f.chemicals})' : ''}',
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                        const SizedBox(width: 8),
                        Chip(label: Text(f.outcomeStatus)),
                      ],
                    ),
                    if (f.controlledAreaHa != null)
                      Text('Luas terkontrol: ${Formatters.formatNumber(f.controlledAreaHa)} ha',
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
                    if (f.notes != null && f.notes!.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(f.notes!, style: Theme.of(context).textTheme.bodyMedium),
                    ],
                    const SizedBox(height: 4),
                  ],
                ),
              )),
              const SizedBox(height: 16),
            ],
            SectionCard(
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
                children: _buildActionButtons(context, report, user),
              ),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _buildActionButtons(BuildContext context, Report report, User? user) {
    final actions = <Widget>[];
    if (user == null) return actions;

    if (report.canBeVerifiedBy(user)) {
      actions.add(_ActionButton(
        label: 'Verifikasi',
        icon: Icons.verified,
        color: context.jagapadiColors.success,
        onTap: () => _verifyDialog(),
      ));
      actions.add(_ActionButton(
        label: 'Tolak',
        icon: Icons.cancel,
        color: context.jagapadiColors.danger,
        onTap: _reject,
      ));
    }
    if (report.isOwnedBy(user)) {
      if (report.isEditable) {
        actions.add(_ActionButton(
          label: 'Edit',
          icon: Icons.edit,
          onTap: () => context.push(AppRoutes.formPath(reportId: report.id)),
        ));
        actions.add(_ActionButton(
          label: 'Kirim',
          icon: Icons.send,
          onTap: _submit,
        ));
        actions.add(_ActionButton(
          label: 'Hapus',
          icon: Icons.delete_outline,
          color: context.jagapadiColors.danger,
          onTap: _delete,
        ));
      }
      if (report.reportType == 'pest' && report.status == 'Diverifikasi') {
        actions.add(_ActionButton(
          label: 'Catat Tindak Lanjut',
          icon: Icons.add_task,
          onTap: () => _followupBottomSheet(),
        ));
      }
    }
    return actions;
  }

  Future<void> _verifyDialog() async {
    final notesController = TextEditingController();
    final notes = await showDialog<String?>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Verifikasi Laporan'),
        content: TextField(
          controller: notesController,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Catatan (opsional)', hintText: 'Masukkan catatan verifikasi...'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext, null), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(dialogContext, notesController.text.trim()), child: const Text('Verifikasi')),
        ],
      ),
    );
    if (mounted) await _verify(notes: notes);
  }

  Future<void> _followupBottomSheet() async {
    final report = _report;
    if (report == null) return;
    final dateController = TextEditingController(text: DateTime.now().toIso8601String().substring(0, 10));
    final methodController = TextEditingController();
    final chemicalsController = TextEditingController();
    final areaController = TextEditingController();
    final outcomeController = TextEditingController();
    final notesController = TextEditingController();
    bool dirty = false;
    void mark() => setState(() => dirty = true);

    final result = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (sheetContext) {
        return PopScope(
          canPop: !dirty,
          onPopInvokedWithResult: (didPop, result) async {
            if (didPop || !dirty) return;
            final ok = await showDialog<bool>(
              context: sheetContext,
              builder: (dc) => AlertDialog(
                title: const Text('Buang perubahan?'),
                content: const Text('Ada perubahan yang belum disimpan. Yakin ingin membatalkan?'),
                actions: [
                  TextButton(onPressed: () => Navigator.pop(dc, false), child: const Text('Tidak')),
                  FilledButton(onPressed: () => Navigator.pop(dc, true), child: const Text('Ya, buang')),
                ],
              ),
            );
            if (ok == true && sheetContext.mounted) Navigator.pop(sheetContext, false);
          },
          child: Padding(
            padding: MediaUtils.padding(context),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text('Catat Tindak Lanjut', style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w600)),
                const SizedBox(height: 16),
                TextFormField(
                  controller: dateController,
                  readOnly: true,
                  onTap: () async {
                    final picked = await showDatePicker(context: sheetContext, initialDate: DateTime.now(), firstDate: DateTime(2020), lastDate: DateTime(2030));
                    if (picked != null) {
                      dateController.text = '${picked.year}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}';
                      mark();
                    }
                  },
                  decoration: const InputDecoration(labelText: 'Tanggal tindakan'),
                ),
                const SizedBox(height: 12),
                TextFormField(controller: methodController, decoration: const InputDecoration(labelText: 'Metode pengendalian'), onChanged: (_) => mark()),
                const SizedBox(height: 12),
                TextFormField(controller: chemicalsController, decoration: const InputDecoration(labelText: 'Bahan kimia / agen'), onChanged: (_) => mark()),
                const SizedBox(height: 12),
                TextFormField(controller: areaController, decoration: const InputDecoration(labelText: 'Luas terkontrol (ha)'), onChanged: (_) => mark()),
                const SizedBox(height: 12),
                TextFormField(controller: outcomeController, decoration: const InputDecoration(labelText: 'Status hasil'), onChanged: (_) => mark()),
                const SizedBox(height: 12),
                TextFormField(controller: notesController, maxLines: 3, decoration: const InputDecoration(labelText: 'Catatan'), onChanged: (_) => mark()),
                const SizedBox(height: 16),
                Row(
                  children: [
                    Expanded(child: OutlinedButton(onPressed: () => Navigator.pop(sheetContext, false), child: const Text('Batal'))),
                    const SizedBox(width: 8),
                    Expanded(
                      child: FilledButton(
                        onPressed: () {
                          if (methodController.text.trim().isEmpty || outcomeController.text.trim().isEmpty) return;
                          Navigator.pop(sheetContext, true);
                        },
                        child: const Text('Simpan'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        );
      },
    );
    if (result != true || !mounted) return;
    final app = AppScope.of(context);
    final followupData = <String, dynamic>{
      'action_date': dateController.text.trim(),
      'control_method': methodController.text.trim(),
      'chemicals_or_agents_used': chemicalsController.text.trim(),
      'controlled_area_ha': double.tryParse(areaController.text.trim()),
      'outcome_status': outcomeController.text.trim(),
      'notes': notesController.text.trim(),
    };
    setState(() => _isLoading = true);

    Future<void> queueFollowup() async {
      final user = app.session.user;
      await app.enqueueAction(
        actionType: OutboxActionType.addFollowup,
        payload: {
          'report_id': report.id,
          'report_number': report.reportNumber,
          'data': followupData,
        },
      );
      final localFollowup = Followup(
        id: -DateTime.now().millisecondsSinceEpoch,
        actionDate: followupData['action_date'] as String,
        controlMethod: followupData['control_method'] as String,
        controlledAreaHa: followupData['controlled_area_ha'] as double?,
        chemicals: followupData['chemicals_or_agents_used'] as String?,
        outcomeStatus: followupData['outcome_status'] as String,
        notes: followupData['notes'] as String?,
        user: user == null ? null : Person(id: user.id, name: user.name),
      );
      if (user != null) {
        await app.cache.appendFollowupLocally(user.id, report.id, localFollowup);
      }
      if (!mounted) return;
      setState(() {
        _report = report.copyWith(followups: [...report.followups, localFollowup]);
        _fromCache = true;
        _isLoading = false;
      });
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Offline: tindak lanjut disimpan ke Antrian dan akan dikirim saat online.'),
        ),
      );
    }

    if (!app.isOnline) {
      await queueFollowup();
      return;
    }

    try {
      await app.api.addFollowup(report.id, followupData);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Tindak lanjut dicatat.')));
        await _refresh();
      }
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await queueFollowup();
      } else {
        _showError(e.message);
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.label,
    required this.icon,
    this.color,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final Color? color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final btnColor = color ?? scheme.primary;
    return OutlinedButton.icon(
      onPressed: onTap,
      icon: Icon(icon, size: 18, color: btnColor),
      label: Text(label, style: TextStyle(color: btnColor, fontWeight: FontWeight.w600)),
      style: OutlinedButton.styleFrom(
        side: BorderSide(color: btnColor),
        foregroundColor: btnColor,
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      ),
    );
  }
}

class MediaUtils {
  static EdgeInsets padding(BuildContext context) {
    return EdgeInsets.only(
      left: 16,
      right: 16,
      top: 16,
      bottom: 16 + MediaQuery.of(context).viewPadding.bottom,
    );
  }
}
