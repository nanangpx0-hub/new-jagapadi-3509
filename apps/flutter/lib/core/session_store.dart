import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'models.dart';

class Session {
  final String token;
  final User user;

  Session({required this.token, required this.user});
}

class SessionStore extends ChangeNotifier {
  final FlutterSecureStorage _secure;
  SharedPreferences? _prefs;

  Session? _session;
  Session? get session => _session;
  String? get token => _session?.token;
  User? get user => _session?.user;

  String _theme = 'sawah';
  String get theme => _theme;

  static String get _defaultBaseUrl => kDebugMode ? 'http://127.0.0.1:5173' : 'https://jagapadi.my.id';

  String get baseUrl {
    if (_prefs == null) return _defaultBaseUrl;
    if (kDebugMode) {
      final override = _prefs!.getString('base_url');
      if (override != null && override.isNotEmpty) return override;
    }
    return _defaultBaseUrl;
  }

  SessionStore({FlutterSecureStorage? secureStorage, this._prefs})
      : _secure = secureStorage ?? const FlutterSecureStorage();

  Future<void> init() async {
    _prefs ??= await SharedPreferences.getInstance();
    _theme = _prefs!.getString('theme') ?? 'sawah';
    await _loadSession();
    notifyListeners();
  }

  Future<void> _loadSession() async {
    final token = await _secure.read(key: 'token');
    final userJson = await _secure.read(key: 'user');
    if (token == null || userJson == null) {
      _session = null;
      return;
    }
    _session = Session(token: token, user: User.fromJson(jsonDecode(userJson) as Map<String, dynamic>));
  }

  Future<void> save(String token, User user) async {
    await _secure.write(key: 'token', value: token);
    await _secure.write(key: 'user', value: jsonEncode(user.toJson()));
    _session = Session(token: token, user: user);
    notifyListeners();
  }

  Future<void> updateUser(User user) async {
    if (_session == null) return;
    await _secure.write(key: 'user', value: jsonEncode(user.toJson()));
    _session = Session(token: _session!.token, user: user);
    notifyListeners();
  }

  Future<void> clear() async {
    await _secure.delete(key: 'token');
    await _secure.delete(key: 'user');
    _session = null;
    notifyListeners();
  }

  Future<void> expire(String tokenUsed) async {
    if (_session?.token == tokenUsed) await clear();
  }

  Future<void> setTheme(String value) async {
    _theme = value;
    await _prefs!.setString('theme', value);
    notifyListeners();
  }

  Future<void> setBaseUrl(String value) async {
    if (!kDebugMode) return;
    final trimmed = value.trim().replaceAll(RegExp(r'/+$'), '');
    await _prefs!.setString('base_url', trimmed);
    notifyListeners();
  }
}
