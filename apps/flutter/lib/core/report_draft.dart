import 'package:uuid/uuid.dart';

import 'models.dart';

enum FieldKind { text, longText, decimal, integer, kamus, opt, crop, cropPhase, hidden }

class ReportField {
  final String key;
  final String label;
  final FieldKind kind;
  final bool required;
  final double min;
  final double max;
  final int maxLength;

  ReportField({
    required this.key,
    required this.label,
    required this.kind,
    this.required = false,
    this.min = 0.0,
    this.max = 999999.99,
    this.maxLength = 5000,
  });
}

class ReportFields {
  static final Map<String, List<ReportField>> _fields = {
    'pest': [
      ReportField(key: 'opt_id', label: 'Organisme Pengganggu Tumbuhan (OPT)', kind: FieldKind.opt, required: true),
      ReportField(key: 'crop_type', label: 'Komoditas', kind: FieldKind.crop),
      ReportField(key: 'crop_phase', label: 'Fase tanaman', kind: FieldKind.cropPhase),
      ReportField(key: 'crop_age_days', label: 'Umur tanaman (hari)', kind: FieldKind.integer, min: 1.0, max: 36500.0),
      ReportField(key: 'population_intensity', label: 'Populasi terukur', kind: FieldKind.decimal),
      ReportField(key: 'etl_unit', label: '', kind: FieldKind.hidden),
      ReportField(key: 'intensity_level', label: 'Intensitas serangan', kind: FieldKind.kamus, required: true),
      ReportField(key: 'affected_area_ha', label: 'Luas terserang (ha)', kind: FieldKind.decimal, required: true),
      ReportField(key: 'threatened_area_ha', label: 'Luas populasi (ha)', kind: FieldKind.decimal),
    ],
    'irrigation': [
      ReportField(key: 'irrigation_area_name', label: 'Nama daerah irigasi / saluran', kind: FieldKind.text, maxLength: 200),
      ReportField(key: 'channel_type', label: 'Jenis saluran', kind: FieldKind.kamus, required: true),
      ReportField(key: 'physical_condition', label: 'Kondisi fisik', kind: FieldKind.kamus, required: true),
      ReportField(key: 'water_discharge_status', label: 'Status debit air', kind: FieldKind.kamus, required: true),
      ReportField(key: 'service_area_ha', label: 'Luas layanan (ha)', kind: FieldKind.decimal),
      ReportField(key: 'repair_status', label: 'Status penanganan', kind: FieldKind.kamus),
      ReportField(key: 'action_taken', label: 'Tindakan / keterangan', kind: FieldKind.longText),
    ],
    'fertilizer': [
      ReportField(key: 'fertilizer_type', label: 'Jenis pupuk', kind: FieldKind.kamus, required: true),
      ReportField(key: 'availability_status', label: 'Ketersediaan', kind: FieldKind.kamus),
    ],
    'weather': [
      ReportField(key: 'weather_condition', label: 'Kondisi cuaca', kind: FieldKind.kamus, required: true),
      ReportField(key: 'temperature_c', label: 'Suhu (°C)', kind: FieldKind.decimal, min: 10.0, max: 45.0),
      ReportField(key: 'humidity_pct', label: 'Kelembapan (%)', kind: FieldKind.decimal, max: 100.0),
      ReportField(key: 'rainfall_mm', label: 'Curah hujan (mm)', kind: FieldKind.decimal, max: 9999.99),
      ReportField(key: 'wind_speed_kmh', label: 'Kecepatan angin (km/jam)', kind: FieldKind.decimal, max: 9999.9),
      ReportField(key: 'wind_direction', label: 'Arah angin', kind: FieldKind.text, maxLength: 50),
      ReportField(key: 'impacted_area_ha', label: 'Luas terdampak (ha)', kind: FieldKind.decimal),
    ],
    'equipment': [
      ReportField(key: 'equipment_category', label: 'Kategori alsintan', kind: FieldKind.kamus, required: true),
      ReportField(key: 'equipment_name', label: 'Nama alat/sarana', kind: FieldKind.text, required: true, maxLength: 200),
      ReportField(key: 'unit_count', label: 'Jumlah unit', kind: FieldKind.integer, required: true, min: 1.0, max: 1000000.0),
      ReportField(key: 'condition_status', label: 'Kondisi', kind: FieldKind.kamus, required: true),
      ReportField(key: 'ownership_group', label: 'Kelompok pemilik', kind: FieldKind.text, maxLength: 150),
    ],
  };

  static List<ReportField> of(String? type) => _fields[type] ?? const [];

  static String kamusKey(String type, ReportField field) => '${type}_detail.${field.key}';
}

class ReportDraft {
  static const int maxPhotos = 5;
  static const int maxEventAgeDays = 45;

  final String clientUuid;
  final String? reportType;
  final String reportDate;
  final String? eventDate;
  final int? districtId;
  final int? villageId;
  final int? slsId;
  final String locationName;
  final String addressDetail;
  final String latitude;
  final String longitude;
  final String notes;
  final String? commodity;
  final Map<String, String> detail;

  ReportDraft({
    String clientUuid = '',
    this.reportType,
    this.reportDate = '',
    this.eventDate,
    this.districtId,
    this.villageId,
    this.slsId,
    this.locationName = '',
    this.addressDetail = '',
    this.latitude = '',
    this.longitude = '',
    this.notes = '',
    this.commodity,
    Map<String, String>? detail,
  })  : clientUuid = clientUuid.isNotEmpty ? clientUuid : const Uuid().v4(),
        detail = detail ?? const {};

  static double? parseNumber(String text) {
    if (text.trim().isEmpty) return null;
    final replaced = text.trim().replaceAll(',', '.');
    final parsed = double.tryParse(replaced);
    if (parsed == null || !parsed.isFinite) return null;
    return parsed;
  }

  Map<String, String> validate({
    required bool submit,
    required int photoCount,
    int? serverPhotoCount,
  }) {
    final errors = <String, String>{};
    final totalPhotos = photoCount + (serverPhotoCount ?? 0);

    if (reportType == null || reportType!.isEmpty) {
      errors['report_type'] = 'Pilih jenis laporan terlebih dahulu.';
      return errors;
    }

    if (districtId == null) {
      errors['district_id'] = 'Pilih kecamatan terlebih dahulu.';
    }

    final report = DateTime.tryParse(reportDate);
    final today = DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day);
    if (report == null || report.isAfter(today)) {
      errors['report_date'] = 'Tanggal laporan tidak valid.';
    }

    if (eventDate != null && eventDate!.isNotEmpty) {
      final event = DateTime.tryParse(eventDate!);
      if (event == null) {
        errors['event_date'] = 'Tanggal kejadian tidak valid.';
      } else if (report != null) {
        if (event.isAfter(report)) {
          errors['event_date'] = 'Tanggal kejadian tidak boleh setelah tanggal laporan.';
        } else if (report.difference(event).inDays > maxEventAgeDays) {
          errors['event_date'] = 'Tanggal kejadian maksimal $maxEventAgeDays hari sebelum tanggal laporan.';
        }
      }
    }

    final latBlank = latitude.trim().isEmpty;
    final lngBlank = longitude.trim().isEmpty;
    if (latBlank != lngBlank) {
      errors['latitude'] = 'Isi garis lintang dan bujur, atau kosongkan keduanya.';
    }
    if (!latBlank) {
      final value = parseNumber(latitude);
      if (value == null || value < -90.0 || value > 90.0) {
        errors['latitude'] = 'Isi angka -90 sampai 90.';
      }
    }
    if (!lngBlank) {
      final value = parseNumber(longitude);
      if (value == null || value < -180.0 || value > 180.0) {
        errors['longitude'] = 'Isi angka -180 sampai 180.';
      }
    }

    if (submit) {
      for (final field in ReportFields.of(reportType)) {
        final value = (detail[field.key] ?? '').trim();
        if (value.isEmpty) {
          if (field.required) {
            errors[field.key] = 'Wajib diisi.';
          }
        } else if (field.kind == FieldKind.decimal) {
          final number = parseNumber(value);
          if (number == null || number < field.min || number > field.max) {
            errors[field.key] = 'Isi angka ${_plain(field.min)} sampai ${_plain(field.max)}.';
          }
        } else if (field.kind == FieldKind.integer) {
          final number = int.tryParse(value);
          if (number == null || number < field.min || number > field.max) {
            errors[field.key] = 'Isi bilangan bulat ${_plain(field.min)}–${_plain(field.max)}.';
          }
        } else if (value.length > field.maxLength) {
          errors[field.key] = 'Maksimal ${field.maxLength} karakter.';
        }
      }
    }

    if (totalPhotos > maxPhotos) {
      errors['photos'] = 'Maksimal $maxPhotos foto per laporan.';
    }
    if (totalPhotos == 0 && submit) {
      errors['photos'] = 'Minimal 1 foto bukti lapangan wajib dilampirkan.';
    }

    return errors;
  }

  static String _plain(double value) {
    final text = value.toStringAsFixed(value.truncateToDouble() == value ? 0 : 2);
    return text.replaceAll(RegExp(r'(?<=\d)(?=(\d{3})+(?!\d))'), '.');
  }

  Map<String, dynamic> toPayload({bool? submit}) {
    final payload = <String, dynamic>{};
    if (submit != null) {
      payload['client_uuid'] = clientUuid;
      payload['action'] = submit ? 'submit' : 'draft';
    }
    payload['report_type'] = reportType;
    payload['report_date'] = reportDate;
    payload['event_date'] = eventDate;
    payload['district_id'] = districtId;
    payload['village_id'] = villageId;
    payload['sls_id'] = slsId;
    payload['location_name'] = locationName.trim().isEmpty ? null : locationName.trim();
    payload['address_detail'] = addressDetail.trim().isEmpty ? null : addressDetail.trim();
    payload['latitude'] = parseNumber(latitude);
    payload['longitude'] = parseNumber(longitude);
    payload['notes'] = notes.trim().isEmpty ? null : notes.trim();
    payload['commodity'] = reportType == 'pest' ? detail['crop_type'] : commodity;

    final fields = ReportFields.of(reportType);
    if (fields.isNotEmpty) {
      final detailJson = <String, dynamic>{};
      final includeEmpty = submit == null;
      for (final field in fields) {
        final value = (detail[field.key] ?? '').trim();
        if (value.isEmpty) {
          if (includeEmpty && !field.required) {
            detailJson[field.key] = null;
          }
        } else if (field.kind == FieldKind.decimal) {
          detailJson[field.key] = parseNumber(value);
        } else if (field.kind == FieldKind.integer) {
          detailJson[field.key] = int.tryParse(value);
        } else {
          detailJson[field.key] = value;
        }
      }
      payload['${reportType}_detail'] = detailJson;
    }
    return payload;
  }

  static ReportDraft fromReport(Report report) {
    return ReportDraft(
      clientUuid: report.clientUuid ?? const Uuid().v4(),
      reportType: report.reportType,
      reportDate: report.reportDate ?? '',
      eventDate: report.eventDate,
      districtId: report.districtId,
      villageId: report.villageId,
      slsId: report.slsId,
      locationName: report.locationName ?? '',
      addressDetail: report.addressDetail ?? '',
      latitude: report.latitude?.toString() ?? '',
      longitude: report.longitude?.toString() ?? '',
      notes: report.notes ?? '',
      commodity: report.commodity,
    );
  }

  static ReportDraft fromPayload(Map<String, dynamic> payload) {
    return ReportDraft(
      clientUuid: payload['client_uuid'] as String? ?? const Uuid().v4(),
      reportType: payload['report_type'] as String?,
      reportDate: payload['report_date'] as String? ?? '',
      eventDate: payload['event_date'] as String?,
      districtId: flexInt(payload['district_id']),
      villageId: flexInt(payload['village_id']),
      slsId: flexInt(payload['sls_id']),
      locationName: payload['location_name'] as String? ?? '',
      addressDetail: payload['address_detail'] as String? ?? '',
      latitude: (payload['latitude'] as num?)?.toString() ?? '',
      longitude: (payload['longitude'] as num?)?.toString() ?? '',
      notes: payload['notes'] as String? ?? '',
      commodity: payload['commodity'] as String?,
    );
  }

  ReportDraft copyWith({
    String? clientUuid,
    String? reportType,
    String? reportDate,
    String? eventDate,
    int? districtId,
    int? villageId,
    int? slsId,
    String? locationName,
    String? addressDetail,
    String? latitude,
    String? longitude,
    String? notes,
    String? commodity,
    Map<String, String>? detail,
  }) {
    return ReportDraft(
      clientUuid: clientUuid ?? this.clientUuid,
      reportType: reportType ?? this.reportType,
      reportDate: reportDate ?? this.reportDate,
      eventDate: eventDate ?? this.eventDate,
      districtId: districtId ?? this.districtId,
      villageId: villageId ?? this.villageId,
      slsId: slsId ?? this.slsId,
      locationName: locationName ?? this.locationName,
      addressDetail: addressDetail ?? this.addressDetail,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      notes: notes ?? this.notes,
      commodity: commodity ?? this.commodity,
      detail: detail ?? this.detail,
    );
  }
}
