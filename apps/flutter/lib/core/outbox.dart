import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'models.dart';

class OutboxStore extends ChangeNotifier {
  static const String _key = 'outbox_items';
  static final RegExp _idRegex = RegExp(r'^[A-Za-z0-9-]+$');

  SharedPreferences? _prefs;
  final List<OutboxItem> _items = [];

  List<OutboxItem> get items => List.unmodifiable(_items);
  int get queuedCount => _items.where((e) => e.status == OutboxStatus.queued).length;
  int get failedCount => _items.where((e) => e.status == OutboxStatus.failed).length;

  OutboxStore({this._prefs});

  Future<void> init() async {
    _prefs ??= await SharedPreferences.getInstance();
    final raw = _prefs!.getStringList(_key) ?? const <String>[];
    _items
      ..clear()
      ..addAll(
        raw
            .map((e) {
              try {
                return OutboxItem.fromJson(jsonDecode(e) as Map<String, dynamic>);
              } catch (_) {
                return null;
              }
            })
            .whereType<OutboxItem>()
            .where((e) => _idRegex.hasMatch(e.id)),
      );
    notifyListeners();
  }

  bool _validId(String id) => _idRegex.hasMatch(id);

  List<OutboxItem> listForOwner(int ownerId) =>
      _items.where((e) => e.ownerId == ownerId).toList(growable: false);

  int queuedCountForOwner(int ownerId) =>
      _items.where((e) => e.ownerId == ownerId && e.status == OutboxStatus.queued).length;

  int failedCountForOwner(int ownerId) =>
      _items.where((e) => e.ownerId == ownerId && e.status == OutboxStatus.failed).length;

  OutboxItem? find(String id) => _items.where((e) => e.id == id).firstOrNull;

  Future<void> put(OutboxItem item) async {
    if (!_validId(item.id)) {
      throw ArgumentError('ID antrian tidak valid');
    }
    final index = _items.indexWhere((e) => e.id == item.id);
    if (index >= 0) {
      _items[index] = item;
    } else {
      _items.add(item);
      _items.sort((a, b) => a.createdAt.compareTo(b.createdAt));
    }
    await _persist();
    notifyListeners();
  }

  Future<void> update(OutboxItem item) async => put(item);

  Future<void> discard(String id) async {
    _items.removeWhere((e) => e.id == id);
    await _persist();
    notifyListeners();
  }

  Future<void> _persist() async {
    await _prefs!.setStringList(
      _key,
      _items.map((e) => jsonEncode(e.toJson())).toList(),
    );
  }
}

sealed class SendResult {
  const SendResult();
}

final class SendSent extends SendResult {
  final int reportId;
  const SendSent(this.reportId);
}

final class SendDeferred extends SendResult {
  final String message;
  final bool offline;
  const SendDeferred(this.message, {required this.offline});
}

final class SendRejected extends SendResult {
  final String message;
  const SendRejected(this.message);
}

class OutboxSyncer {
  final OutboxStore store;
  final Future<Report> Function(Map<String, dynamic> payload, List<OutboxPhoto> photos)? _send;
  final Future<int> Function(OutboxItem item)? _execute;
  bool _syncing = false;

  bool get syncing => _syncing;

  OutboxSyncer({
    required this.store,
    Future<Report> Function(Map<String, dynamic> payload, List<OutboxPhoto> photos)? send,
    Future<int> Function(OutboxItem item)? execute,
  })  : assert(send != null || execute != null, 'send atau execute wajib diisi.'),
        _send = send,
        _execute = execute;

  Future<SendResult> sendNow(String id) async {
    final item = store.find(id);
    if (item == null) {
      return const SendRejected('Item sudah tidak ada di antrian.');
    }
    return _attempt(item);
  }

  Future<SendResult> retry(String id) async {
    final item = store.find(id);
    if (item == null) {
      return const SendRejected('Item sudah tidak ada di antrian.');
    }
    await store.update(item.copyWith(status: OutboxStatus.queued));
    return _attempt(store.find(id) ?? item);
  }

  Future<bool> syncAll({int? ownerId}) async {
    if (_syncing) return false;
    _syncing = true;
    try {
      var pending = false;
      final queued = store.items
          .where((e) => e.status == OutboxStatus.queued && (ownerId == null || e.ownerId == ownerId))
          .toList();
      for (final item in queued) {
        final result = await _attempt(item);
        if (result is! SendDeferred) continue;
        pending = true;
        if (result.offline) break;
      }
      return pending;
    } finally {
      _syncing = false;
    }
  }

  Future<SendResult> _attempt(OutboxItem item) async {
    if (item.photos.any((p) => p.bytes.isEmpty)) {
      await store.update(item.copyWith(
        attempts: item.attempts + 1,
        lastError: 'Foto pada item ini kosong. Lampirkan ulang fotonya.',
        status: OutboxStatus.failed,
      ));
      return const SendRejected('Foto pada item ini kosong. Lampirkan ulang fotonya.');
    }

    try {
      final int resultId;
      if (_execute != null) {
        resultId = await _execute(item);
      } else {
        resultId = (await _send!(item.payload, item.photos)).id;
      }
      await store.discard(item.id);
      return SendSent(resultId);
    } on ApiException catch (e) {
      final retryable = e.status <= 0 || e.status >= 500 || {401, 408, 425, 429}.contains(e.status);
      await store.update(
        item.copyWith(
          attempts: item.attempts + 1,
          lastError: e.message,
          status: retryable ? OutboxStatus.queued : OutboxStatus.failed,
        ),
      );
      if (retryable) {
        return SendDeferred(e.message, offline: e.status == 0 || e.status == 401);
      }
      return SendRejected(e.message);
    }
  }
}
