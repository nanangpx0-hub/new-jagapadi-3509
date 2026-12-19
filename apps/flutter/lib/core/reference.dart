import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'models.dart';

class KamusNilai {
  final String kode;
  final String label;

  KamusNilai({required this.kode, required this.label});

  factory KamusNilai.fromJson(Map<String, dynamic> json) {
    return KamusNilai(
      kode: json['kode'] as String? ?? '',
      label: json['label'] as String? ?? '',
    );
  }

  Map<String, dynamic> toJson() {
    return {'kode': kode, 'label': label};
  }
}

class Kamus {
  final Map<String, List<KamusNilai>> _data;

  Kamus._(this._data);

  static Future<Kamus> load() async {
    final jsonString = await rootBundle.loadString('assets/kamus.json');
    final decoded = jsonDecode(jsonString) as Map<String, dynamic>;
    final variabel = decoded['variabel'] as Map<String, dynamic>? ?? const {};
    final data = <String, List<KamusNilai>>{};
    variabel.forEach((key, value) {
      final nilai = (value as Map?)?['nilai'];
      data[key] = (nilai as List?)
          ?.map((e) => KamusNilai.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList() ?? const <KamusNilai>[];
    });
    return Kamus._(data);
  }

  List<KamusNilai> options(String key) => _data[key] ?? const <KamusNilai>[];

  String label(String key, String? code) {
    if (code == null || code.isEmpty) return '—';
    return options(key).where((e) => e.kode == code).firstOrNull?.label ?? code;
  }
}

class Labels {
  static const List<String> creatableTypes = ['pest', 'irrigation', 'fertilizer', 'weather', 'equipment'];
  static const List<String> statuses = ['Draf', 'Submitted', 'Ditolak', 'Diverifikasi', 'Diarsipkan'];
  static const List<MapEntry<String, String>> crops = [
    MapEntry('padi', 'Padi'),
    MapEntry('jagung', 'Jagung'),
    MapEntry('kedelai', 'Kedelai'),
    MapEntry('ubi_kayu', 'Ubi Kayu'),
    MapEntry('ubi_jalar', 'Ubi Jalar'),
  ];
  static const List<MapEntry<String, String>> optCategories = [
    MapEntry('hama', 'Hama'),
    MapEntry('penyakit', 'Penyakit'),
    MapEntry('gulma', 'Gulma'),
  ];

  static String type(String? code) {
    const types = {
      'pest': 'Hama & Penyakit',
      'irrigation': 'Irigasi',
      'fertilizer': 'Pupuk',
      'harvest': 'Panen',
      'weather': 'Cuaca',
      'equipment': 'Alat & Sarana',
    };
    if (code == null || code.isEmpty) return '—';
    return types[code] ?? code;
  }

  static String status(String code) => code == 'Submitted' ? 'Dikirim' : code;

  static String crop(String? code) {
    if (code == null || code.isEmpty) return '—';
    return crops.where((e) => e.key == code).firstOrNull?.value ?? code;
  }

  static String institution(String? code) {
    if (code == null || code.trim().isEmpty) return '—';
    switch (code) {
      case 'bps':
        return 'BPS';
      case 'dinas_tphp':
        return 'Dinas TPHP';
      default:
        return code;
    }
  }
}

class CropPhases {
  static const List<CropPhase> _kpadi = [
    CropPhase(code: 'persiapan_lahan', label: 'Persiapan Lahan'),
    CropPhase(code: 'vegetatif_1', label: 'Vegetatif 1'),
    CropPhase(code: 'vegetatif_2', label: 'Vegetatif 2'),
    CropPhase(code: 'generatif', label: 'Generatif'),
    CropPhase(code: 'panen', label: 'Panen'),
    CropPhase(code: 'puso', label: 'Puso'),
  ];

  static List<CropPhase> fallback(String commodity) {
    switch (commodity) {
      case 'padi':
      case 'jagung':
        return _kpadi;
      case 'kedelai':
        return const [
          CropPhase(code: 'vegetatif', label: 'Vegetatif (VE–Vn)'),
          CropPhase(code: 'berbunga', label: 'Berbunga (R1–R2)'),
          CropPhase(code: 'pembentukan_polong', label: 'Pembentukan Polong (R3–R4)'),
          CropPhase(code: 'pengisian_biji', label: 'Pengisian Biji (R5–R6)'),
          CropPhase(code: 'panen', label: 'Pemasakan / Panen (R7–R8)'),
        ];
      case 'cabai':
        return const [
          CropPhase(code: 'persemaian', label: 'Persemaian'),
          CropPhase(code: 'vegetatif', label: 'Vegetatif'),
          CropPhase(code: 'berbunga', label: 'Berbunga'),
          CropPhase(code: 'pembentukan_buah', label: 'Pembentukan Buah'),
          CropPhase(code: 'panen', label: 'Panen'),
        ];
      default:
        return const [
          CropPhase(code: 'vegetatif', label: 'Vegetatif'),
          CropPhase(code: 'generatif', label: 'Generatif'),
          CropPhase(code: 'panen', label: 'Panen'),
        ];
    }
  }
}

class ReferenceRepository {
  final ApiClient _api;
  final SharedPreferences _prefs;
  final bool Function()? isOnline;

  static const String _kDistricts = 'ref_districts';
  static const String _kVillagesPrefix = 'ref_villages_';
  static const String _kSlsPrefix = 'ref_sls_';
  static const String _kOpts = 'ref_opts';
  static const String _kCommodities = 'ref_commodities';
  static const String _kPhasesPrefix = 'ref_phases_';
  static const List<String> _phaseCommodities = [
    'padi',
    'jagung',
    'kedelai',
    'ubi_kayu',
    'ubi_jalar',
    'cabai',
  ];

  ReferenceRepository(this._api, this._prefs, {this.isOnline});

  bool get _online => isOnline == null || isOnline!();

  int _countListKey(String key) {
    final raw = _prefs.getString(key);
    if (raw == null || raw.isEmpty) return 0;
    try {
      return (jsonDecode(raw) as List<dynamic>).length;
    } catch (_) {
      return 0;
    }
  }

  int _countPrefixKeys(String prefix) {
    var total = 0;
    for (final key in _prefs.getKeys()) {
      if (key.startsWith(prefix)) {
        total += _countListKey(key);
      }
    }
    return total;
  }

  int get cachedDistrictCount => _countListKey(_kDistricts);
  int get cachedVillageCount => _countPrefixKeys(_kVillagesPrefix);
  int get cachedSlsCount => _countPrefixKeys(_kSlsPrefix);
  int get cachedOptCount => _countListKey(_kOpts);

  Future<List<T>> _fetchList<T>({
    required String cacheKey,
    required Future<List<T>> Function() fetch,
    required T Function(Map<String, dynamic>) fromJson,
  }) async {
    if (!_online) {
      final cached = _prefs.getString(cacheKey);
      if (cached == null) {
        throw ApiException(
          0,
          'Data referensi belum tersedia di perangkat. Sambungkan internet dan unduh data offline di menu Akun.',
        );
      }
      final decoded = jsonDecode(cached) as List<dynamic>;
      return decoded.map((e) => fromJson(Map<String, dynamic>.from(e as Map))).toList();
    }
    try {
      final data = await fetch();
      await _prefs.setString(
        cacheKey,
        jsonEncode(data.map((e) => (e as dynamic).toJson() as Map<String, dynamic>).toList()),
      );
      return data;
    } on ApiException {
      final cached = _prefs.getString(cacheKey);
      if (cached == null) rethrow;
      final decoded = jsonDecode(cached) as List<dynamic>;
      return decoded.map((e) => fromJson(Map<String, dynamic>.from(e as Map))).toList();
    }
  }

  Future<List<District>> districts() => _fetchList(
        cacheKey: _kDistricts,
        fetch: _api.districts,
        fromJson: District.fromJson,
      );

  Future<List<Village>> villages(int districtId) => _fetchList(
        cacheKey: '$_kVillagesPrefix$districtId',
        fetch: () => _api.villages(districtId),
        fromJson: Village.fromJson,
      );

  Future<List<Sls>> sls(int villageId) => _fetchList(
        cacheKey: '$_kSlsPrefix$villageId',
        fetch: () => _api.sls(villageId),
        fromJson: Sls.fromJson,
      );

  Future<List<Opt>> opts() => _fetchList(
        cacheKey: _kOpts,
        fetch: _api.opts,
        fromJson: Opt.fromJson,
      );

  Future<List<Commodity>> commodities() => _fetchList(
        cacheKey: _kCommodities,
        fetch: _api.commodities,
        fromJson: Commodity.fromJson,
      );

  Future<List<CropPhase>> cropPhases(String commodity) async {
    if (!_online) {
      final cached = _prefs.getString('$_kPhasesPrefix$commodity');
      if (cached != null) {
        final decoded = jsonDecode(cached) as List<dynamic>;
        return decoded.map((e) => CropPhase.fromJson(Map<String, dynamic>.from(e as Map))).toList();
      }
      return CropPhases.fallback(commodity);
    }
    try {
      final data = await _api.cropPhases(commodity);
      await _prefs.setString(
        '$_kPhasesPrefix$commodity',
        jsonEncode(data.map((e) => e.toJson()).toList()),
      );
      return data;
    } on ApiException {
      final cached = _prefs.getString('$_kPhasesPrefix$commodity');
      if (cached != null) {
        final decoded = jsonDecode(cached) as List<dynamic>;
        return decoded.map((e) => CropPhase.fromJson(Map<String, dynamic>.from(e as Map))).toList();
      }
      return CropPhases.fallback(commodity);
    }
  }

  Future<void> prefetch() => prefetchOffline();

  Future<void> prefetchOffline({
    int? assignedDistrictId,
    bool includeAllSls = false,
    bool forceRefresh = false,
    void Function(String status)? onProgress,
  }) async {
    if (!_online) return;

    onProgress?.call('Mengunduh katalog OPT & komoditas...');
    await _safe(opts);
    await _safe(commodities);
    for (final commodity in _phaseCommodities) {
      final key = '$_kPhasesPrefix$commodity';
      if (forceRefresh || _prefs.getString(key) == null) {
        await _safe(() => cropPhases(commodity));
      }
    }

    onProgress?.call('Mengunduh daftar kecamatan & desa...');
    await _safe(() async {
      final list = await districts();
      final slsTargets = <int>[];

      for (final district in list) {
        final key = '$_kVillagesPrefix${district.id}';
        List<Village> villageList = const [];
        if (forceRefresh || _prefs.getString(key) == null) {
          await _safe(() async {
            villageList = await villages(district.id);
          });
        } else {
          final cached = _prefs.getString(key);
          if (cached != null) {
            try {
              final decoded = jsonDecode(cached) as List<dynamic>;
              villageList = decoded
                  .map((e) => Village.fromJson(Map<String, dynamic>.from(e as Map)))
                  .toList();
            } catch (_) {
              villageList = const [];
            }
          }
        }

        if (includeAllSls ||
            (assignedDistrictId != null && district.id == assignedDistrictId)) {
          for (final village in villageList) {
            if (forceRefresh || _prefs.getString('$_kSlsPrefix${village.id}') == null) {
              slsTargets.add(village.id);
            }
          }
        }
      }

      if (slsTargets.isNotEmpty) {
        onProgress?.call(
          includeAllSls
              ? 'Mengunduh data SLS (${slsTargets.length} desa)...'
              : 'Mengunduh SLS kecamatan tugas (${slsTargets.length} desa)...',
        );
        const batchSize = 4;
        for (var i = 0; i < slsTargets.length; i += batchSize) {
          if (!_online) break;
          final end = (i + batchSize < slsTargets.length) ? i + batchSize : slsTargets.length;
          final batch = slsTargets.sublist(i, end);
          await Future.wait(batch.map((villageId) => _safe(() => sls(villageId))));
        }
      }
    });
  }

  Future<void> _safe(Future<void> Function() action) async {
    try {
      await action();
    } on ApiException {
      // diabaikan sengaja
    }
  }
}
