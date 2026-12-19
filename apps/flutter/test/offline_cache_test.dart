import 'package:flutter_test/flutter_test.dart';
import 'package:jagapadi_flutter/core/models.dart';
import 'package:jagapadi_flutter/core/offline_cache.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  late OfflineCache cache;

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
    final prefs = await SharedPreferences.getInstance();
    cache = OfflineCache(prefs);
  });

  group('OfflineCache', () {
    test('saves and restores metrics per owner', () async {
      await cache.saveMetrics(
        1,
        ReportMetrics(total: 10, submitted: 3, diverifikasi: 5, ditolak: 1, draf: 1),
      );
      await cache.saveMetrics(
        2,
        ReportMetrics(total: 2, submitted: 1, diverifikasi: 1, ditolak: 0, draf: 0),
      );

      expect(cache.getMetrics(1)?.total, 10);
      expect(cache.getMetrics(1)?.diverifikasi, 5);
      expect(cache.getMetrics(2)?.total, 2);
      expect(cache.getMetrics(99), isNull);
    });

    test('merges, sorts, and filters cached reports accurately', () async {
      final reports = [
        Report(
          id: 1,
          userId: 10,
          reportType: 'pest',
          status: 'Draf',
          reportDate: '2026-12-01',
          districtId: 1,
          institution: 'bps',
        ),
        Report(
          id: 2,
          userId: 10,
          reportType: 'irrigation',
          status: 'Diverifikasi',
          reportDate: '2026-12-03',
          districtId: 1,
          institution: 'bps',
        ),
        Report(
          id: 3,
          userId: 20,
          reportType: 'pest',
          status: 'Submitted',
          reportDate: '2026-12-02',
          districtId: 2,
          institution: 'dinas_tphp',
        ),
      ];

      await cache.saveReports(10, reports);

      expect(cache.getReports(10).map((e) => e.id).toList(), [2, 3, 1]);
      expect(cache.cachedReportCount(10), 3);
      expect(cache.cachedReportCount(99), 0);

      expect(
        cache.filterReports(10, mine: true).map((e) => e.id).toList(),
        [2, 1],
      );
      expect(
        cache.filterReports(10, status: 'Submitted').map((e) => e.id).toList(),
        [3],
      );
      expect(
        cache.filterReports(10, institution: 'dinas_tphp').map((e) => e.id).toList(),
        [3],
      );
      expect(
        cache.filterReports(10, type: 'pest', mine: true).map((e) => e.id).toList(),
        [1],
      );
      expect(
        cache.filterReports(10, verifiedOnly: true).map((e) => e.id).toList(),
        [2],
      );
    });

    test('supports report detail fallback, local status updates, followups, and removal', () async {
      final report = Report(
        id: 50,
        userId: 7,
        reportType: 'pest',
        status: 'Submitted',
        districtId: 1,
        reportNumber: 'RPT-050',
      );
      await cache.saveReports(7, [report]);
      await cache.saveMapReports(7, [report]);

      // Fallback from list when dedicated detail key is absent.
      expect(cache.getReportDetail(7, 50)?.reportNumber, 'RPT-050');

      await cache.updateReportStatusLocally(7, 50, 'Diverifikasi', verificationNotes: 'Valid');
      expect(cache.getReportDetail(7, 50)?.status, 'Diverifikasi');
      expect(cache.getReportDetail(7, 50)?.verificationNotes, 'Valid');

      await cache.appendFollowupLocally(
        7,
        50,
        Followup(
          id: -1,
          actionDate: '2026-12-05',
          controlMethod: 'Penyemprotan',
          outcomeStatus: 'Terkendali',
        ),
      );
      expect(cache.getReportDetail(7, 50)?.followups.length, 1);

      await cache.removeReport(7, 50);
      expect(cache.getReportDetail(7, 50), isNull);
      expect(cache.getMapReports(7), isEmpty);
    });

    test('caches proposals and updates notifications read state locally', () async {
      await cache.saveOptProposals(
        5,
        [OptProposal(id: 1, name: 'Wereng Coklat', status: 'Pending')],
      );
      expect(cache.getOptProposals(5).single.name, 'Wereng Coklat');

      await cache.saveNotifications(
        5,
        NotificationList(
          unreadCount: 2,
          data: [
            AppNotification(id: 1, title: 'Info 1'),
            AppNotification(id: 2, title: 'Info 2'),
          ],
        ),
      );

      await cache.markNotificationReadLocally(5, 1);
      final afterOne = cache.getNotifications(5)!;
      expect(afterOne.unreadCount, 1);
      expect(afterOne.data.first.readAt, isNotNull);

      await cache.markAllNotificationsReadLocally(5);
      final afterAll = cache.getNotifications(5)!;
      expect(afterAll.unreadCount, 0);
      expect(afterAll.data.every((n) => n.readAt != null), isTrue);
    });

    test('saves and restores last sync timestamp per owner', () async {
      final at = DateTime.utc(2026, 12, 19, 14, 30);
      await cache.setLastSyncAt(3, at);
      expect(cache.getLastSyncAt(3), at);
      expect(cache.getLastSyncAt(4), isNull);
    });
  });
}
