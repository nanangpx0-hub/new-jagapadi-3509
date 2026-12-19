import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:jagapadi_flutter/core/api_client.dart';

void main() {
  test('login parses token and user payload', () async {
    http.Request? captured;
    final mockClient = MockClient((request) async {
      captured = request;
      return http.Response(
        jsonEncode({
          'token': 'tok-123',
          'user': {
            'id': 5,
            'name': 'Ani',
            'email': 'ani@bps.go.id',
            'roles': ['petugas'],
            'permissions': ['reports.verify'],
            'institution': 'dinas_tphp',
          },
        }),
        200,
      );
    });

    final api = ApiClient(
      baseUrl: () => 'https://example.test/',
      token: () => null,
      client: mockClient,
      clientPlatform: 'android',
    );

    final res = await api.login('ani@bps.go.id', 'secret');
    expect(captured!.url.toString(), 'https://example.test/api/auth/login');
    expect(captured!.headers['X-Client-Platform'], 'android');
    expect(captured!.headers['Accept'], 'application/json');
    expect(jsonDecode(captured!.body)['client'], 'flutter');
    expect(res.token, 'tok-123');
    expect(res.user.institution, 'dinas_tphp');
    expect(res.user.canVerify, isTrue);
  });

  test('reports sends Bearer header, mine=1, and institution=dinas_tphp', () async {
    http.Request? captured;
    final mockClient = MockClient((request) async {
      captured = request;
      return http.Response(
        jsonEncode({
          'data': [
            {
              'id': 42,
              'report_type': 'pest',
              'status': 'Submitted',
              'district_id': 1,
              'institution': 'dinas_tphp',
            },
          ],
          'meta': {'current_page': 2, 'last_page': 4, 'total': 35},
        }),
        200,
      );
    });

    final api = ApiClient(
      baseUrl: () => 'https://example.test',
      token: () => 'bearer-abc',
      client: mockClient,
    );

    final page = await api.reports(
      page: 2,
      perPage: 10,
      mine: true,
      institution: 'dinas_tphp',
    );

    expect(captured!.headers['Authorization'], 'Bearer bearer-abc');
    expect(captured!.url.queryParameters['mine'], '1');
    expect(captured!.url.queryParameters['institution'], 'dinas_tphp');
    expect(captured!.url.queryParameters['page'], '2');
    expect(captured!.url.queryParameters['per_page'], '10');
    expect(page.data.single.id, 42);
    expect(page.data.single.institution, 'dinas_tphp');
    expect(page.meta.lastPage, 4);
    expect(page.meta.total, 35);
  });

  test('401 invokes onUnauthorized with token used', () async {
    String? expiredToken;
    final mockClient = MockClient((request) async {
      return http.Response(jsonEncode({'message': 'Unauthenticated.'}), 401);
    });

    final api = ApiClient(
      baseUrl: () => 'https://example.test',
      token: () => 'old-token',
      onUnauthorized: (t) => expiredToken = t,
      client: mockClient,
    );

    await expectLater(
      api.me(),
      throwsA(
        isA<ApiException>().having((e) => e.status, 'status', 401),
      ),
    );
    expect(expiredToken, 'old-token');
  });

  test('errorMessage parses Laravel validation errors map', () {
    final body = jsonEncode({
      'message': 'The given data was invalid.',
      'errors': {
        'district_id': ['Kecamatan wajib dipilih.'],
        'photos': ['Minimal 1 foto wajib diunggah.', 'Format harus JPG/PNG.'],
      },
    });

    final message = ApiClient.errorMessage(422, body);
    expect(
      message,
      'Kecamatan wajib dipilih.\nMinimal 1 foto wajib diunggah.\nFormat harus JPG/PNG.',
    );
  });
}
