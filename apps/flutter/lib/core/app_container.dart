import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';

import 'api_client.dart';
import 'models.dart';
import 'offline_cache.dart';
import 'outbox.dart';
import 'reference.dart';
import 'session_store.dart';

class _OnlineFlag {
  bool value;
  _OnlineFlag(this.value);
}

class AppContainer extends ChangeNotifier {
  final SessionStore session;
  final ApiClient api;
  final ReferenceRepository reference;
  final OfflineCache cache;
  final OutboxStore outbox;
  final OutboxSyncer syncer;
  final Kamus kamus;

  final _OnlineFlag _onlineFlag;
  bool get isOnline => _onlineFlag.value;

  bool _isSyncingOffline = false;
  bool get isSyncingOffline => _isSyncingOffline;

  String? _syncStatusMessage;
  String? get syncStatusMessage => _syncStatusMessage;

  DateTime? get lastOfflineSyncAt {
    final user = session.user;
    if (user == null) return null;
    return cache.getLastSyncAt(user.id);
  }

  StreamSubscription<List<ConnectivityResult>>? _connectivitySubscription;

  AppContainer._internal({
    required this.session,
    required this.api,
    required this.reference,
    required this.cache,
    required this.outbox,
    required this.syncer,
    required this.kamus,
    required this._onlineFlag,
    bool initConnectivity = true,
  }) {
    session.addListener(notifyListeners);
    outbox.addListener(notifyListeners);
    if (initConnectivity) {
      _initConnectivity();
    }
  }

  static Future<AppContainer> create({
    FlutterSecureStorage? secureStorage,
    SharedPreferences? sessionPrefs,
    SharedPreferences? referencePrefs,
    http.Client? httpClient,
    Kamus? kamus,
    bool initConnectivity = true,
    bool initialOnline = true,
  }) async {
    final sessionPrefsInstance = sessionPrefs ?? await SharedPreferences.getInstance();
    final referencePrefsInstance = referencePrefs ?? await SharedPreferences.getInstance();
    final loadedKamus = kamus ?? await Kamus.load();

    final session = SessionStore(secureStorage: secureStorage, prefs: sessionPrefsInstance);
    await session.init();

    final onlineFlag = _OnlineFlag(initialOnline);

    final api = ApiClient(
      baseUrl: () => session.baseUrl,
      token: () => session.token,
      onUnauthorized: (tokenUsed) => session.expire(tokenUsed),
      client: httpClient,
    );

    final reference = ReferenceRepository(
      api,
      referencePrefsInstance,
      isOnline: () => onlineFlag.value,
    );
    final cache = OfflineCache(referencePrefsInstance);
    final outbox = OutboxStore(prefs: referencePrefsInstance);
    await outbox.init();

    final syncer = OutboxSyncer(
      store: outbox,
      execute: (item) => _executeOutboxItem(api, cache, item),
    );

    return AppContainer._internal(
      session: session,
      api: api,
      reference: reference,
      cache: cache,
      outbox: outbox,
      syncer: syncer,
      kamus: loadedKamus,
      onlineFlag: onlineFlag,
      initConnectivity: initConnectivity,
    );
  }

  @visibleForTesting
  void setOnlineForTest(bool online) {
    _onlineFlag.value = online;
    notifyListeners();
  }

  static Future<int> _executeOutboxItem(
    ApiClient api,
    OfflineCache cache,
    OutboxItem item,
  ) async {
    switch (item.actionType) {
      case OutboxActionType.createReport:
        final report = await api.createReport(item.payload, item.photos);
        if (item.payload['action'] == 'submit' && report.status == 'Draf') {
          await api.submitReport(report.id);
          await cache.upsertReport(item.ownerId, report.copyWith(status: 'Submitted'));
        } else {
          await cache.upsertReport(item.ownerId, report);
        }
        return report.id;

      case OutboxActionType.updateReport:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        if (reportId <= 0) {
          throw ApiException(422, 'ID laporan tidak valid pada antrian pembaruan.');
        }
        final rawData = item.payload['data'];
        if (rawData is Map) {
          await api.updateReport(reportId, Map<String, dynamic>.from(rawData));
        }
        final deletedIds = (item.payload['deleted_photo_ids'] as List<dynamic>?)
                ?.map((e) => flexInt(e))
                .whereType<int>()
                .toList() ??
            const <int>[];
        for (final photoId in deletedIds) {
          await api.deleteReportPhoto(reportId, photoId);
        }
        for (final photo in item.photos) {
          await api.uploadReportPhoto(reportId, photo);
        }
        if (item.payload['submit'] == true) {
          await api.submitReport(reportId);
        }
        try {
          final refreshed = await api.report(reportId);
          await cache.upsertReport(item.ownerId, refreshed);
        } on ApiException {
          // Pembaruan server sudah sukses; refresh detail bersifat best-effort.
        }
        return reportId;

      case OutboxActionType.submitReport:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        await api.submitReport(reportId);
        await cache.updateReportStatusLocally(item.ownerId, reportId, 'Submitted');
        return reportId;

      case OutboxActionType.deleteReport:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        await api.deleteReport(reportId);
        await cache.removeReport(item.ownerId, reportId);
        return reportId;

      case OutboxActionType.verifyReport:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        final notes = item.payload['notes'] as String? ?? '';
        await api.verifyReport(reportId, notes);
        await cache.updateReportStatusLocally(
          item.ownerId,
          reportId,
          'Diverifikasi',
          verificationNotes: notes.isEmpty ? null : notes,
        );
        return reportId;

      case OutboxActionType.rejectReport:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        final reason = item.payload['reason'] as String? ?? '';
        await api.rejectReport(reportId, reason);
        await cache.updateReportStatusLocally(
          item.ownerId,
          reportId,
          'Ditolak',
          verificationNotes: reason,
        );
        return reportId;

      case OutboxActionType.addFollowup:
        final reportId = flexInt(item.payload['report_id']) ?? 0;
        final rawData = item.payload['data'];
        if (rawData is! Map) {
          throw ApiException(422, 'Data tindak lanjut tidak valid.');
        }
        await api.addFollowup(reportId, Map<String, dynamic>.from(rawData));
        return reportId;

      case OutboxActionType.createOptProposal:
        if (item.photos.isEmpty) {
          throw ApiException(422, 'Foto usulan OPT wajib dilampirkan.');
        }
        final rawData = item.payload['data'];
        final fields = <String, String>{};
        if (rawData is Map) {
          rawData.forEach((k, v) {
            if (v != null) fields[k.toString()] = v.toString();
          });
        }
        final created = await api.createOptProposal(fields, item.photos.first);
        return created.id;

      case OutboxActionType.readNotification:
        final notificationId = flexInt(item.payload['notification_id']) ?? 0;
        await api.readNotification(notificationId);
        return notificationId;

      case OutboxActionType.readAllNotifications:
        await api.readAllNotifications();
        return 0;
    }
  }

  Future<OutboxItem> enqueueAction({
    required OutboxActionType actionType,
    required Map<String, dynamic> payload,
    List<OutboxPhoto> photos = const [],
    String? id,
    String? lastError,
  }) async {
    final user = session.user;
    if (user == null) {
      throw ApiException(401, 'Sesi berakhir. Silakan masuk kembali.');
    }
    final item = OutboxItem(
      id: id ?? const Uuid().v4(),
      ownerId: user.id,
      actionType: actionType,
      payload: payload,
      photos: photos,
      status: OutboxStatus.queued,
      lastError: lastError,
      createdAt: DateTime.now().millisecondsSinceEpoch,
    );
    await outbox.put(item);
    return item;
  }

  Future<User> signIn(String email, String password) async {
    if (!isOnline) {
      throw ApiException(
        0,
        'Login memerlukan koneksi internet. Sambungkan internet untuk masuk; setelah masuk aplikasi dapat digunakan secara offline.',
      );
    }
    final response = await api.login(email.trim(), password);
    if (!response.user.roles.contains('petugas')) {
      try {
        await api.logout(response.token);
      } on ApiException {
        // Token sendiri tidak disimpan di perangkat.
      }
      throw ApiException(403, 'Aplikasi ini khusus petugas lapangan. Peran lain silakan memakai versi web.');
    }
    if (response.user.themePreference != null && response.user.themePreference!.isNotEmpty) {
      await session.setTheme(response.user.themePreference!);
    }
    await session.save(response.token, response.user);
    unawaited(syncAllOfflineData());
    return response.user;
  }

  Future<void> signOut() async {
    try {
      await api.logout();
    } on ApiException {
      // Offline atau token sudah berakhir; sesi lokal tetap dibersihkan.
    }
    await session.clear();
  }

  Future<bool> syncPending() async {
    final user = session.user;
    if (!isOnline || user == null) return false;
    return syncer.syncAll(ownerId: user.id);
  }

  Future<bool> syncAllOfflineData({
    bool includeAllSls = false,
    bool forceReferenceRefresh = false,
  }) async {
    final user = session.user;
    if (!isOnline || user == null || _isSyncingOffline) return false;

    _isSyncingOffline = true;
    _syncStatusMessage = 'Mengirim antrian pending...';
    notifyListeners();

    try {
      // 1. Kirim antrian terlebih dahulu agar perubahan lokal masuk ke server.
      await syncer.syncAll(ownerId: user.id);

      // 2. Unduh referensi wilayah (kecamatan, desa, SLS), OPT, komoditas, fase tanam.
      await reference.prefetchOffline(
        assignedDistrictId: user.assignedDistrictId,
        includeAllSls: includeAllSls,
        forceRefresh: forceReferenceRefresh,
        onProgress: (message) {
          _syncStatusMessage = message;
          notifyListeners();
        },
      );

      // 3. Unduh metrik dan daftar laporan.
      _syncStatusMessage = 'Mengunduh ringkasan & daftar laporan...';
      notifyListeners();
      try {
        final metrics = await api.metrics(mine: true);
        await cache.saveMetrics(user.id, metrics);
      } on ApiException {
        // Lanjutkan langkah berikutnya meski satu endpoint gagal.
      }

      final collectedReports = <Report>[];
      for (var page = 1; page <= 2; page++) {
        try {
          final res = await api.reports(mine: true, page: page, perPage: 50);
          collectedReports.addAll(res.data);
          if (res.data.isEmpty || page >= res.meta.lastPage) break;
        } on ApiException {
          break;
        }
      }
      if (user.canSeeCrossUserReports) {
        try {
          final res = await api.reports(mine: false, page: 1, perPage: 50);
          collectedReports.addAll(res.data);
        } on ApiException {
          // Abaikan bila gagal.
        }
      }
      if (collectedReports.isNotEmpty) {
        await cache.saveReports(user.id, collectedReports);
        final detailTargets = collectedReports
            .where((r) => r.status == 'Draf' || r.status == 'Ditolak' || r.status == 'Submitted')
            .take(15)
            .toList();
        if (detailTargets.isNotEmpty) {
          _syncStatusMessage = 'Menyimpan detail ${detailTargets.length} laporan...';
          notifyListeners();
          for (final target in detailTargets) {
            if (!isOnline) break;
            try {
              final detail = await api.report(target.id);
              await cache.saveReportDetail(user.id, detail);
            } on ApiException {
              // Abaikan laporan yang gagal dimuat detailnya.
            }
          }
        }
      }

      // 4. Unduh titik peta laporan terverifikasi.
      _syncStatusMessage = 'Mengunduh titik peta laporan...';
      notifyListeners();
      final mapReports = <Report>[];
      for (var page = 1; page <= 2; page++) {
        try {
          final res = await api.reports(
            verifiedOnly: true,
            mine: !user.canSeeCrossUserReports,
            page: page,
            perPage: 100,
          );
          mapReports.addAll(res.data);
          if (res.data.isEmpty || page >= res.meta.lastPage) break;
        } on ApiException {
          break;
        }
      }
      if (mapReports.isNotEmpty) {
        await cache.saveMapReports(user.id, mapReports);
      }

      // 5. Unduh usulan OPT & notifikasi.
      _syncStatusMessage = 'Mengunduh usulan OPT & notifikasi...';
      notifyListeners();
      try {
        final proposals = await api.optProposals();
        await cache.saveOptProposals(user.id, proposals);
      } on ApiException {
        // Abaikan bila gagal.
      }
      try {
        final notifications = await api.notifications();
        await cache.saveNotifications(user.id, notifications);
      } on ApiException {
        // Abaikan bila gagal.
      }

      await cache.setLastSyncAt(user.id, DateTime.now());
      return true;
    } finally {
      _isSyncingOffline = false;
      _syncStatusMessage = null;
      notifyListeners();
    }
  }

  void _initConnectivity() async {
    try {
      _onlineFlag.value = await _isConnected();
      notifyListeners();
      _connectivitySubscription = Connectivity().onConnectivityChanged.listen((results) {
        final online = _connected(results);
        if (online != _onlineFlag.value) {
          _onlineFlag.value = online;
          notifyListeners();
          if (online && session.user != null) {
            unawaited(syncAllOfflineData());
          }
        }
      });
    } catch (_) {
      // Biarkan default online bila plugin konektivitas tidak tersedia (mis. lingkungan test).
    }
  }

  static bool _connected(List<ConnectivityResult> results) {
    return results.isNotEmpty && !results.every((e) => e == ConnectivityResult.none);
  }

  Future<bool> _isConnected() async {
    final results = await Connectivity().checkConnectivity();
    return _connected(results);
  }

  @override
  void dispose() {
    session.removeListener(notifyListeners);
    outbox.removeListener(notifyListeners);
    _connectivitySubscription?.cancel();
    api.close();
    super.dispose();
  }
}

class AppScope extends InheritedNotifier<AppContainer> {
  const AppScope({
    super.key,
    required AppContainer container,
    required super.child,
  }) : super(notifier: container);

  static AppContainer of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'AppScope tidak ditemukan di widget tree.');
    return scope!.notifier!;
  }
}

class AppRoutes {
  const AppRoutes._();

  static const String login = '/login';
  static const String home = '/';
  static const String reports = '/reports';
  static const String reportDetail = '/reports/:id';
  static const String form = '/form';
  static const String outbox = '/outbox';
  static const String account = '/account';
  static const String opts = '/opts';
  static const String optDetail = '/opts/:id';
  static const String proposals = '/proposals';
  static const String map = '/map';
  static const String verification = '/verification';
  static const String notifications = '/notifications';
  static const String changePassword = '/change-password';

  static String reportPath(int id) => '/reports/$id';
  static String optPath(int id) => '/opts/$id';

  static String formPath({int? reportId, String? outboxId}) {
    final params = <String, String>{};
    if (reportId != null && reportId > 0) params['reportId'] = '$reportId';
    if (outboxId != null && outboxId.isNotEmpty) params['outboxId'] = outboxId;
    if (params.isEmpty) return form;
    return Uri(path: form, queryParameters: params).toString();
  }
}
