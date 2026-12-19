import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import 'models.dart';

class ApiException implements Exception {
  final int status;
  final String message;

  ApiException(this.status, this.message);

  bool get isNetwork => status == 0;

  @override
  String toString() => 'ApiException(status: $status, message: $message)';
}

class ApiClient {
  final String Function() baseUrl;
  final String? Function() token;
  final void Function(String tokenUsed)? onUnauthorized;
  final http.Client _client;
  final String clientPlatform;

  ApiClient({
    required this.baseUrl,
    required this.token,
    this.onUnauthorized,
    http.Client? client,
    this.clientPlatform = kIsWeb ? 'web' : 'android',
  }) : _client = client ?? http.Client();

  String get _base => baseUrl().replaceAll(RegExp(r'/+$'), '');

  void close() => _client.close();

  Uri _url(String path, [Map<String, String>? query]) {
    final uri = Uri.parse('$_base$path');
    if (query != null && query.isNotEmpty) {
      return uri.replace(queryParameters: {...uri.queryParameters, ...query});
    }
    return uri;
  }

  Future<http.Response> _send(http.BaseRequest request, {String? bearer}) async {
    request.headers['Accept'] = 'application/json';
    request.headers['X-Client-Platform'] = clientPlatform;
    if (bearer != null && bearer.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $bearer';
    }

    http.StreamedResponse streamed;
    try {
      streamed = await _client.send(request).timeout(const Duration(seconds: 60));
    } on http.ClientException {
      throw ApiException(0, 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.');
    } catch (_) {
      throw ApiException(0, 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.');
    }

    late final http.Response response;
    try {
      response = await http.Response.fromStream(streamed);
    } catch (_) {
      throw ApiException(0, 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.');
    }

    final code = response.statusCode;
    final body = response.body;
    if (code < 200 || code >= 300) {
      if (code == 401 && bearer != null) {
        onUnauthorized?.call(bearer);
      }
      throw ApiException(code, ApiClient.errorMessage(code, body));
    }
    return response;
  }

  Future<T> _request<T>({
    required String method,
    required String path,
    Map<String, String>? query,
    Object? body,
    String? bearer,
    required T Function(Map<String, dynamic>) fromJson,
  }) async {
    final request = http.Request(method, _url(path, query));
    if (body != null) {
      request.headers['content-type'] = 'application/json';
      request.body = jsonEncode(body);
    }
    final response = await _send(request, bearer: bearer);
    final decoded = jsonDecode(response.body) as Map<String, dynamic>;
    return fromJson(decoded);
  }

  Future<T> _multipart<T>({
    required String path,
    required Map<String, String> fields,
    required List<http.MultipartFile> files,
    String? bearer,
    required T Function(Map<String, dynamic>) fromJson,
  }) async {
    final request = http.MultipartRequest('post', _url(path));
    request.fields.addAll(fields);
    request.files.addAll(files);
    final response = await _send(request, bearer: bearer);
    final decoded = jsonDecode(response.body) as Map<String, dynamic>;
    return fromJson(decoded);
  }

  Future<LoginResponse> login(String email, String password) async {
    return _request<LoginResponse>(
      method: 'post',
      path: '/api/auth/login',
      body: {'email': email, 'password': password, 'client': 'flutter'},
      fromJson: (json) => LoginResponse.fromJson(json),
    );
  }

  Future<User> me() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/auth/me',
      bearer: token(),
      fromJson: (json) => json,
    );
    return User.fromJson(Map<String, dynamic>.from(json['user'] as Map));
  }

  Future<void> logout([String? bearer]) async {
    final used = bearer ?? token();
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/auth/logout',
      body: const {},
      bearer: used,
      fromJson: (json) => json,
    );
  }

  Future<void> setTheme(String theme) async {
    await _request<Map<String, dynamic>>(
      method: 'put',
      path: '/api/auth/theme',
      body: {'theme_preference': theme},
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<void> changePassword(String current, String newPassword) async {
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/auth/change-password',
      body: {
        'current_password': current,
        'password': newPassword,
        'password_confirmation': newPassword,
      },
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<List<District>> districts() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/districts',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(District.fromJson)
        .toList();
  }

  Future<List<Village>> villages(int districtId) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/districts/$districtId/villages',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(Village.fromJson)
        .toList();
  }

  Future<List<Sls>> sls(int villageId) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/villages/$villageId/sls',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(Sls.fromJson)
        .toList();
  }

  Future<LocateResult> locate(double lat, double lng) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/regions/locate',
      query: {'latitude': lat.toString(), 'longitude': lng.toString()},
      bearer: token(),
      fromJson: (json) => json,
    );
    return LocateResult.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<List<Opt>> opts() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/opts',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(Opt.fromJson)
        .toList();
  }

  Future<List<Commodity>> commodities() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/v1/reference/commodities',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(Commodity.fromJson)
        .toList();
  }

  Future<List<CropPhase>> cropPhases(String commodity) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/v1/reference/crop-phases',
      query: {'commodity': commodity},
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(CropPhase.fromJson)
        .toList();
  }

  Future<Paginated<Report>> reports({
    String? status,
    String? type,
    String? institution,
    int page = 1,
    int perPage = 10,
    bool hasCoordinates = false,
    bool mine = false,
    bool verifiedOnly = false,
  }) async {
    final query = <String, String>{
      'page': page.toString(),
      'per_page': perPage.toString(),
    };
    if (status != null && status.isNotEmpty) query['status'] = status;
    if (type != null && type.isNotEmpty) query['report_type'] = type;
    if (institution != null && institution.isNotEmpty) query['institution'] = institution;
    if (hasCoordinates) query['has_coordinates'] = '1';
    if (mine) query['mine'] = '1';
    if (verifiedOnly) query['verified_only'] = '1';

    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/reports',
      query: query,
      bearer: token(),
      fromJson: (json) => json,
    );
    return Paginated<Report>(
      data: (json['data'] as List<dynamic>)
          .cast<Map<String, dynamic>>()
          .map(Report.fromJson)
          .toList(),
      meta: PageMeta.fromJson(Map<String, dynamic>.from(json['meta'] as Map)),
    );
  }

  Future<Report> report(int id) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/reports/$id',
      bearer: token(),
      fromJson: (json) => json,
    );
    return Report.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<ReportMetrics> metrics({bool mine = false}) async {
    final query = <String, String>{};
    if (mine) query['mine'] = '1';
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/reports/metrics',
      query: query,
      bearer: token(),
      fromJson: (json) => json,
    );
    return ReportMetrics.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<Report> createReport(Map<String, dynamic> payload, List<OutboxPhoto> photos) async {
    final files = <http.MultipartFile>[];
    for (var i = 0; i < photos.length; i++) {
      files.add(
        http.MultipartFile.fromBytes(
          'photos[]',
          photos[i].bytes,
          filename: 'photo-${i + 1}.jpg',
        ),
      );
    }
    final json = await _multipart<Map<String, dynamic>>(
      path: '/api/reports',
      fields: {'payload': jsonEncode(payload)},
      files: files,
      bearer: token(),
      fromJson: (json) => json,
    );
    return Report.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<void> updateReport(int id, Map<String, dynamic> payload) async {
    await _request<Map<String, dynamic>>(
      method: 'put',
      path: '/api/reports/$id',
      body: payload,
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<ReportPhoto> uploadReportPhoto(int id, OutboxPhoto photo) async {
    final json = await _multipart<Map<String, dynamic>>(
      path: '/api/reports/$id/photos',
      fields: const {},
      files: [
        http.MultipartFile.fromBytes('photo', photo.bytes, filename: 'photo.jpg'),
      ],
      bearer: token(),
      fromJson: (json) => json,
    );
    return ReportPhoto.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<void> deleteReportPhoto(int id, int photoId) async {
    try {
      await _request<Map<String, dynamic>>(
        method: 'delete',
        path: '/api/reports/$id/photos/$photoId',
        bearer: token(),
        fromJson: (json) => json,
      );
    } on ApiException catch (e) {
      if (e.status != 404) rethrow;
      final json = await _request<Map<String, dynamic>>(
        method: 'get',
        path: '/api/reports/$id',
        bearer: token(),
        fromJson: (json) => json,
      );
      final report = Report.fromJson(Map<String, dynamic>.from(json['data'] as Map));
      if (report.photos.any((p) => p.id == photoId)) {
        throw ApiException(404, 'Server belum mendukung penghapusan foto. Hubungi admin.');
      }
    }
  }

  Future<void> submitReport(int id) async {
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/reports/$id/submit',
      body: const {},
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<void> verifyReport(int id, String notes) async {
    final body = <String, String>{};
    if (notes.isNotEmpty) body['notes'] = notes.trim();
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/reports/$id/verify',
      body: body,
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<void> rejectReport(int id, String reason) async {
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/reports/$id/reject',
      body: {'reason': reason.trim()},
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<void> deleteReport(int id) async {
    await _request<Map<String, dynamic>>(
      method: 'delete',
      path: '/api/reports/$id',
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<Followup> addFollowup(int reportId, Map<String, dynamic> payload) async {
    final json = await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/reports/$reportId/followups',
      body: payload,
      bearer: token(),
      fromJson: (json) => json,
    );
    return Followup.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<List<OptProposal>> optProposals() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/opt-proposals',
      bearer: token(),
      fromJson: (json) => json,
    );
    return (json['data'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .map(OptProposal.fromJson)
        .toList();
  }

  Future<OptProposal> createOptProposal(Map<String, String> fields, OutboxPhoto photo) async {
    final nonEmpty = <String, String>{};
    fields.forEach((k, v) {
      if (v.isNotEmpty) nonEmpty[k] = v.trim();
    });
    final json = await _multipart<Map<String, dynamic>>(
      path: '/api/opt-proposals',
      fields: nonEmpty,
      files: [
        http.MultipartFile.fromBytes('photo', photo.bytes, filename: 'foto-opt.jpg'),
      ],
      bearer: token(),
      fromJson: (json) => json,
    );
    return OptProposal.fromJson(Map<String, dynamic>.from(json['data'] as Map));
  }

  Future<NotificationList> notifications() async {
    final json = await _request<Map<String, dynamic>>(
      method: 'get',
      path: '/api/notifications',
      bearer: token(),
      fromJson: (json) => json,
    );
    return NotificationList.fromJson(json);
  }

  Future<void> readNotification(int id) async {
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/notifications/$id/read',
      body: const {},
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  Future<void> readAllNotifications() async {
    await _request<Map<String, dynamic>>(
      method: 'post',
      path: '/api/notifications/read-all',
      body: const {},
      bearer: token(),
      fromJson: (json) => json,
    );
  }

  String photoUrl(String filePath) {
    return '$_base/storage/${filePath.replaceAll(RegExp(r'^/+'), '')}';
  }

  String absoluteUrl(String path) {
    if (path.startsWith('http')) return path;
    return '$_base/${path.replaceAll(RegExp(r'^/+'), '')}';
  }

  static String errorMessage(int code, String body) {
    try {
      final decoded = jsonDecode(body) as Map<String, dynamic>?;
      final errors = decoded?['errors'];
      if (errors is Map) {
        final details = <String>[];
        for (final value in errors.values) {
          if (value is List) {
            for (final item in value) {
              if (item is String) details.add(item);
            }
          }
        }
        if (details.isNotEmpty) return details.join('\n');
      }
      final message = decoded?['message'];
      if (code == 401) return 'Sesi berakhir. Silakan masuk kembali.';
      if (code >= 500) return 'Server sedang bermasalah (HTTP $code). Coba lagi nanti.';
      if (message is String && message.isNotEmpty) return message;
      return 'Permintaan gagal (HTTP $code).';
    } catch (_) {
      if (code == 401) return 'Sesi berakhir. Silakan masuk kembali.';
      if (code >= 500) return 'Server sedang bermasalah (HTTP $code). Coba lagi nanti.';
      return 'Permintaan gagal (HTTP $code).';
    }
  }
}
