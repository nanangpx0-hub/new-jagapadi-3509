import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/app_container.dart';
import '../core/models.dart';
import '../ui/components.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<AppNotification> _notifications = const [];
  int _unread = 0;
  bool _loading = true;
  String? _error;
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    _load();
  }

  Future<void> _load() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    setState(() {
      _loading = true;
      _error = null;
    });

    if (!app.isOnline && user != null) {
      final cached = app.cache.getNotifications(user.id);
      if (!mounted) return;
      setState(() {
        _notifications = cached?.data ?? const [];
        _unread = cached?.unreadCount ?? 0;
        _loading = false;
      });
      return;
    }

    try {
      final data = await app.api.notifications();
      if (user != null) {
        await app.cache.saveNotifications(user.id, data);
      }
      if (!mounted) return;
      setState(() {
        _notifications = data.data;
        _unread = data.unreadCount;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      final cached = (e.isNetwork && user != null)
          ? app.cache.getNotifications(user.id)
          : null;
      setState(() {
        if (cached != null) {
          _notifications = cached.data;
          _unread = cached.unreadCount;
        } else {
          _error = e.message;
        }
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      final cached = user != null ? app.cache.getNotifications(user.id) : null;
      setState(() {
        if (cached != null) {
          _notifications = cached.data;
          _unread = cached.unreadCount;
        } else {
          _error = 'Gagal memuat notifikasi.';
        }
        _loading = false;
      });
    }
  }

  Future<void> _markAllRead() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    final now = DateTime.now().toIso8601String();
    setState(() {
      _notifications = _notifications
          .map((item) => item.readAt == null || item.readAt!.isEmpty
              ? item.copyWith(readAt: now)
              : item)
          .toList();
      _unread = 0;
    });
    if (user != null) {
      await app.cache.markAllNotificationsReadLocally(user.id);
    }

    if (!app.isOnline) {
      await app.enqueueAction(
        actionType: OutboxActionType.readAllNotifications,
        payload: const {'scope': 'all'},
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Ditandai dibaca (offline, akan disinkronkan saat online).'),
        ),
      );
      return;
    }

    try {
      await app.api.readAllNotifications();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Semua notifikasi ditandai dibaca.')),
      );
    } on ApiException catch (e) {
      if (e.isNetwork) {
        await app.enqueueAction(
          actionType: OutboxActionType.readAllNotifications,
          payload: const {'scope': 'all'},
          lastError: e.message,
        );
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            e.isNetwork
                ? 'Ditandai dibaca (offline, akan disinkronkan saat online).'
                : e.message,
          ),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Gagal menandai semua notifikasi sebagai dibaca.')),
      );
    }
  }

  Future<void> _open(AppNotification item) async {
    final app = AppScope.of(context);
    final user = app.session.user;
    final alreadyRead = item.readAt != null && item.readAt!.isNotEmpty;
    if (!alreadyRead) {
      if (user != null) {
        await app.cache.markNotificationReadLocally(user.id, item.id);
      }
      if (!app.isOnline) {
        await app.enqueueAction(
          actionType: OutboxActionType.readNotification,
          payload: {'notification_id': item.id, 'title': item.title},
        );
      } else {
        try {
          await app.api.readNotification(item.id);
        } on ApiException catch (e) {
          if (e.isNetwork) {
            await app.enqueueAction(
              actionType: OutboxActionType.readNotification,
              payload: {'notification_id': item.id, 'title': item.title},
              lastError: e.message,
            );
          }
        } catch (_) {
          // Tetap buka laporan meski penandaan baca gagal.
        }
      }
    }
    if (!mounted) return;
    if (!alreadyRead) {
      setState(() {
        _notifications = _notifications
            .map((existing) => existing.id == item.id
                ? existing.copyWith(readAt: DateTime.now().toIso8601String())
                : existing)
            .toList();
        _unread = _unread > 0 ? _unread - 1 : 0;
      });
    }
    final reportId = item.reportId;
    if (reportId != null) {
      context.push(AppRoutes.reportPath(reportId));
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(item.body ?? item.title)),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppTopBar(title: 'Notifikasi'),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: Align(
              alignment: Alignment.centerRight,
              child: FilledButton.icon(
                onPressed: _loading ? null : _markAllRead,
                icon: const Icon(Icons.done_all),
                label: const Text('Tandai semua dibaca'),
              ),
            ),
          ),
          if (_loading)
            const Expanded(child: Center(child: CircularProgressIndicator()))
          else if (_error != null)
            Expanded(
              child: Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!, textAlign: TextAlign.center),
                      const SizedBox(height: 12),
                      OutlinedButton(
                        onPressed: _load,
                        child: const Text('Muat ulang'),
                      ),
                    ],
                  ),
                ),
              ),
            )
          else if (_notifications.isEmpty)
            const Expanded(
              child: EmptyState(
                icon: Icons.notifications_none,
                title: 'Belum ada notifikasi',
                message: 'Notifikasi laporan dan verifikasi akan muncul di sini.',
              ),
            )
          else
            Expanded(
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                itemCount: _notifications.length,
                separatorBuilder: (context, index) => const SizedBox(height: 8),
                itemBuilder: (context, index) {
                  final item = _notifications[index];
                  final isRead = item.readAt != null && item.readAt!.isNotEmpty;
                  return Card(
                    child: ListTile(
                      leading: isRead
                          ? const Icon(Icons.notifications_outlined)
                          : const Icon(Icons.notifications_active, color: Colors.green),
                      title: Text(item.title),
                      subtitle: item.body == null || item.body!.isEmpty
                          ? (item.createdAt == null
                              ? null
                              : Text(Formatters.formatDate(item.createdAt)))
                          : Text('${item.body}\n${item.createdAt == null ? '' : Formatters.formatDate(item.createdAt)}'),
                      trailing: isRead
                          ? null
                          : const Icon(Icons.circle, size: 10, color: Colors.green),
                      onTap: () => _open(item),
                    ),
                  );
                },
              ),
            ),
        ],
      ),
    );
  }
}