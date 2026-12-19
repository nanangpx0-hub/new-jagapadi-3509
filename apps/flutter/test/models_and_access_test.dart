import 'package:flutter_test/flutter_test.dart';
import 'package:jagapadi_flutter/core/models.dart';
import 'package:jagapadi_flutter/core/reference.dart';

void main() {
  group('User.fromJson & institution', () {
    test('defaults institution to bps when omitted', () {
      final user = User.fromJson({
        'id': 1,
        'name': 'Budi',
        'email': 'budi@example.com',
        'roles': ['petugas'],
        'permissions': <String>[],
      });

      expect(user.institution, 'bps');
    });

    test('reads dinas_tphp institution correctly', () {
      final user = User.fromJson({
        'id': 2,
        'name': 'Siti',
        'email': 'siti@example.com',
        'roles': ['petugas', 'viewer'],
        'permissions': <String>[],
        'institution': 'dinas_tphp',
      });

      expect(user.institution, 'dinas_tphp');
      expect(user.isOfficerAndViewer, isTrue);
      expect(user.canSeeCrossUserReports, isTrue);
    });
  });

  group('User access helpers', () {
    test('isOfficerAndViewer requires petugas + viewer and excludes viewAllRoles', () {
      final valid = User(id: 1, name: 'A', email: 'a@x.id', roles: ['petugas', 'viewer']);
      expect(valid.isOfficerAndViewer, isTrue);

      final onlyOfficer = User(id: 2, name: 'B', email: 'b@x.id', roles: ['petugas']);
      expect(onlyOfficer.isOfficerAndViewer, isFalse);

      for (final excluded in ['operator', 'admin', 'superadmin', 'statistisi']) {
        final user = User(
          id: 3,
          name: 'C',
          email: 'c@x.id',
          roles: ['petugas', 'viewer', excluded],
        );
        expect(user.isOfficerAndViewer, isFalse, reason: 'should exclude $excluded');
      }
    });

    test('canVerify and canSeeCrossUserReports', () {
      final verifier = User(
        id: 10,
        name: 'Verifikator',
        email: 'v@x.id',
        roles: ['petugas'],
        permissions: ['reports.verify'],
      );
      expect(verifier.canVerify, isTrue);
      expect(verifier.canSeeCrossUserReports, isTrue);

      final plainOfficer = User(
        id: 11,
        name: 'Petugas',
        email: 'p@x.id',
        roles: ['petugas'],
        permissions: const [],
      );
      expect(plainOfficer.canVerify, isFalse);
      expect(plainOfficer.canSeeCrossUserReports, isFalse);
    });
  });

  group('Report.canBeVerifiedBy', () {
    test('allows verifier on submitted report owned by another user', () {
      final verifier = User(
        id: 10,
        name: 'V',
        email: 'v@x.id',
        roles: ['petugas'],
        permissions: ['reports.verify'],
      );
      final report = Report(
        id: 1,
        userId: 99,
        reportType: 'pest',
        status: 'Submitted',
        districtId: 1,
      );

      expect(report.canBeVerifiedBy(verifier), isTrue);
    });

    test('denies self verification, non-verifier, and non-submitted reports', () {
      final verifier = User(
        id: 10,
        name: 'V',
        email: 'v@x.id',
        roles: ['petugas'],
        permissions: ['reports.verify'],
      );
      final nonVerifier = User(
        id: 20,
        name: 'N',
        email: 'n@x.id',
        roles: ['petugas'],
      );

      final ownSubmitted = Report(
        id: 1,
        userId: 10,
        reportType: 'pest',
        status: 'Submitted',
        districtId: 1,
      );
      final draftOther = Report(
        id: 2,
        userId: 99,
        reportType: 'pest',
        status: 'Draf',
        districtId: 1,
      );
      final otherSubmitted = Report(
        id: 3,
        userId: 99,
        reportType: 'pest',
        status: 'Submitted',
        districtId: 1,
      );

      expect(ownSubmitted.canBeVerifiedBy(verifier), isFalse);
      expect(draftOther.canBeVerifiedBy(verifier), isFalse);
      expect(otherSubmitted.canBeVerifiedBy(nonVerifier), isFalse);
    });
  });

  group('Labels.institution', () {
    test('formats known and fallback codes', () {
      expect(Labels.institution('bps'), 'BPS');
      expect(Labels.institution('dinas_tphp'), 'Dinas TPHP');
      expect(Labels.institution(''), '—');
      expect(Labels.institution(null), '—');
      expect(Labels.institution('lainnya'), 'lainnya');
    });
  });
}
