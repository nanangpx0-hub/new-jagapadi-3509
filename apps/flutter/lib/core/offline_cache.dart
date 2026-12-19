import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import 'models.dart';

class OfflineCache {
  static const int _maxReports = 500;
  static const String _kMetricsPrefix = 'offline_metrics_';
  static const String _kReportsPrefix = 'offline_reports_';
  static const String _kReportDetailPrefix = 'offline_report_detail_';
  static const String _kMapReportsPrefix = 'offline_map_reports_';
  static const String _kOptProposalsPrefix = 'offline_opt_proposals_';
  static const String _kNotificationsPrefix = 'offline_notifications_';
  static const String _kLastSyncPrefix = 'offline_last_sync_';

  final SharedPreferences _prefs;

  OfflineCache(this._prefs);

  String _metricsKey(int ownerId) => '$_kMetricsPrefix$ownerId';
  String _reportsKey(int ownerId) => '$_kReportsPrefix$ownerId';
  String _reportDetailKey(int ownerId, int reportId) =>
      '$_kReportDetailPrefix${ownerId}_$reportId';
  String _mapReportsKey(int ownerId) => '$_kMapReportsPrefix$ownerId';
  String _optProposalsKey(int ownerId) => '$_kOptProposalsPrefix$ownerId';
  String _notificationsKey(int ownerId) => '$_kNotificationsPrefix$ownerId';
  String _lastSyncKey(int ownerId) => '$_kLastSyncPrefix$ownerId';

  Future<void> saveMetrics(int ownerId, ReportMetrics metrics) async {
    await _prefs.setString(_metricsKey(ownerId), jsonEncode(metrics.toJson()));
  }

  ReportMetrics? getMetrics(int ownerId) {
    final raw = _prefs.getString(_metricsKey(ownerId));
    if (raw == null || raw.isEmpty) return null;
    try {
      return ReportMetrics.fromJson(
        Map<String, dynamic>.from(jsonDecode(raw) as Map),
      );
    } catch (_) {
      return null;
    }
  }

  Future<void> saveReports(
    int ownerId,
    List<Report> reports, {
    bool replace = false,
  }) async {
    final map = <int, Report>{};
    if (!replace) {
      for (final existing in getReports(ownerId)) {
        map[existing.id] = existing;
      }
    }
    for (final report in reports) {
      map[report.id] = report;
    }
    final merged = map.values.toList()..sort(_compareReportsDesc);
    final capped = merged.length > _maxReports
        ? merged.sublist(0, _maxReports)
        : merged;
    await _prefs.setString(
      _reportsKey(ownerId),
      jsonEncode(capped.map((e) => e.toJson()).toList()),
    );
  }

  List<Report> getReports(int ownerId) {
    final raw = _prefs.getString(_reportsKey(ownerId));
    if (raw == null || raw.isEmpty) return const [];
    try {
      final decoded = jsonDecode(raw) as List<dynamic>;
      return decoded
          .map((e) => Report.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList();
    } catch (_) {
      return const [];
    }
  }

  List<Report> filterReports(
    int ownerId, {
    String? status,
    String? type,
    String? institution,
    bool mine = false,
    bool verifiedOnly = false,
  }) {
    final items = getReports(ownerId);
    return items.where((r) {
      if (mine && r.userId != ownerId) return false;
      if (verifiedOnly &&
          r.status != 'Diverifikasi' &&
          r.status != 'Diarsipkan') {
        return false;
      }
      if (status != null && status.isNotEmpty && r.status != status) {
        return false;
      }
      if (type != null && type.isNotEmpty && r.reportType != type) {
        return false;
      }
      if (institution != null &&
          institution.isNotEmpty &&
          r.institution != institution) {
        return false;
      }
      return true;
    }).toList();
  }

  Future<void> saveReportDetail(int ownerId, Report report) async {
    await _prefs.setString(
      _reportDetailKey(ownerId, report.id),
      jsonEncode(report.toJson()),
    );
  }

  Report? getReportDetail(int ownerId, int reportId) {
    final raw = _prefs.getString(_reportDetailKey(ownerId, reportId));
    if (raw != null && raw.isNotEmpty) {
      try {
        return Report.fromJson(
          Map<String, dynamic>.from(jsonDecode(raw) as Map),
        );
      } catch (_) {
        // Fallback ke daftar laporan di cache.
      }
    }
    return getReports(ownerId).where((r) => r.id == reportId).firstOrNull;
  }

  Future<void> upsertReport(int ownerId, Report report) async {
    await saveReportDetail(ownerId, report);
    await saveReports(ownerId, [report]);
  }

  Future<void> removeReport(int ownerId, int reportId) async {
    await _prefs.remove(_reportDetailKey(ownerId, reportId));
    final reports = getReports(ownerId).where((r) => r.id != reportId).toList();
    await _prefs.setString(
      _reportsKey(ownerId),
      jsonEncode(reports.map((e) => e.toJson()).toList()),
    );
    final mapReports =
        getMapReports(ownerId).where((r) => r.id != reportId).toList();
    await saveMapReports(ownerId, mapReports);
  }

  Future<void> updateReportStatusLocally(
    int ownerId,
    int reportId,
    String newStatus, {
    String? verificationNotes,
  }) async {
    final detail = getReportDetail(ownerId, reportId);
    if (detail != null) {
      final updated = detail.copyWith(
        status: newStatus,
        verificationNotes: verificationNotes ?? detail.verificationNotes,
      );
      await saveReportDetail(ownerId, updated);
      await saveReports(ownerId, [updated]);
    }
  }

  Future<void> appendFollowupLocally(
    int ownerId,
    int reportId,
    Followup followup,
  ) async {
    final detail = getReportDetail(ownerId, reportId);
    if (detail != null) {
      final updated = detail.copyWith(
        followups: [...detail.followups, followup],
      );
      await saveReportDetail(ownerId, updated);
      await saveReports(ownerId, [updated]);
    }
  }

  Future<void> saveMapReports(int ownerId, List<Report> reports) async {
    await _prefs.setString(
      _mapReportsKey(ownerId),
      jsonEncode(reports.map((e) => e.toJson()).toList()),
    );
  }

  List<Report> getMapReports(int ownerId) {
    final raw = _prefs.getString(_mapReportsKey(ownerId));
    if (raw == null || raw.isEmpty) return const [];
    try {
      final decoded = jsonDecode(raw) as List<dynamic>;
      return decoded
          .map((e) => Report.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList();
    } catch (_) {
      return const [];
    }
  }

  Future<void> saveOptProposals(
    int ownerId,
    List<OptProposal> proposals,
  ) async {
    await _prefs.setString(
      _optProposalsKey(ownerId),
      jsonEncode(proposals.map((e) => e.toJson()).toList()),
    );
  }

  List<OptProposal> getOptProposals(int ownerId) {
    final raw = _prefs.getString(_optProposalsKey(ownerId));
    if (raw == null || raw.isEmpty) return const [];
    try {
      final decoded = jsonDecode(raw) as List<dynamic>;
      return decoded
          .map((e) => OptProposal.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList();
    } catch (_) {
      return const [];
    }
  }

  Future<void> saveNotifications(int ownerId, NotificationList list) async {
    await _prefs.setString(
      _notificationsKey(ownerId),
      jsonEncode(list.toJson()),
    );
  }

  NotificationList? getNotifications(int ownerId) {
    final raw = _prefs.getString(_notificationsKey(ownerId));
    if (raw == null || raw.isEmpty) return null;
    try {
      return NotificationList.fromJson(
        Map<String, dynamic>.from(jsonDecode(raw) as Map),
      );
    } catch (_) {
      return null;
    }
  }

  Future<void> markNotificationReadLocally(int ownerId, int id) async {
    final current = getNotifications(ownerId);
    if (current == null) return;
    final now = DateTime.now().toIso8601String();
    var unread = 0;
    final updated = current.data.map((item) {
      final next = item.id == id && (item.readAt == null || item.readAt!.isEmpty)
          ? item.copyWith(readAt: now)
          : item;
      if (next.readAt == null || next.readAt!.isEmpty) unread++;
      return next;
    }).toList();
    await saveNotifications(
      ownerId,
      NotificationList(data: updated, unreadCount: unread),
    );
  }

  Future<void> markAllNotificationsReadLocally(int ownerId) async {
    final current = getNotifications(ownerId);
    if (current == null) return;
    final now = DateTime.now().toIso8601String();
    final updated = current.data
        .map((item) => item.readAt == null || item.readAt!.isEmpty
            ? item.copyWith(readAt: now)
            : item)
        .toList();
    await saveNotifications(
      ownerId,
      NotificationList(data: updated, unreadCount: 0),
    );
  }

  Future<void> setLastSyncAt(int ownerId, DateTime at) async {
    await _prefs.setString(_lastSyncKey(ownerId), at.toIso8601String());
  }

  DateTime? getLastSyncAt(int ownerId) {
    final raw = _prefs.getString(_lastSyncKey(ownerId));
    if (raw == null || raw.isEmpty) return null;
    return DateTime.tryParse(raw);
  }

  int cachedReportCount(int ownerId) => getReports(ownerId).length;

  int cachedProposalCount(int ownerId) => getOptProposals(ownerId).length;

  static int _compareReportsDesc(Report a, Report b) {
    final dateA = a.reportDate ?? '';
    final dateB = b.reportDate ?? '';
    final byDate = dateB.compareTo(dateA);
    if (byDate != 0) return byDate;
    return b.id.compareTo(a.id);
  }
}
