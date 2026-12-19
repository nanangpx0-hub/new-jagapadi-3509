import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/app_container.dart';
import '../core/models.dart';
import '../core/reference.dart';
import '../ui/components.dart';

class OptProposalScreen extends StatefulWidget {
  const OptProposalScreen({super.key});

  @override
  State<OptProposalScreen> createState() => _OptProposalScreenState();
}

class _OptProposalScreenState extends State<OptProposalScreen> {
  late Future<List<OptProposal>> _future;
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    _future = _load();
  }

  Future<List<OptProposal>> _load() async {
    final app = AppScope.of(context);
    final user = app.session.user;
    if (!app.isOnline && user != null) {
      return app.cache.getOptProposals(user.id);
    }
    try {
      final list = await app.api.optProposals();
      if (user != null) {
        await app.cache.saveOptProposals(user.id, list);
      }
      return list;
    } on ApiException catch (e) {
      if (e.isNetwork && user != null) {
        return app.cache.getOptProposals(user.id);
      }
      rethrow;
    }
  }

  Future<void> _openForm() async {
    final created = await Navigator.of(context).push<OptProposal>(
      MaterialPageRoute(builder: (_) => _ProposalFormScreen(container: AppScope.of(context))),
    );
    if (created != null && mounted) {
      setState(() => _future = _load());
      final queued = created.id == 0 && created.status == 'Antrian';
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            queued
                ? 'Offline: usulan OPT masuk ke Antrian dan akan dikirim saat online.'
                : 'Usulan berhasil dikirim.',
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    return Scaffold(
      appBar: AppTopBar(title: 'Usulan OPT'),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: Row(
              children: [
                if (!app.isOnline)
                  const Expanded(
                    child: Text(
                      'Mode offline: usulan baru akan masuk ke Antrian.',
                      style: TextStyle(fontSize: 12),
                    ),
                  )
                else
                  const Spacer(),
                FilledButton.icon(
                  onPressed: _openForm,
                  icon: const Icon(Icons.add),
                  label: const Text('Usulan Baru'),
                ),
              ],
            ),
          ),
          Expanded(
            child: FutureBuilder<List<OptProposal>>(
              future: _future,
              builder: (context, snapshot) {
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return const Center(child: CircularProgressIndicator());
                }
                if (snapshot.hasError) {
                  return Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Text('Gagal memuat daftar usulan.'),
                          const SizedBox(height: 12),
                          OutlinedButton(
                            onPressed: () => setState(() => _future = _load()),
                            child: const Text('Muat ulang'),
                          ),
                        ],
                      ),
                    ),
                  );
                }
                final items = snapshot.data ?? const <OptProposal>[];
                if (items.isEmpty) {
                  return const EmptyState(
                    icon: Icons.description_outlined,
                    title: 'Belum ada usulan',
                    message: 'Ajukan usulan OPT baru dengan foto dan deskripsi.',
                  );
                }
                return ListView.separated(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                  itemCount: items.length,
                  separatorBuilder: (context, index) => const SizedBox(height: 8),
                  itemBuilder: (context, index) => _ProposalCard(proposal: items[index]),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _ProposalCard extends StatelessWidget {
  const _ProposalCard({required this.proposal});

  final OptProposal proposal;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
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
                    proposal.name,
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: 8),
                StatusChip(status: proposal.status == '' ? 'Draf' : proposal.status),
              ],
            ),
            const SizedBox(height: 6),
            Text('Kategori: ${proposal.category == '' ? '—' : proposal.category}'),
            Text('Komoditas target: ${Labels.crop(proposal.targetCrop)}'),
            if (proposal.reviewNotes != null && proposal.reviewNotes!.isNotEmpty)
              Text(
                'Catatan review: ${proposal.reviewNotes}',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
              ),
            if (proposal.photoUrl != null && proposal.photoUrl!.isNotEmpty)
              ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: Image.network(
                  AppScope.of(context).api.absoluteUrl(proposal.photoUrl!),
                  height: 140,
                  width: double.infinity,
                  fit: BoxFit.cover,
                  errorBuilder: (context, error, stackTrace) => Container(
                    height: 140,
                    alignment: Alignment.center,
                    color: scheme.surfaceContainerHighest,
                    child: const Text('Foto tidak tersedia'),
                  ),
                ),
              ),
            if (proposal.createdAt != null && proposal.createdAt!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  'Dibuat: ${Formatters.formatDate(proposal.createdAt)}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: scheme.onSurfaceVariant,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _ProposalFormScreen extends StatefulWidget {
  const _ProposalFormScreen({required this.container});

  final AppContainer container;

  @override
  State<_ProposalFormScreen> createState() => _ProposalFormScreenState();
}

class _ProposalFormScreenState extends State<_ProposalFormScreen> {
  final TextEditingController _nameController = TextEditingController();
  final TextEditingController _descriptionController = TextEditingController();
  String _category = '';
  String _targetCrop = '';
  Uint8List? _photoBytes;
  String _photoName = '';
  bool _submitting = false;
  bool _confirming = false;
  String? _error;

  @override
  void dispose() {
    _nameController.dispose();
    _descriptionController.dispose();
    super.dispose();
  }

  bool get _isDirty =>
      _nameController.text.trim().isNotEmpty ||
      _descriptionController.text.trim().isNotEmpty ||
      _category.isNotEmpty ||
      _targetCrop.isNotEmpty ||
      _photoBytes != null;

  Future<void> _pickPhoto() async {
    final file = await ImagePicker().pickImage(source: ImageSource.gallery);
    if (file == null || !mounted) return;
    final bytes = await file.readAsBytes();
    if (!mounted) return;
    setState(() {
      _photoBytes = bytes;
      _photoName = file.name;
      _error = null;
    });
  }

  Future<void> _confirmDiscard() async {
    final discard = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Buang usulan?'),
        content: const Text('Data yang sudah diisi akan hilang. Apakah Anda ingin membatalkan?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Lanjutkan menyunting'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Buang'),
          ),
        ],
      ),
    );
    if (discard != true || !mounted) return;
    setState(() => _confirming = true);
    Navigator.of(context).pop();
  }

  Future<void> _submit() async {
    if (_nameController.text.trim().isEmpty) {
      setState(() => _error = 'Nama usulan wajib diisi.');
      return;
    }
    if (_category.isEmpty) {
      setState(() => _error = 'Pilih kategori.');
      return;
    }
    if (_targetCrop.isEmpty) {
      setState(() => _error = 'Pilih komoditas target.');
      return;
    }
    if (_photoBytes == null) {
      setState(() => _error = 'Lampirkan foto OPT.');
      return;
    }

    setState(() {
      _submitting = true;
      _error = null;
    });

    final fields = <String, String>{
      'name': _nameController.text.trim(),
      'category': _category,
      'target_crop': _targetCrop,
      'description': _descriptionController.text.trim(),
    };
    final photo = OutboxPhoto(
      name: _photoName.isEmpty ? 'foto-opt.jpg' : _photoName,
      bytes: _photoBytes!,
    );

    Future<void> enqueueProposal({String? lastError}) async {
      await widget.container.enqueueAction(
        actionType: OutboxActionType.createOptProposal,
        payload: {
          'name': fields['name'],
          'data': fields,
        },
        photos: [photo],
        lastError: lastError,
      );
      if (!mounted) return;
      Navigator.of(context).pop(
        OptProposal(
          id: 0,
          name: fields['name'] ?? '',
          category: _category,
          targetCrop: _targetCrop,
          status: 'Antrian',
        ),
      );
    }

    if (!widget.container.isOnline) {
      await enqueueProposal();
      return;
    }

    try {
      final created = await widget.container.api.createOptProposal(fields, photo);
      if (!mounted) return;
      Navigator.of(context).pop(created);
    } on ApiException catch (error) {
      if (error.isNetwork) {
        await enqueueProposal(lastError: error.message);
        return;
      }
      if (!mounted) return;
      setState(() {
        _error = error.message;
        _submitting = false;
      });
    } catch (_) {
      await enqueueProposal(
        lastError: 'Koneksi terputus saat mengirim usulan.',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return PopScope(
      canPop: !_isDirty || _confirming,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) return;
        if (_confirming) {
          Navigator.of(context).pop();
          return;
        }
        _confirmDiscard();
      },
      child: Scaffold(
        appBar: AppTopBar(title: 'Usulan OPT baru'),
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextField(
                controller: _nameController,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'Nama usulan *',
                  hintText: 'Nama organisme atau gulma yang diajukan',
                ),
                onChanged: (_) => setState(() {}),
              ),
              const SizedBox(height: 16),
              Text('Kategori *', style: Theme.of(context).textTheme.labelLarge),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: Labels.optCategories
                    .map(
                      (category) => ChoiceChip(
                        label: Text(category.value),
                        selected: _category == category.key,
                        onSelected: (_) => setState(() => _category = category.key),
                      ),
                    )
                    .toList(),
              ),
              const SizedBox(height: 16),
              Text('Komoditas target *', style: Theme.of(context).textTheme.labelLarge),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: Labels.crops
                    .map(
                      (crop) => ChoiceChip(
                        label: Text(crop.value),
                        selected: _targetCrop == crop.key,
                        onSelected: (_) => setState(() => _targetCrop = crop.key),
                      ),
                    )
                    .toList(),
              ),
              const SizedBox(height: 16),
              TextField(
                controller: _descriptionController,
                minLines: 4,
                maxLines: 8,
                decoration: const InputDecoration(
                  labelText: 'Deskripsi',
                  hintText: 'Ciri-ciri, lokasi, dan informasi penting lainnya',
                ),
                onChanged: (_) => setState(() {}),
              ),
              const SizedBox(height: 20),
              Text('Foto OPT *', style: Theme.of(context).textTheme.labelLarge),
              const SizedBox(height: 8),
              if (_photoBytes == null)
                OutlinedButton.icon(
                  onPressed: _pickPhoto,
                  icon: const Icon(Icons.photo_camera),
                  label: const Text('Pilih foto dari galeri'),
                )
              else
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(12),
                      child: Image.memory(
                        _photoBytes!,
                        height: 180,
                        width: double.infinity,
                        fit: BoxFit.cover,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: FilledButton.icon(
                            onPressed: _pickPhoto,
                            icon: const Icon(Icons.refresh),
                            label: const Text('Ganti foto'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        OutlinedButton.icon(
                          onPressed: () => setState(() {
                            _photoBytes = null;
                            _photoName = '';
                            _error = null;
                          }),
                          icon: const Icon(Icons.delete_outline),
                          label: const Text('Hapus foto'),
                        ),
                      ],
                    ),
                  ],
                ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  style: TextStyle(color: scheme.error),
                ),
              ],
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: _submitting ? null : _submit,
                  child: _submitting
                      ? const SizedBox(
                          height: 20,
                          width: 20,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Text('Kirim Usulan'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}