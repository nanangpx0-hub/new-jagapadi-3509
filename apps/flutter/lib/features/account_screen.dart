import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/reference.dart';
import '../ui/components.dart';
import '../ui/theme.dart';

class AccountScreen extends StatelessWidget {
  const AccountScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (user == null) {
      return const Scaffold(
        body: Center(child: Text('Sesi tidak valid.')),
      );
    }

    final queued = app.outbox.queuedCountForOwner(user.id);
    final failed = app.outbox.failedCountForOwner(user.id);
    final lastSync = app.lastOfflineSyncAt;
    final lastSyncText = lastSync == null
        ? 'Belum pernah'
        : '${Formatters.formatDate(lastSync.toIso8601String())} '
            '${lastSync.hour.toString().padLeft(2, '0')}:'
            '${lastSync.minute.toString().padLeft(2, '0')}';

    return Scaffold(
      appBar: AppTopBar(title: 'Akun'),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          SectionCard(
            title: 'Profil',
            child: Column(
              children: [
                InfoRow(label: 'Nama', value: user.name),
                InfoRow(label: 'Email', value: user.email),
                InfoRow(label: 'Instansi', value: Labels.institution(user.institution)),
                InfoRow(label: 'NIP', value: user.nip),
                InfoRow(label: 'Telepon', value: user.phone),
                InfoRow(label: 'Kecamatan tugas', value: user.assignedDistrict?.name),
              ],
            ),
          ),
          const SizedBox(height: 16),
          SectionCard(
            title: 'Data Offline & Sinkronisasi',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                InfoRow(
                  label: 'Status koneksi',
                  value: app.isOnline ? 'Online' : 'Offline',
                ),
                InfoRow(label: 'Sinkron terakhir', value: lastSyncText),
                InfoRow(
                  label: 'Referensi tersimpan',
                  value:
                      '${app.reference.cachedDistrictCount} kec • '
                      '${app.reference.cachedVillageCount} desa • '
                      '${app.reference.cachedSlsCount} SLS • '
                      '${app.reference.cachedOptCount} OPT',
                ),
                InfoRow(
                  label: 'Laporan di cache',
                  value: '${app.cache.cachedReportCount(user.id)} laporan',
                ),
                InfoRow(
                  label: 'Antrian pending',
                  value: '$queued menunggu • $failed gagal',
                ),
                if (app.isSyncingOffline) ...[
                  const SizedBox(height: 10),
                  const LinearProgressIndicator(),
                  const SizedBox(height: 6),
                  Text(
                    app.syncStatusMessage ?? 'Menyinkronkan data offline...',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
                const SizedBox(height: 12),
                FilledButton.icon(
                  onPressed: (!app.isOnline || app.isSyncingOffline)
                      ? null
                      : () => _syncOffline(context, app, includeAllSls: false),
                  icon: const Icon(Icons.download_for_offline_outlined),
                  label: const Text('Unduh Data Offline'),
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: (!app.isOnline || app.isSyncingOffline)
                      ? null
                      : () => _syncOffline(context, app, includeAllSls: true),
                  icon: const Icon(Icons.layers_outlined),
                  label: const Text('Unduh Semua SLS (31 Kecamatan)'),
                ),
                if (queued > 0) ...[
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    onPressed: (!app.isOnline || app.isSyncingOffline)
                        ? null
                        : () => _sendQueueNow(context, app),
                    icon: const Icon(Icons.cloud_upload_outlined),
                    label: Text('Kirim Antrian Sekarang ($queued)'),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
          SectionCard(
            title: 'Tema tampilan',
            child: SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'sawah', label: Text('Sawah')),
                ButtonSegment(value: 'white', label: Text('Putih')),
                ButtonSegment(value: 'dark', label: Text('Gelap')),
              ],
              selected: {app.session.theme},
              onSelectionChanged: (selection) {
                final theme = selection.first;
                _applyTheme(context, app, theme);
              },
            ),
          ),
          const SizedBox(height: 16),
          SectionCard(
            title: 'Aksi',
            child: Column(
              children: [
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    onPressed: () => context.push(AppRoutes.changePassword),
                    icon: const Icon(Icons.lock_reset),
                    label: const Text('Ganti Kata Sandi'),
                  ),
                ),
                const SizedBox(height: 8),
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => _confirmSignOut(context, app, queued, failed),
                    icon: const Icon(Icons.logout),
                    label: const Text('Keluar'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: context.jagapadiColors.danger,
                      side: BorderSide(color: context.jagapadiColors.danger),
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          SectionCard(
            title: 'Tentang aplikasi',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('JAGAPADI Flutter 1.0.0'),
                const SizedBox(height: 4),
                Text(
                  'Aplikasi pelaporan pertanian untuk petugas lapangan '
                  'dan verifikasi laporan.',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _syncOffline(
    BuildContext context,
    AppContainer app, {
    required bool includeAllSls,
  }) async {
    final ok = await app.syncAllOfflineData(
      includeAllSls: includeAllSls,
      forceReferenceRefresh: true,
    );
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          ok
              ? 'Data offline berhasil diperbarui.'
              : 'Tidak dapat menyinkronkan data saat ini.',
        ),
      ),
    );
  }

  Future<void> _sendQueueNow(BuildContext context, AppContainer app) async {
    final pending = await app.syncPending();
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          pending
              ? 'Sebagian antrian masih tertunda. Periksa koneksi Anda.'
              : 'Antrian selesai dikirim.',
        ),
      ),
    );
  }

  Future<void> _applyTheme(BuildContext context, AppContainer app, String theme) async {
    await app.session.setTheme(theme);
    if (!app.isOnline) return;
    try {
      await app.api.setTheme(theme);
    } catch (_) {
      // Preferensi tema tetap berlaku di perangkat bila server tidak dapat dijangkau.
    }
  }

  Future<void> _confirmSignOut(
    BuildContext context,
    AppContainer app,
    int queued,
    int failed,
  ) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Keluar dari akun?'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Anda akan keluar dari JAGAPADI Lapangan.'),
            const SizedBox(height: 12),
            Text(
              '• Antrian menunggu: $queued. Laporan ini akan terkirim otomatis setelah Anda masuk lagi.',
            ),
            const SizedBox(height: 6),
            Text(
              '• Antrian gagal: $failed. Laporan ini perlu diperbaiki manual di menu Antrian.',
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;
    await app.signOut();
    if (!context.mounted) return;
    context.go(AppRoutes.login);
  }
}