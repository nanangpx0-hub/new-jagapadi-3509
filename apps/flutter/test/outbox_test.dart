import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:jagapadi_flutter/core/api_client.dart';
import 'package:jagapadi_flutter/core/models.dart';
import 'package:jagapadi_flutter/core/outbox.dart';
import 'package:shared_preferences/shared_preferences.dart';

OutboxItem _item({
  required String id,
  required int ownerId,
  OutboxStatus status = OutboxStatus.queued,
  List<OutboxPhoto>? photos,
  int createdAt = 1000,
}) {
  return OutboxItem(
    id: id,
    ownerId: ownerId,
    payload: {'report_type': 'pest', 'action': 'submit'},
    photos: photos ?? [OutboxPhoto(id: 'p1', name: 'a.jpg', bytes: Uint8List.fromList([1, 2, 3]))],
    status: status,
    createdAt: createdAt,
  );
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  group('OutboxStore', () {
    test('put and listForOwner isolate items per owner', () async {
      final store = OutboxStore();
      await store.init();

      await store.put(_item(id: 'item-1', ownerId: 10, createdAt: 2));
      await store.put(_item(id: 'item-2', ownerId: 20, createdAt: 1));
      await store.put(_item(id: 'item-3', ownerId: 10, status: OutboxStatus.failed, createdAt: 3));

      expect(store.listForOwner(10).map((e) => e.id).toList(), ['item-1', 'item-3']);
      expect(store.listForOwner(20).map((e) => e.id).toList(), ['item-2']);
      expect(store.queuedCountForOwner(10), 1);
      expect(store.failedCountForOwner(10), 1);
    });

    test('rejects invalid IDs outside [A-Za-z0-9-]+', () async {
      final store = OutboxStore();
      await store.init();

      expect(
        () => store.put(_item(id: 'bad/id with space', ownerId: 1)),
        throwsArgumentError,
      );
    });
  });

  group('OutboxSyncer', () {
    test('401 and 500 keep item queued', () async {
      final store = OutboxStore();
      await store.init();
      await store.put(_item(id: 'id-401', ownerId: 1));
      await store.put(_item(id: 'id-500', ownerId: 1));

      final syncer401 = OutboxSyncer(
        store: store,
        send: (_, _) async => throw ApiException(401, 'Sesi berakhir.'),
      );
      final r401 = await syncer401.sendNow('id-401');
      expect(r401, isA<SendDeferred>());
      expect((r401 as SendDeferred).offline, isTrue);
      expect(store.find('id-401')!.status, OutboxStatus.queued);

      final syncer500 = OutboxSyncer(
        store: store,
        send: (_, _) async => throw ApiException(500, 'Server error.'),
      );
      final r500 = await syncer500.sendNow('id-500');
      expect(r500, isA<SendDeferred>());
      expect((r500 as SendDeferred).offline, isFalse);
      expect(store.find('id-500')!.status, OutboxStatus.queued);
    });

    test('422 marks item failed', () async {
      final store = OutboxStore();
      await store.init();
      await store.put(_item(id: 'id-422', ownerId: 1));

      final syncer = OutboxSyncer(
        store: store,
        send: (_, _) async => throw ApiException(422, 'Data tidak valid.'),
      );
      final result = await syncer.sendNow('id-422');
      expect(result, isA<SendRejected>());
      final updated = store.find('id-422')!;
      expect(updated.status, OutboxStatus.failed);
      expect(updated.lastError, 'Data tidak valid.');
      expect(updated.attempts, 1);
    });

    test('empty photo bytes immediately marks item failed without calling send', () async {
      final store = OutboxStore();
      await store.init();
      await store.put(
        _item(
          id: 'id-empty-photo',
          ownerId: 1,
          photos: [OutboxPhoto(id: 'p0', name: 'empty.jpg', bytes: Uint8List(0))],
        ),
      );

      var called = false;
      final syncer = OutboxSyncer(
        store: store,
        send: (_, _) async {
          called = true;
          return Report(id: 99, reportType: 'pest', status: 'Submitted', districtId: 1);
        },
      );

      final result = await syncer.sendNow('id-empty-photo');
      expect(called, isFalse);
      expect(result, isA<SendRejected>());
      expect(store.find('id-empty-photo')!.status, OutboxStatus.failed);
    });

    test('syncAll discards succeeded items and retry resets failed item', () async {
      final store = OutboxStore();
      await store.init();
      await store.put(_item(id: 'ok-1', ownerId: 1, createdAt: 1));
      await store.put(_item(id: 'fail-1', ownerId: 1, status: OutboxStatus.failed, createdAt: 2));

      final syncer = OutboxSyncer(
        store: store,
        send: (payload, _) async => Report(
          id: 77,
          reportType: 'pest',
          status: 'Submitted',
          districtId: 1,
        ),
      );

      final pending = await syncer.syncAll(ownerId: 1);
      expect(pending, isFalse);
      expect(store.find('ok-1'), isNull);
      expect(store.find('fail-1')!.status, OutboxStatus.failed);

      final retryResult = await syncer.retry('fail-1');
      expect(retryResult, isA<SendSent>());
      expect((retryResult as SendSent).reportId, 77);
      expect(store.find('fail-1'), isNull);
    });

    test('OutboxItem defaults actionType to createReport for legacy JSON and preserves all types', () async {
      final legacy = OutboxItem.fromJson({
        'id': 'legacy-1',
        'ownerId': 1,
        'payload': {'report_type': 'pest'},
        'photos': [],
        'status': 'queued',
        'attempts': 0,
        'created_at': 100,
      });
      expect(legacy.actionType, OutboxActionType.createReport);

      for (final actionType in OutboxActionType.values) {
        final item = OutboxItem(
          id: 'act-${actionType.name}',
          ownerId: 1,
          actionType: actionType,
          payload: const {'report_id': 9},
          createdAt: 100,
        );
        final decoded = OutboxItem.fromJson(item.toJson());
        expect(decoded.actionType, actionType);
      }
    });

    test('syncAll executes non-createReport action types through generic execute callback', () async {
      final store = OutboxStore();
      await store.init();
      await store.put(
        OutboxItem(
          id: 'upd-1',
          ownerId: 1,
          actionType: OutboxActionType.updateReport,
          payload: const {'report_id': 42, 'data': {'notes': 'Revisi'}},
          createdAt: 1,
        ),
      );
      await store.put(
        OutboxItem(
          id: 'ver-1',
          ownerId: 1,
          actionType: OutboxActionType.verifyReport,
          payload: const {'report_id': 42, 'notes': 'OK'},
          createdAt: 2,
        ),
      );
      await store.put(
        OutboxItem(
          id: 'opt-1',
          ownerId: 1,
          actionType: OutboxActionType.createOptProposal,
          payload: const {'name': 'Hama Baru'},
          photos: [OutboxPhoto(name: 'opt.jpg', bytes: Uint8List.fromList([9, 8]))],
          createdAt: 3,
        ),
      );
      await store.put(
        OutboxItem(
          id: 'notif-all',
          ownerId: 1,
          actionType: OutboxActionType.readAllNotifications,
          payload: const {'scope': 'all'},
          createdAt: 4,
        ),
      );

      final executed = <OutboxActionType>[];
      final syncer = OutboxSyncer(
        store: store,
        execute: (item) async {
          executed.add(item.actionType);
          return 42;
        },
      );

      final pending = await syncer.syncAll(ownerId: 1);
      expect(pending, isFalse);
      expect(executed, [
        OutboxActionType.updateReport,
        OutboxActionType.verifyReport,
        OutboxActionType.createOptProposal,
        OutboxActionType.readAllNotifications,
      ]);
      expect(store.items, isEmpty);
    });
  });
}
