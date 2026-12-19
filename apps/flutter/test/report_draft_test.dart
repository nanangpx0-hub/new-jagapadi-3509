import 'package:flutter_test/flutter_test.dart';
import 'package:jagapadi_flutter/core/report_draft.dart';

String _isoDate(DateTime date) =>
    '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

void main() {
  final today = DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day);
  final todayStr = _isoDate(today);

  group('ReportDraft.validate', () {
    test('new draft with 0 photos is valid', () {
      final draft = ReportDraft(
        reportType: 'pest',
        reportDate: todayStr,
        districtId: 1,
      );

      final errors = draft.validate(submit: false, photoCount: 0);
      expect(errors, isEmpty);
    });

    test('submit with 0 photos is rejected', () {
      final draft = ReportDraft(
        reportType: 'fertilizer',
        reportDate: todayStr,
        districtId: 1,
        detail: {'fertilizer_type': 'urea'},
      );

      final errors = draft.validate(submit: true, photoCount: 0);
      expect(errors['photos'], isNotNull);
    });

    test('rejects more than maxPhotos (5)', () {
      final draft = ReportDraft(
        reportType: 'fertilizer',
        reportDate: todayStr,
        districtId: 1,
        detail: {'fertilizer_type': 'urea'},
      );

      final errors = draft.validate(submit: false, photoCount: 6);
      expect(errors['photos'], contains('5'));

      final combinedErrors = draft.validate(
        submit: false,
        photoCount: 3,
        serverPhotoCount: 3,
      );
      expect(combinedErrors['photos'], contains('5'));
    });

    test('enforces 45-day event_date limit', () {
      final okDate = _isoDate(today.subtract(const Duration(days: 45)));
      final tooOldDate = _isoDate(today.subtract(const Duration(days: 46)));
      final futureDate = _isoDate(today.add(const Duration(days: 1)));

      final okDraft = ReportDraft(
        reportType: 'pest',
        reportDate: todayStr,
        eventDate: okDate,
        districtId: 1,
      );
      expect(okDraft.validate(submit: false, photoCount: 0), isEmpty);

      final oldDraft = ReportDraft(
        reportType: 'pest',
        reportDate: todayStr,
        eventDate: tooOldDate,
        districtId: 1,
      );
      expect(oldDraft.validate(submit: false, photoCount: 0)['event_date'], isNotNull);

      final futureDraft = ReportDraft(
        reportType: 'pest',
        reportDate: todayStr,
        eventDate: futureDate,
        districtId: 1,
      );
      expect(futureDraft.validate(submit: false, photoCount: 0)['event_date'], isNotNull);
    });
  });

  group('ReportDraft.parseNumber & toPayload', () {
    test('parseNumber accepts comma and dot decimal separators', () {
      expect(ReportDraft.parseNumber('12,5'), 12.5);
      expect(ReportDraft.parseNumber('12.5'), 12.5);
      expect(ReportDraft.parseNumber('  3,25  '), 3.25);
      expect(ReportDraft.parseNumber(''), isNull);
      expect(ReportDraft.parseNumber('abc'), isNull);
    });

    test('toPayload builds typed detail map and action/client_uuid', () {
      final draft = ReportDraft(
        clientUuid: 'uuid-test-1',
        reportType: 'pest',
        reportDate: todayStr,
        districtId: 7,
        latitude: '-8,1724',
        longitude: '113.7007',
        notes: '  Catatan  ',
        detail: {
          'opt_id': '3',
          'crop_type': 'padi',
          'crop_age_days': '45',
          'intensity_level': 'ringan',
          'affected_area_ha': '2,5',
        },
      );

      final payload = draft.toPayload(submit: true);
      expect(payload['client_uuid'], 'uuid-test-1');
      expect(payload['action'], 'submit');
      expect(payload['district_id'], 7);
      expect(payload['latitude'], -8.1724);
      expect(payload['longitude'], 113.7007);
      expect(payload['notes'], 'Catatan');
      expect(payload['commodity'], 'padi');

      final detail = payload['pest_detail'] as Map<String, dynamic>;
      expect(detail['opt_id'], '3');
      expect(detail['crop_age_days'], 45);
      expect(detail['affected_area_ha'], 2.5);
      expect(detail['intensity_level'], 'ringan');
    });
  });
}
