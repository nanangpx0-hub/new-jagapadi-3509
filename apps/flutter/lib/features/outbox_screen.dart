import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/models.dart';
import '../core/outbox.dart';
import '../core/reference.dart';
import '../ui/components.dart';
import '../ui/theme.dart';

class OutboxScreen extends StatelessWidget {
  const OutboxScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) {
      return const Scaffold(
        body: Center(child: Text('Sesi tidak valid.')),
      );
    }

    return Scaffold(
      appBar: AppTopBar(title: 'Antrian'),
      body: ListenableBuilder(
        listenable: app.outbox,
        builder: (context, _) {
          final items = app.outbox.listForOwner(user.id);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${items.length} item di antrian '
                        '(${app.outbox.queuedCountForOwner(user.id)} menunggu, '
                        '${app.outbox.failedCountForOwner(user.id)} gagal)',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: items.isEmpty
                    ? const EmptyState(
                        icon: Icons.sync,
                        title: 'Antrian kosong',
                        message: 'Laporan yang belum terkirim akan muncul di sini.',
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                        itemCount: items.length + 1,
                        separatorBuilder: (context, index) => const SizedBox(height: 8),
                        itemBuilder: (context, index) {
                          if (index == 0) {
                            return Align(
                              alignment: Alignment.centerRight,
                              child: FilledButton.icon(
                                onPressed: () => _syncAll(context, app, user.id),
                                icon: const Icon(Icons.cloud_upload),
                                label: const Text('Kirim Semua'),
                              ),
                            );
                          }
                          final item = items[index - 1];
                          return _OutboxCard(
                            item: item,
                            onRetry: () => _retry(context, app, item.id),
                            onFix: () => context.push(AppRoutes.formPath(outboxId: item.id)),
                            onDelete: () => _delete(context, app, item.id),
                          );
                        },
                      ),
              ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _syncAll(BuildContext context, AppContainer app, int ownerId) async {
    if (!app.isOnline) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Sedang offline. Sambungkan internet untuk mengirim antrian.'),
        ),
      );
      return;
    }
    final pending = await app.syncer.syncAll(ownerId: ownerId);
    if (!context.mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          pending
              ? 'Ada item yang belum terkirim. Periksa koneksi internet, lalu coba lagi.'
              : 'Semua item di antrian telah ditinjau.',
        ),
      ),
    );
  }

  Future<void> _retry(BuildContext context, AppContainer app, String id) async {
    final result = await app.syncer.retry(id);
    if (!context.mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    if (result is SendSent) {
      messenger.showSnackBar(const SnackBar(content: Text('Laporan berhasil terkirim.')));
    } else if (result is SendDeferred) {
      messenger.showSnackBar(
        SnackBar(content: Text(result.offline ? 'Tidak ada koneksi. Menunggu saat tersambung.' : result.message)),
      );
    } else if (result is SendRejected) {
      messenger.showSnackBar(SnackBar(content: Text(result.message)));
    }
  }

  Future<void> _delete(BuildContext context, AppContainer app, String id) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus dari antrian?'),
        content: const Text(
          'Laporan ini akan dihapus permanen dari antrian dan tidak dapat dikirim lagi.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );
    if (confirmed != true || !context.mounted) return;
    await app.outbox.discard(id);
  }
}

class _OutboxCard extends StatelessWidget {
  const _OutboxCard({
    required this.item,
    required this.onRetry,
    required this.onFix,
    required this.onDelete,
  });

  final OutboxItem item;
  final VoidCallback onRetry;
  final VoidCallback onFix;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final colors = context.jagapadiColors;
    final scheme = Theme.of(context).colorScheme;
    final pending = item.status == OutboxStatus.queued;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    _describe(item),
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: 8),
                StatusChip(status: pending ? 'Menunggu' : 'Gagal'),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              'Dikirim dari perangkat • percobaan: ${item.attempts}',
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
            ),
            if (item.lastError != null && item.lastError!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  item.lastError!,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.danger),
                ),
              ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: onRetry,
                    icon: const Icon(Icons.refresh),
                    label: const Text('Coba lagi'),
                  ),
                ),
                if (item.actionType == OutboxActionType.createReport) ...[
                  const SizedBox(width: 8),
                  Expanded(
                    child: FilledButton.icon(
                      onPressed: onFix,
                      icon: const Icon(Icons.edit),
                      label: const Text('Perbaiki'),
                    ),
                  ),
                ],
              ],
            ),
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(
                onPressed: onDelete,
                style: TextButton.styleFrom(foregroundColor: colors.danger),
                child: const Text('Hapus'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _describe(OutboxItem item) {
    final payload = item.payload;
    final reportId = flexInt(payload['report_id']);
    final reportLabel = (payload['report_number'] is String &&
            (payload['report_number'] as String).isNotEmpty)
        ? payload['report_number'] as String
        : (reportId != null ? 'Laporan #$reportId' : 'Laporan');

    switch (item.actionType) {
      case OutboxActionType.createReport:
        final parts = <String>['Laporan Baru'];
        final action = payload['action'];
        if (action != null && action.toString().isNotEmpty) {
          parts.add(action.toString() == 'submit' ? 'Kirim' : 'Draf');
        }
        final type = payload['report_type'];
        if (type != null && type.toString().isNotEmpty) {
          parts.add(Labels.type(type.toString()));
        }
        final location = payload['location_name'];
        if (location is String && location.trim().isNotEmpty) {
          parts.add(location.trim());
        }
        return parts.join(' • ');
      case OutboxActionType.updateReport:
        final location = payload['location_name'];
        return location is String && location.trim().isNotEmpty
            ? 'Perubahan $reportLabel • ${location.trim()}'
            : 'Perubahan $reportLabel';
      case OutboxActionType.submitReport:
        return 'Kirim $reportLabel';
      case OutboxActionType.deleteReport:
        return 'Hapus $reportLabel';
      case OutboxActionType.verifyReport:
        return 'Verifikasi $reportLabel';
      case OutboxActionType.rejectReport:
        return 'Tolak $reportLabel';
      case OutboxActionType.addFollowup:
        return 'Tindak Lanjut $reportLabel';
      case OutboxActionType.createOptProposal:
        final name = payload['name'];
        return name is String && name.trim().isNotEmpty
            ? 'Usulan OPT • ${name.trim()}'
            : 'Usulan OPT';
      case OutboxActionType.readNotification:
        final title = payload['title'];
        return title is String && title.trim().isNotEmpty
            ? 'Tandai Dibaca • ${title.trim()}'
            : 'Tandai Notifikasi Dibaca';
      case OutboxActionType.readAllNotifications:
        return 'Tandai Semua Notifikasi Dibaca';
    }
  }
}