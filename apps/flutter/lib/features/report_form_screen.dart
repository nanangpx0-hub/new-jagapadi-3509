import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:latlong2/latlong.dart';
import 'package:uuid/uuid.dart';

import '../core/api_client.dart';
import '../core/app_container.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../core/report_draft.dart';
import '../ui/components.dart';
import '../ui/osm_map.dart';
import '../ui/theme.dart';

class ReportFormScreen extends StatefulWidget {
  const ReportFormScreen({super.key, this.reportId, this.outboxId});

  final int? reportId;
  final String? outboxId;

  @override
  State<ReportFormScreen> createState() => _ReportFormScreenState();
}

class _ReportFormScreenState extends State<ReportFormScreen> {
  final ImagePicker _picker = ImagePicker();
  final Uuid _uuid = const Uuid();

  late final TextEditingController _locationNameCtrl;
  late final TextEditingController _addressDetailCtrl;
  late final TextEditingController _latitudeCtrl;
  late final TextEditingController _longitudeCtrl;
  late final TextEditingController _notesCtrl;
  final Map<String, TextEditingController> _detailCtrls = {};

  ReportDraft _draft = ReportDraft(reportDate: _todayIso());
  String? _editingStatus;
  OutboxItem? _editingOutbox;
  List<ReportPhoto> _serverPhotos = [];
  final List<int> _deletedServerPhotoIds = [];
  final List<OutboxPhoto> _newPhotos = [];

  List<District> _districts = [];
  List<Village> _villages = [];
  List<Sls> _slsList = [];
  List<Opt> _opts = [];
  List<CropPhase> _cropPhases = [];

  Map<String, String> _errors = {};
  String? _bannerError;
  bool _initialized = false;
  bool _loading = true;
  bool _saving = false;
  bool _locating = false;
  bool _dirty = false;
  bool _allowPop = false;

  bool get _isEditServer => widget.reportId != null;
  bool get _isEditOutbox => widget.outboxId != null;
  bool get _isEditMode => _isEditServer || _isEditOutbox;

  int get _remainingServerPhotos =>
      _serverPhotos.where((p) => !_deletedServerPhotoIds.contains(p.id)).length;
  int get _totalPhotos => _remainingServerPhotos + _newPhotos.length;

  static String _todayIso() {
    final now = DateTime.now();
    return '${now.year}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';
  }

  @override
  void initState() {
    super.initState();
    _locationNameCtrl = TextEditingController();
    _addressDetailCtrl = TextEditingController();
    _latitudeCtrl = TextEditingController();
    _longitudeCtrl = TextEditingController();
    _notesCtrl = TextEditingController();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_initialized) {
      _initialized = true;
      _bootstrap();
    }
  }

  @override
  void dispose() {
    _locationNameCtrl.dispose();
    _addressDetailCtrl.dispose();
    _latitudeCtrl.dispose();
    _longitudeCtrl.dispose();
    _notesCtrl.dispose();
    for (final ctrl in _detailCtrls.values) {
      ctrl.dispose();
    }
    super.dispose();
  }

  Future<void> _bootstrap() async {
    final app = AppScope.of(context);
    setState(() {
      _loading = true;
      _bannerError = null;
    });

    try {
      final districtsFuture = _safeRef(() => app.reference.districts());
      final optsFuture = _safeRef(() => app.reference.opts());

      _districts = await districtsFuture ?? const [];
      _opts = await optsFuture ?? const [];

      if (_isEditServer) {
        final user = app.session.user;
        Report? report;
        if (!app.isOnline && user != null) {
          report = app.cache.getReportDetail(user.id, widget.reportId!);
          if (report == null) {
            if (!mounted) return;
            setState(() {
              _loading = false;
              _bannerError =
                  'Data laporan belum tersedia di cache offline. Sambungkan internet untuk membukanya.';
            });
            return;
          }
        } else {
          try {
            report = await app.api.report(widget.reportId!);
            if (user != null) await app.cache.saveReportDetail(user.id, report);
          } on ApiException catch (e) {
            if (e.isNetwork && user != null) {
              report = app.cache.getReportDetail(user.id, widget.reportId!);
            }
            if (report == null) rethrow;
          }
        }
        _editingStatus = report.status;
        _serverPhotos = List<ReportPhoto>.from(report.photos);
        final detail = _extractDetailFromReport(report);
        _draft = ReportDraft.fromReport(report).copyWith(detail: detail);
      } else if (_isEditOutbox) {
        final item = app.outbox.find(widget.outboxId!);
        if (item == null) {
          if (!mounted) return;
          setState(() {
            _loading = false;
            _bannerError = 'Laporan di antrian tidak ditemukan.';
          });
          return;
        }
        _editingOutbox = item;
        _newPhotos
          ..clear()
          ..addAll(item.photos);
        final detail = _extractDetailFromPayload(item.payload);
        _draft = ReportDraft.fromPayload(item.payload).copyWith(
          reportDate: (item.payload['report_date'] as String?)?.isNotEmpty == true
              ? item.payload['report_date'] as String
              : _todayIso(),
          detail: detail,
        );
      } else {
        final assignedDistrictId = app.session.user?.assignedDistrictId;
        _draft = ReportDraft(
          reportType: Labels.creatableTypes.first,
          reportDate: _todayIso(),
          districtId: assignedDistrictId,
        );
      }

      _syncControllersFromDraft();

      if (_draft.districtId != null) {
        _villages = await _safeRef(() => app.reference.villages(_draft.districtId!)) ?? const [];
      }
      if (_draft.villageId != null) {
        _slsList = await _safeRef(() => app.reference.sls(_draft.villageId!)) ?? const [];
      }
      final cropType = _draft.detail['crop_type'];
      if (_draft.reportType == 'pest' && cropType != null && cropType.isNotEmpty) {
        _cropPhases = await app.reference.cropPhases(cropType);
      }
    } on ApiException catch (e) {
      _bannerError = e.message;
    } catch (_) {
      _bannerError = 'Gagal memuat data formulir laporan.';
    }

    if (!mounted) return;
    setState(() => _loading = false);
  }

  Future<T?> _safeRef<T>(Future<T> Function() loader) async {
    try {
      return await loader();
    } on ApiException {
      return null;
    } catch (_) {
      return null;
    }
  }

  Map<String, String> _extractDetailFromReport(Report report) {
    final map = <String, String>{};
    void put(String key, Object? value) {
      if (value == null) return;
      final str = value.toString().trim();
      if (str.isNotEmpty) map[key] = str;
    }

    switch (report.reportType) {
      case 'pest':
        final d = report.pestDetail;
        if (d != null) {
          put('opt_id', d.optId);
          put('crop_type', d.cropType);
          put('crop_phase', d.cropPhase);
          put('crop_age_days', d.cropAgeDays);
          put('population_intensity', d.populationIntensity);
          put('etl_unit', d.etlUnit);
          put('intensity_level', d.intensityLevel);
          put('affected_area_ha', d.affectedAreaHa);
          put('threatened_area_ha', d.threatenedAreaHa);
        }
        break;
      case 'irrigation':
        final d = report.irrigationDetail;
        if (d != null) {
          put('irrigation_area_name', d.irrigationAreaName);
          put('channel_type', d.channelType);
          put('physical_condition', d.physicalCondition);
          put('water_discharge_status', d.waterDischargeStatus);
          put('service_area_ha', d.serviceAreaHa);
          put('repair_status', d.repairStatus);
          put('action_taken', d.actionTaken);
        }
        break;
      case 'fertilizer':
        final d = report.fertilizerDetail;
        if (d != null) {
          put('fertilizer_type', d.fertilizerType);
          put('availability_status', d.availabilityStatus);
        }
        break;
      case 'weather':
        final d = report.weatherDetail;
        if (d != null) {
          put('weather_condition', d.weatherCondition);
          put('temperature_c', d.temperatureC);
          put('humidity_pct', d.humidityPct);
          put('rainfall_mm', d.rainfallMm);
          put('wind_speed_kmh', d.windSpeedKmh);
          put('wind_direction', d.windDirection);
          put('impacted_area_ha', d.impactedAreaHa);
        }
        break;
      case 'equipment':
        final d = report.equipmentDetail;
        if (d != null) {
          put('equipment_category', d.equipmentCategory);
          put('equipment_name', d.equipmentName);
          put('unit_count', d.unitCount);
          put('condition_status', d.conditionStatus);
          put('ownership_group', d.ownershipGroup);
        }
        break;
    }
    return map;
  }

  Map<String, String> _extractDetailFromPayload(Map<String, dynamic> payload) {
    final type = payload['report_type'] as String?;
    if (type == null || type.isEmpty) return {};
    final rawDetail = payload['${type}_detail'];
    if (rawDetail is! Map) return {};
    final result = <String, String>{};
    rawDetail.forEach((key, value) {
      if (value == null) return;
      final text = value.toString().trim();
      if (text.isNotEmpty) result[key.toString()] = text;
    });
    return result;
  }

  void _syncControllersFromDraft() {
    _locationNameCtrl.text = _draft.locationName;
    _addressDetailCtrl.text = _draft.addressDetail;
    _latitudeCtrl.text = _draft.latitude;
    _longitudeCtrl.text = _draft.longitude;
    _notesCtrl.text = _draft.notes;

    for (final ctrl in _detailCtrls.values) {
      ctrl.dispose();
    }
    _detailCtrls.clear();

    for (final field in ReportFields.of(_draft.reportType)) {
      if (field.kind == FieldKind.text ||
          field.kind == FieldKind.longText ||
          field.kind == FieldKind.decimal ||
          field.kind == FieldKind.integer) {
        _detailCtrls[field.key] = TextEditingController(text: _draft.detail[field.key] ?? '');
      }
    }
  }

  TextEditingController _detailController(String key) {
    return _detailCtrls.putIfAbsent(
      key,
      () => TextEditingController(text: _draft.detail[key] ?? ''),
    );
  }

  void _updateDraft(ReportDraft next, {bool markDirty = true}) {
    setState(() {
      _draft = next;
      if (markDirty) _dirty = true;
    });
  }

  ReportDraft _replaceDraft({
    String? reportType,
    String? reportDate,
    String? eventDate,
    bool clearEventDate = false,
    int? districtId,
    int? villageId,
    bool clearVillage = false,
    int? slsId,
    bool clearSls = false,
    String? locationName,
    String? addressDetail,
    String? latitude,
    String? longitude,
    String? notes,
    String? commodity,
    Map<String, String>? detail,
  }) {
    return ReportDraft(
      clientUuid: _draft.clientUuid,
      reportType: reportType ?? _draft.reportType,
      reportDate: reportDate ?? _draft.reportDate,
      eventDate: clearEventDate ? null : (eventDate ?? _draft.eventDate),
      districtId: districtId ?? _draft.districtId,
      villageId: clearVillage ? null : (villageId ?? _draft.villageId),
      slsId: clearSls ? null : (slsId ?? _draft.slsId),
      locationName: locationName ?? _draft.locationName,
      addressDetail: addressDetail ?? _draft.addressDetail,
      latitude: latitude ?? _draft.latitude,
      longitude: longitude ?? _draft.longitude,
      notes: notes ?? _draft.notes,
      commodity: commodity ?? _draft.commodity,
      detail: detail ?? _draft.detail,
    );
  }

  void _setDetailValue(String key, String? value) {
    final nextDetail = Map<String, String>.from(_draft.detail);
    if (value == null || value.isEmpty) {
      nextDetail.remove(key);
    } else {
      nextDetail[key] = value;
    }
    _errors.remove(key);
    _updateDraft(_replaceDraft(detail: nextDetail));
  }

  Future<void> _onReportTypeChanged(String? type) async {
    if (type == null || type == _draft.reportType || _isEditMode) return;
    for (final ctrl in _detailCtrls.values) {
      ctrl.dispose();
    }
    _detailCtrls.clear();
    setState(() {
      _cropPhases = [];
      _errors.clear();
      _draft = _replaceDraft(reportType: type, detail: {});
      _dirty = true;
    });
  }

  Future<void> _onDistrictChanged(int? districtId) async {
    if (districtId == _draft.districtId) return;
    _errors.remove('district_id');
    _updateDraft(
      _replaceDraft(
        districtId: districtId,
        clearVillage: true,
        clearSls: true,
      ),
    );
    setState(() {
      _villages = [];
      _slsList = [];
    });
    if (districtId == null) return;
    final app = AppScope.of(context);
    final loaded = await _safeRef(() => app.reference.villages(districtId)) ?? const [];
    if (!mounted || _draft.districtId != districtId) return;
    setState(() => _villages = loaded);
  }

  Future<void> _onVillageChanged(int? villageId) async {
    if (villageId == _draft.villageId) return;
    _updateDraft(
      _replaceDraft(
        villageId: villageId,
        clearVillage: villageId == null,
        clearSls: true,
      ),
    );
    setState(() => _slsList = []);
    if (villageId == null) return;
    final app = AppScope.of(context);
    final loaded = await _safeRef(() => app.reference.sls(villageId)) ?? const [];
    if (!mounted || _draft.villageId != villageId) return;
    setState(() => _slsList = loaded);
  }

  Future<void> _onCropTypeChanged(String? cropType) async {
    final app = AppScope.of(context);
    final nextDetail = Map<String, String>.from(_draft.detail);
    if (cropType == null || cropType.isEmpty) {
      nextDetail.remove('crop_type');
      nextDetail.remove('crop_phase');
      _updateDraft(_replaceDraft(detail: nextDetail));
      setState(() => _cropPhases = []);
      return;
    }
    nextDetail['crop_type'] = cropType;
    nextDetail.remove('crop_phase');
    _errors.remove('crop_type');
    _updateDraft(_replaceDraft(detail: nextDetail));

    final phases = await app.reference.cropPhases(cropType);
    if (!mounted || _draft.detail['crop_type'] != cropType) return;
    setState(() => _cropPhases = phases);
  }

  Future<void> _onOptChanged(int? optId) async {
    final nextDetail = Map<String, String>.from(_draft.detail);
    if (optId == null) {
      nextDetail.remove('opt_id');
      nextDetail.remove('etl_unit');
    } else {
      nextDetail['opt_id'] = '$optId';
      final opt = _opts.where((o) => o.id == optId).firstOrNull;
      if (opt?.etlUnit != null && opt!.etlUnit!.isNotEmpty) {
        nextDetail['etl_unit'] = opt.etlUnit!;
      } else {
        nextDetail.remove('etl_unit');
      }
    }
    _errors.remove('opt_id');
    _updateDraft(_replaceDraft(detail: nextDetail));
  }

  Future<void> _captureGps() async {
    setState(() => _locating = true);
    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        _showSnack('Layanan lokasi (GPS) belum aktif.');
        return;
      }
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        _showSnack('Izin lokasi ditolak. Aktifkan izin lokasi untuk mengambil koordinat.');
        return;
      }
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high),
      );
      if (!mounted) return;
      _applyCoordinates(position.latitude, position.longitude);
      _showSnack('Koordinat GPS berhasil diambil.');
    } catch (_) {
      if (!mounted) return;
      _showSnack('Gagal mengambil koordinat GPS.');
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  void _applyCoordinates(double lat, double lng) {
    final latText = lat.toStringAsFixed(6);
    final lngText = lng.toStringAsFixed(6);
    _latitudeCtrl.text = latText;
    _longitudeCtrl.text = lngText;
    _errors.remove('latitude');
    _errors.remove('longitude');
    _updateDraft(_replaceDraft(latitude: latText, longitude: lngText));
  }

  Future<void> _openMapPicker() async {
    final initialLat = ReportDraft.parseNumber(_draft.latitude);
    final initialLng = ReportDraft.parseNumber(_draft.longitude);
    LatLng? picked = (initialLat != null && initialLng != null)
        ? LatLng(initialLat, initialLng)
        : null;

    final result = await showDialog<LatLng>(
      context: context,
      builder: (dialogContext) {
        return StatefulBuilder(
          builder: (context, setDialogState) {
            final points = picked == null
                ? const <MapPoint>[]
                : [
                    MapPoint(
                      id: 1,
                      latitude: picked!.latitude,
                      longitude: picked!.longitude,
                      title: 'Titik dipilih',
                    ),
                  ];
            return Dialog.fullscreen(
              child: Scaffold(
                appBar: AppTopBar(
                  title: 'Pilih Titik di Peta',
                  onBack: () => Navigator.of(dialogContext).pop(),
                  actions: [
                    TextButton(
                      onPressed: picked == null
                          ? null
                          : () => Navigator.of(dialogContext).pop(picked),
                      child: Text(
                        'Gunakan',
                        style: TextStyle(
                          color: dialogContext.jagapadiColors.onHeader,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ],
                ),
                body: Column(
                  children: [
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                      color: Theme.of(dialogContext).colorScheme.surfaceContainerHighest,
                      child: Text(
                        picked == null
                            ? 'Ketuk lokasi pada peta untuk memilih titik koordinat.'
                            : 'Dipilih: ${picked!.latitude.toStringAsFixed(6)}, ${picked!.longitude.toStringAsFixed(6)}',
                        style: Theme.of(dialogContext).textTheme.bodySmall,
                      ),
                    ),
                    Expanded(
                      child: OsmMap(
                        points: points,
                        center: picked ?? jemberCenter,
                        initialZoom: picked == null ? 11 : 15,
                        onTap: (latLng) => setDialogState(() => picked = latLng),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );

    if (result != null && mounted) {
      _applyCoordinates(result.latitude, result.longitude);
    }
  }

  Future<void> _pickPhoto(ImageSource source) async {
    if (_totalPhotos >= ReportDraft.maxPhotos) {
      _showSnack('Maksimal ${ReportDraft.maxPhotos} foto per laporan.');
      return;
    }
    try {
      final xfile = await _picker.pickImage(
        source: source,
        maxWidth: 1280,
        imageQuality: 80,
      );
      if (xfile == null) return;
      final bytes = await xfile.readAsBytes();
      if (!mounted) return;
      if (bytes.isEmpty) {
        _showSnack('Foto yang dipilih kosong. Silakan pilih foto lain.');
        return;
      }
      setState(() {
        _newPhotos.add(
          OutboxPhoto(
            id: _uuid.v4(),
            name: xfile.name.isNotEmpty ? xfile.name : 'foto-${_newPhotos.length + 1}.jpg',
            bytes: bytes,
          ),
        );
        _errors.remove('photos');
        _dirty = true;
      });
    } catch (_) {
      if (!mounted) return;
      _showSnack('Gagal mengambil foto.');
    }
  }

  void _showPhotoSourceSheet() {
    showModalBottomSheet<void>(
      context: context,
      useSafeArea: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera),
              title: const Text('Ambil dari Kamera'),
              onTap: () {
                Navigator.pop(sheetContext);
                _pickPhoto(ImageSource.camera);
              },
            ),
            ListTile(
              leading: const Icon(Icons.photo_library),
              title: const Text('Pilih dari Galeri'),
              onTap: () {
                Navigator.pop(sheetContext);
                _pickPhoto(ImageSource.gallery);
              },
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _save({required bool submit}) async {
    if (_saving) return;
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) {
      _showSnack('Sesi berakhir. Silakan masuk kembali.');
      return;
    }

    // Sync controller text into draft before validating.
    final syncedDetail = Map<String, String>.from(_draft.detail);
    for (final entry in _detailCtrls.entries) {
      final text = entry.value.text.trim();
      if (text.isEmpty) {
        syncedDetail.remove(entry.key);
      } else {
        syncedDetail[entry.key] = text;
      }
    }
    _draft = _replaceDraft(
      locationName: _locationNameCtrl.text,
      addressDetail: _addressDetailCtrl.text,
      latitude: _latitudeCtrl.text,
      longitude: _longitudeCtrl.text,
      notes: _notesCtrl.text,
      detail: syncedDetail,
    );

    final validationErrors = _draft.validate(
      submit: submit,
      photoCount: _newPhotos.length,
      serverPhotoCount: _isEditServer ? _remainingServerPhotos : 0,
    );

    if (validationErrors.isNotEmpty) {
      setState(() {
        _errors = validationErrors;
        _bannerError = validationErrors.values.first;
      });
      return;
    }

    // P1 Fix: abort with clear error if any local photo bytes are empty.
    if (_newPhotos.any((p) => p.bytes.isEmpty)) {
      const msg = 'Ada foto lokal yang cache-nya kosong atau rusak. Hapus dan lampirkan ulang foto sebelum menyimpan.';
      setState(() => _bannerError = msg);
      _showSnack(msg);
      return;
    }

    setState(() {
      _saving = true;
      _errors = {};
      _bannerError = null;
    });

    try {
      if (_isEditServer) {
        await _saveEditServer(app, submit: submit);
      } else if (_isEditOutbox) {
        await _saveEditOutbox(app, user, submit: submit);
      } else {
        await _saveNewReport(app, user, submit: submit);
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _bannerError = e.message;
        _saving = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _bannerError = 'Terjadi kesalahan saat menyimpan laporan.';
        _saving = false;
      });
    }
  }

  Future<void> _queueEditServer(
    AppContainer app, {
    required int reportId,
    required Map<String, dynamic> payload,
    required bool submit,
    String? lastError,
  }) async {
    final user = app.session.user;
    await app.enqueueAction(
      actionType: OutboxActionType.updateReport,
      payload: {
        'report_id': reportId,
        'report_type': _draft.reportType,
        'location_name': _draft.locationName,
        'data': payload,
        'deleted_photo_ids': List<int>.from(_deletedServerPhotoIds),
        'submit': submit,
      },
      photos: List<OutboxPhoto>.from(_newPhotos),
      lastError: lastError,
    );
    if (submit && user != null) {
      await app.cache.updateReportStatusLocally(user.id, reportId, 'Submitted');
    }
    if (!mounted) return;
    _showSnack('Offline: perubahan laporan dimasukkan ke Antrian dan akan dikirim saat online.');
    _finishNavigation(AppRoutes.outbox);
  }

  Future<void> _saveEditServer(AppContainer app, {required bool submit}) async {
    final reportId = widget.reportId!;

    // P1 Fix: double-check before issuing any mutation.
    if (_newPhotos.any((p) => p.bytes.isEmpty)) {
      throw ApiException(
        422,
        'Ada foto baru dengan data kosong. Hapus dan lampirkan ulang foto tersebut terlebih dahulu.',
      );
    }

    final payload = _draft.toPayload();
    final shouldSubmit = submit &&
        (_editingStatus == null || _editingStatus == 'Draf' || _editingStatus == 'Ditolak');

    if (!app.isOnline) {
      await _queueEditServer(
        app,
        reportId: reportId,
        payload: payload,
        submit: shouldSubmit,
      );
      return;
    }

    try {
      await app.api.updateReport(reportId, payload);

      for (final photoId in List<int>.from(_deletedServerPhotoIds)) {
        await app.api.deleteReportPhoto(reportId, photoId);
      }
      for (final photo in List<OutboxPhoto>.from(_newPhotos)) {
        await app.api.uploadReportPhoto(reportId, photo);
      }

      if (shouldSubmit) {
        await app.api.submitReport(reportId);
      }

      final user = app.session.user;
      if (user != null) {
        try {
          final refreshed = await app.api.report(reportId);
          await app.cache.upsertReport(user.id, refreshed);
        } on ApiException {
          // Abaikan kegagalan refresh detail setelah simpan berhasil.
        }
      }

      if (!mounted) return;
      _showSnack(submit ? 'Laporan diperbarui dan dikirim.' : 'Perubahan laporan disimpan.');
      _finishNavigation(AppRoutes.reportPath(reportId));
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await _queueEditServer(
          app,
          reportId: reportId,
          payload: payload,
          submit: shouldSubmit,
          lastError: e.message,
        );
        return;
      }
      rethrow;
    }
  }

  Future<void> _saveEditOutbox(AppContainer app, User user, {required bool submit}) async {
    final existing = _editingOutbox!;
    final payload = _draft.toPayload(submit: submit);

    if (!app.isOnline) {
      await app.outbox.update(
        existing.copyWith(
          payload: payload,
          photos: List<OutboxPhoto>.from(_newPhotos),
          status: OutboxStatus.queued,
        ),
      );
      if (!mounted) return;
      _showSnack('Offline: perubahan disimpan di Antrian.');
      _finishNavigation(AppRoutes.outbox);
      return;
    }

    try {
      final report = await app.api.createReport(payload, _newPhotos);
      if (submit && report.status == 'Draf') {
        await app.api.submitReport(report.id);
      }
      await app.outbox.discard(existing.id);
      await app.cache.upsertReport(user.id, submit ? report.copyWith(status: 'Submitted') : report);
      if (!mounted) return;
      _showSnack(submit ? 'Laporan berhasil dikirim dari antrian.' : 'Draf berhasil dikirim ke server.');
      _finishNavigation(AppRoutes.reportPath(report.id));
    } on ApiException catch (e) {
      if (e.status == 0) {
        await app.outbox.update(
          existing.copyWith(
            payload: payload,
            photos: List<OutboxPhoto>.from(_newPhotos),
            status: OutboxStatus.queued,
            lastError: e.message,
          ),
        );
        if (!mounted) return;
        _showSnack('Tidak ada koneksi. Perubahan disimpan di antrian offline.');
        _finishNavigation(AppRoutes.outbox);
        return;
      }
      rethrow;
    }
  }

  Future<void> _saveNewReport(AppContainer app, User user, {required bool submit}) async {
    final payload = _draft.toPayload(submit: submit);

    if (!app.isOnline) {
      final item = OutboxItem(
        id: _draft.clientUuid,
        ownerId: user.id,
        actionType: OutboxActionType.createReport,
        payload: payload,
        photos: List<OutboxPhoto>.from(_newPhotos),
        status: OutboxStatus.queued,
        createdAt: DateTime.now().millisecondsSinceEpoch,
      );
      await app.outbox.put(item);
      if (!mounted) return;
      _showSnack('Offline: laporan dimasukkan ke Antrian dan akan dikirim saat online.');
      _finishNavigation(AppRoutes.outbox);
      return;
    }

    try {
      final report = await app.api.createReport(payload, _newPhotos);
      if (submit && report.status == 'Draf') {
        await app.api.submitReport(report.id);
      }
      await app.cache.upsertReport(user.id, submit ? report.copyWith(status: 'Submitted') : report);
      if (!mounted) return;
      _showSnack(submit ? 'Laporan berhasil dikirim.' : 'Draf laporan berhasil disimpan.');
      _finishNavigation(AppRoutes.reportPath(report.id));
    } on ApiException catch (e) {
      if (e.status == 0) {
        final item = OutboxItem(
          id: _draft.clientUuid,
          ownerId: user.id,
          actionType: OutboxActionType.createReport,
          payload: payload,
          photos: List<OutboxPhoto>.from(_newPhotos),
          status: OutboxStatus.queued,
          lastError: e.message,
          createdAt: DateTime.now().millisecondsSinceEpoch,
        );
        await app.outbox.put(item);
        if (!mounted) return;
        _showSnack('Offline: laporan dimasukkan ke antrian dan akan dikirim saat online.');
        _finishNavigation(AppRoutes.outbox);
        return;
      }
      rethrow;
    }
  }

  void _finishNavigation(String fallbackRoute) {
    setState(() {
      _dirty = false;
      _allowPop = true;
      _saving = false;
    });
    if (context.canPop()) {
      context.pop(true);
    } else {
      context.go(fallbackRoute);
    }
  }

  Future<bool> _confirmDiscard() async {
    final discard = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Batalkan perubahan?'),
        content: const Text('Perubahan yang belum disimpan akan hilang. Keluar dari formulir?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Lanjut Mengisi'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );
    return discard == true;
  }

  void _showSnack(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  String _title() {
    if (_isEditServer) return 'Ubah Laporan';
    if (_isEditOutbox) return 'Perbaiki Antrian';
    return 'Laporan Baru';
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final scheme = Theme.of(context).colorScheme;
    final colors = context.jagapadiColors;

    return PopScope(
      canPop: _allowPop || !_dirty,
      onPopInvokedWithResult: (didPop, result) async {
        if (didPop) return;
        final discard = await _confirmDiscard();
        if (!discard || !context.mounted) return;
        setState(() => _allowPop = true);
        if (context.canPop()) {
          context.pop();
        } else {
          context.go(AppRoutes.reports);
        }
      },
      child: Scaffold(
        appBar: AppTopBar(
          title: _title(),
          onBack: () async {
            if (_dirty && !_allowPop) {
              final discard = await _confirmDiscard();
              if (!discard || !context.mounted) return;
              setState(() => _allowPop = true);
            }
            if (!context.mounted) return;
            if (context.canPop()) {
              context.pop();
            } else {
              context.go(AppRoutes.reports);
            }
          },
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (_bannerError != null) ...[
                      MessageBox(message: _bannerError!, isError: true),
                      const SizedBox(height: 12),
                    ],
                    _buildGeneralSection(app),
                    const SizedBox(height: 12),
                    _buildLocationSection(),
                    const SizedBox(height: 12),
                    if (ReportFields.of(_draft.reportType).isNotEmpty) ...[
                      _buildDynamicFieldsSection(app),
                      const SizedBox(height: 12),
                    ],
                    _buildPhotosSection(app, scheme, colors),
                    const SizedBox(height: 12),
                    _buildNotesSection(),
                    const SizedBox(height: 20),
                    PrimaryButton(
                      label: 'Kirim Laporan',
                      loading: _saving,
                      onPressed: () => _save(submit: true),
                    ),
                    const SizedBox(height: 10),
                    OutlinedButton(
                      onPressed: _saving ? null : () => _save(submit: false),
                      child: Text(_isEditServer ? 'Simpan Perubahan' : 'Simpan sebagai Draf'),
                    ),
                  ],
                ),
              ),
      ),
    );
  }

  Widget _buildGeneralSection(AppContainer app) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final typeOptions = Labels.creatableTypes
        .map((code) => PickerOption<String>(code, Labels.type(code)))
        .toList();

    return SectionCard(
      title: 'Informasi Umum',
      child: Column(
        children: [
          PickerField<String>(
            label: 'Jenis Laporan',
            options: typeOptions,
            selected: _draft.reportType,
            enabled: !_isEditMode,
            errorText: _errors['report_type'],
            onSelect: _onReportTypeChanged,
          ),
          const SizedBox(height: 12),
          DateField(
            label: 'Tanggal Laporan',
            value: _draft.reportDate,
            lastDate: today,
            errorText: _errors['report_date'],
            onChanged: (value) {
              if (value == null || value.isEmpty) return;
              _errors.remove('report_date');
              _updateDraft(_replaceDraft(reportDate: value));
            },
          ),
          const SizedBox(height: 12),
          DateField(
            label: 'Tanggal Kejadian (opsional)',
            value: _draft.eventDate,
            clearable: true,
            lastDate: today,
            errorText: _errors['event_date'],
            onChanged: (value) {
              _errors.remove('event_date');
              _updateDraft(
                _replaceDraft(
                  eventDate: value,
                  clearEventDate: value == null || value.isEmpty,
                ),
              );
            },
          ),
        ],
      ),
    );
  }

  Widget _buildLocationSection() {
    final districtOptions = _districts
        .map((d) => PickerOption<int>(d.id, d.name, subtitle: d.code))
        .toList();
    final villageOptions = _villages
        .map((v) => PickerOption<int>(v.id, v.name, subtitle: v.code))
        .toList();
    final slsOptions = _slsList
        .map((s) => PickerOption<int>(s.id, s.name, subtitle: s.displayCode))
        .toList();

    return SectionCard(
      title: 'Lokasi & Koordinat',
      child: Column(
        children: [
          PickerField<int>(
            label: 'Kecamatan',
            options: districtOptions,
            selected: _draft.districtId,
            errorText: _errors['district_id'],
            onSelect: _onDistrictChanged,
          ),
          const SizedBox(height: 12),
          PickerField<int>(
            label: 'Desa / Kelurahan (opsional)',
            options: villageOptions,
            selected: _draft.villageId,
            enabled: _draft.districtId != null,
            clearable: true,
            onSelect: _onVillageChanged,
          ),
          const SizedBox(height: 12),
          PickerField<int>(
            label: 'SLS / Sub-SLS (opsional)',
            options: slsOptions,
            selected: _draft.slsId,
            enabled: _draft.villageId != null,
            clearable: true,
            onSelect: (slsId) {
              _updateDraft(
                _replaceDraft(slsId: slsId, clearSls: slsId == null),
              );
            },
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: _locationNameCtrl,
            decoration: const InputDecoration(
              labelText: 'Nama Lokasi / Blok (opsional)',
            ),
            onChanged: (value) => _dirty = true,
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: _addressDetailCtrl,
            decoration: const InputDecoration(
              labelText: 'Alamat / Patokan (opsional)',
            ),
            maxLines: 2,
            onChanged: (value) => _dirty = true,
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextFormField(
                  controller: _latitudeCtrl,
                  keyboardType: const TextInputType.numberWithOptions(signed: true, decimal: true),
                  decoration: InputDecoration(
                    labelText: 'Lintang',
                    errorText: _errors['latitude'],
                  ),
                  onChanged: (value) {
                    _errors.remove('latitude');
                    _dirty = true;
                  },
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  controller: _longitudeCtrl,
                  keyboardType: const TextInputType.numberWithOptions(signed: true, decimal: true),
                  decoration: InputDecoration(
                    labelText: 'Bujur',
                    errorText: _errors['longitude'],
                  ),
                  onChanged: (value) {
                    _errors.remove('longitude');
                    _dirty = true;
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _locating ? null : _captureGps,
                  icon: _locating
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.my_location),
                  label: const Text('Ambil GPS'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _openMapPicker,
                  icon: const Icon(Icons.map_outlined),
                  label: const Text('Pilih di Peta'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDynamicFieldsSection(AppContainer app) {
    final type = _draft.reportType!;
    final fields = ReportFields.of(type).where((f) => f.kind != FieldKind.hidden).toList();
    return SectionCard(
      title: 'Rincian ${Labels.type(type)}',
      child: Column(
        children: [
          for (var i = 0; i < fields.length; i++) ...[
            if (i > 0) const SizedBox(height: 12),
            _buildField(app, type, fields[i]),
          ],
        ],
      ),
    );
  }

  Widget _buildField(AppContainer app, String reportType, ReportField field) {
    final label = field.required ? '${field.label} *' : field.label;
    final errorText = _errors[field.key];

    switch (field.kind) {
      case FieldKind.hidden:
        return const SizedBox.shrink();
      case FieldKind.opt:
        final options = _opts
            .map((o) => PickerOption<int>(o.id, o.name, subtitle: o.scientificName ?? o.localName))
            .toList();
        return PickerField<int>(
          label: label,
          options: options,
          selected: int.tryParse(_draft.detail[field.key] ?? ''),
          clearable: !field.required,
          errorText: errorText,
          onSelect: _onOptChanged,
        );
      case FieldKind.crop:
        final options = Labels.crops
            .map((e) => PickerOption<String>(e.key, e.value))
            .toList();
        return PickerField<String>(
          label: label,
          options: options,
          selected: _draft.detail[field.key],
          clearable: !field.required,
          errorText: errorText,
          onSelect: _onCropTypeChanged,
        );
      case FieldKind.cropPhase:
        final options = _cropPhases
            .map((p) => PickerOption<String>(p.code, p.label))
            .toList();
        return PickerField<String>(
          label: label,
          options: options,
          selected: _draft.detail[field.key],
          enabled: options.isNotEmpty,
          clearable: true,
          errorText: errorText,
          hint: options.isEmpty ? 'Pilih komoditas terlebih dahulu' : null,
          onSelect: (value) => _setDetailValue(field.key, value),
        );
      case FieldKind.kamus:
        final kamusOptions = app.kamus
            .options(ReportFields.kamusKey(reportType, field))
            .map((k) => PickerOption<String>(k.kode, k.label))
            .toList();
        return PickerField<String>(
          label: label,
          options: kamusOptions,
          selected: _draft.detail[field.key],
          clearable: !field.required,
          errorText: errorText,
          onSelect: (value) => _setDetailValue(field.key, value),
        );
      case FieldKind.decimal:
        return TextFormField(
          controller: _detailController(field.key),
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: InputDecoration(
            labelText: label,
            errorText: errorText,
          ),
          onChanged: (value) {
            _errors.remove(field.key);
            _dirty = true;
          },
        );
      case FieldKind.integer:
        return TextFormField(
          controller: _detailController(field.key),
          keyboardType: TextInputType.number,
          decoration: InputDecoration(
            labelText: label,
            errorText: errorText,
          ),
          onChanged: (value) {
            _errors.remove(field.key);
            _dirty = true;
          },
        );
      case FieldKind.longText:
        return TextFormField(
          controller: _detailController(field.key),
          maxLines: 3,
          decoration: InputDecoration(
            labelText: label,
            errorText: errorText,
          ),
          onChanged: (value) {
            _errors.remove(field.key);
            _dirty = true;
          },
        );
      case FieldKind.text:
        return TextFormField(
          controller: _detailController(field.key),
          decoration: InputDecoration(
            labelText: label,
            errorText: errorText,
          ),
          onChanged: (value) {
            _errors.remove(field.key);
            _dirty = true;
          },
        );
    }
  }

  Widget _buildPhotosSection(
    AppContainer app,
    ColorScheme scheme,
    JagapadiExtraColors colors,
  ) {
    final visibleServerPhotos = _serverPhotos
        .where((p) => !_deletedServerPhotoIds.contains(p.id))
        .toList();

    return SectionCard(
      title: 'Foto Bukti ($_totalPhotos/${ReportDraft.maxPhotos})',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Minimal 1 foto saat mengirim laporan. Draf baru boleh tanpa foto.',
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
          ),
          if (_errors['photos'] != null) ...[
            const SizedBox(height: 8),
            Text(
              _errors['photos']!,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.danger),
            ),
          ],
          const SizedBox(height: 12),
          Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              for (final photo in visibleServerPhotos)
                _PhotoTile(
                  child: Image.network(
                    app.api.photoUrl(photo.filePath),
                    fit: BoxFit.cover,
                    errorBuilder: (_, _, _) => const Center(child: Icon(Icons.broken_image_outlined)),
                  ),
                  onRemove: () {
                    setState(() {
                      _deletedServerPhotoIds.add(photo.id);
                      _dirty = true;
                    });
                  },
                ),
              for (var i = 0; i < _newPhotos.length; i++)
                _PhotoTile(
                  child: _newPhotos[i].bytes.isNotEmpty
                      ? Image.memory(
                          _newPhotos[i].bytes,
                          fit: BoxFit.cover,
                        )
                      : ColoredBox(
                          color: colors.danger.withValues(alpha: 0.12),
                          child: Center(
                            child: Icon(Icons.broken_image, color: colors.danger),
                          ),
                        ),
                  onRemove: () {
                    setState(() {
                      _newPhotos.removeAt(i);
                      _errors.remove('photos');
                      _dirty = true;
                    });
                  },
                ),
              if (_totalPhotos < ReportDraft.maxPhotos)
                InkWell(
                  onTap: _showPhotoSourceSheet,
                  borderRadius: BorderRadius.circular(12),
                  child: Container(
                    width: 88,
                    height: 88,
                    decoration: BoxDecoration(
                      color: scheme.primaryContainer.withValues(alpha: 0.45),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: scheme.primary.withValues(alpha: 0.4)),
                    ),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.add_a_photo_outlined, color: scheme.primary),
                        const SizedBox(height: 4),
                        Text(
                          'Tambah',
                          style: TextStyle(fontSize: 11, color: scheme.primary, fontWeight: FontWeight.w600),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildNotesSection() {
    return SectionCard(
      title: 'Catatan Tambahan',
      child: TextFormField(
        controller: _notesCtrl,
        maxLines: 3,
        decoration: const InputDecoration(
          labelText: 'Catatan lapangan (opsional)',
          hintText: 'Tambahkan informasi pendukung jika diperlukan...',
        ),
        onChanged: (value) => _dirty = true,
      ),
    );
  }
}

class _PhotoTile extends StatelessWidget {
  const _PhotoTile({required this.child, required this.onRemove});

  final Widget child;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final colors = context.jagapadiColors;
    return SizedBox(
      width: 88,
      height: 88,
      child: Stack(
        fit: StackFit.expand,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: child,
          ),
          Positioned(
            top: 4,
            right: 4,
            child: InkWell(
              onTap: onRemove,
              customBorder: const CircleBorder(),
              child: Container(
                padding: const EdgeInsets.all(4),
                decoration: BoxDecoration(
                  color: colors.danger.withValues(alpha: 0.88),
                  shape: BoxShape.circle,
                ),
                child: const Icon(Icons.close, size: 14, color: Colors.white),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
