import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../core/app_container.dart';
import '../core/api_client.dart';
import '../ui/components.dart';
import '../ui/theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  final _baseUrlController = TextEditingController();
  bool _obscure = true;
  bool _showBaseUrl = false;
  bool _isLoading = false;
  String? _error;

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    _baseUrlController.dispose();
    super.dispose();
  }

  Future<void> _signIn() async {
    final app = AppScope.of(context);
    if (!app.isOnline) {
      setState(
        () => _error =
            'Login memerlukan koneksi internet. Setelah masuk, aplikasi dapat digunakan penuh secara offline.',
      );
      return;
    }
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      await app.signIn(_emailController.text.trim(), _passwordController.text);
      if (mounted) context.go(AppRoutes.home);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _saveBaseUrl() async {
    final app = AppScope.of(context);
    await app.session.setBaseUrl(_baseUrlController.text.trim());
    if (mounted) {
      setState(() => _showBaseUrl = false);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Alamat server diperbarui.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    final colors = context.jagapadiColors;
    final online = app.isOnline;
    return Scaffold(
      appBar: AppTopBar(
        title: 'Masuk',
        onBack: context.canPop() ? () => context.pop() : null,
      ),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'Selamat datang',
                    style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Masukkan email dan kata sandi Anda',
                    style: Theme.of(context)
                        .textTheme
                        .bodyMedium
                        ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Login membutuhkan internet. Setelah masuk, semua fitur lapangan tetap berjalan offline.',
                    textAlign: TextAlign.center,
                    style: Theme.of(context)
                        .textTheme
                        .bodySmall
                        ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                  ),
                  const SizedBox(height: 24),
                  if (!online) ...[
                    const MessageBox(
                      message:
                          'Tidak ada koneksi internet. Login memerlukan koneksi internet. Setelah masuk, aplikasi dapat digunakan penuh secara offline.',
                      isError: true,
                    ),
                    const SizedBox(height: 16),
                  ],
                  if (_error != null) ...[
                    MessageBox(message: _error!, isError: true),
                    const SizedBox(height: 16),
                  ],
                  TextFormField(
                    controller: _emailController,
                    keyboardType: TextInputType.emailAddress,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(labelText: 'Email', hintText: 'nama@bps.go.id'),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _passwordController,
                    obscureText: _obscure,
                    textInputAction: TextInputAction.done,
                    onFieldSubmitted: (_) => _signIn(),
                    decoration: InputDecoration(
                      labelText: 'Kata sandi',
                      suffixIcon: IconButton(
                        icon: Icon(_obscure ? Icons.visibility_off : Icons.visibility),
                        onPressed: () => setState(() => _obscure = !_obscure),
                      ),
                    ),
                  ),
                  if (kDebugMode) ...[
                    const SizedBox(height: 16),
                    InkWell(
                      onTap: () => setState(() => _showBaseUrl = !_showBaseUrl),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(_showBaseUrl ? Icons.expand_less : Icons.expand_more, color: colors.info),
                          const SizedBox(width: 8),
                          Text(
                            'Alamat server',
                            style: TextStyle(color: colors.info, fontWeight: FontWeight.w600),
                          ),
                        ],
                      ),
                    ),
                    if (_showBaseUrl) ...[
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _baseUrlController,
                        decoration: const InputDecoration(
                          labelText: 'Base URL',
                          hintText: 'http://127.0.0.1:5173',
                        ),
                      ),
                      const SizedBox(height: 8),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton(onPressed: _saveBaseUrl, child: const Text('Simpan')),
                      ),
                    ],
                  ],
                  const SizedBox(height: 24),
                  PrimaryButton(
                    label: 'Masuk',
                    loading: _isLoading,
                    onPressed: (_isLoading || !online) ? null : _signIn,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _currentController = TextEditingController();
  final _newController = TextEditingController();
  final _confirmController = TextEditingController();
  bool _obscureCurrent = true;
  bool _obscureNew = true;
  bool _obscureConfirm = true;
  bool _isLoading = false;

  @override
  void dispose() {
    _currentController.dispose();
    _newController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: Theme.of(context).colorScheme.error,
      ),
    );
  }

  Future<void> _change() async {
    final app = AppScope.of(context);
    if (!app.isOnline) {
      _showError('Ganti kata sandi memerlukan koneksi internet.');
      return;
    }
    final current = _currentController.text.trim();
    final newPassword = _newController.text.trim();
    final confirm = _confirmController.text.trim();

    if (current.isEmpty || newPassword.isEmpty || confirm.isEmpty) {
      _showError('Semua kolom wajib diisi.');
      return;
    }
    if (newPassword == current) {
      _showError('Kata sandi baru harus berbeda dari kata sandi lama.');
      return;
    }
    if (newPassword.length < 8) {
      _showError('Kata sandi baru minimal 8 karakter.');
      return;
    }
    if (confirm != newPassword) {
      _showError('Konfirmasi kata sandi tidak cocok.');
      return;
    }

    setState(() => _isLoading = true);
    try {
      await app.api.changePassword(current, newPassword);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Kata sandi berhasil diganti.')),
        );
        context.pop();
      }
    } on ApiException catch (e) {
      _showError(e.message);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final online = AppScope.of(context).isOnline;
    return Scaffold(
      appBar: AppTopBar(
        title: 'Ganti Kata Sandi',
        onBack: context.canPop() ? () => context.pop() : null,
      ),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (!online) ...[
                    const MessageBox(
                      message: 'Ganti kata sandi memerlukan koneksi internet. Sambungkan internet terlebih dahulu.',
                      isError: true,
                    ),
                    const SizedBox(height: 16),
                  ],
                  TextFormField(
                    controller: _currentController,
                    obscureText: _obscureCurrent,
                    decoration: InputDecoration(
                      labelText: 'Kata sandi lama',
                      suffixIcon: IconButton(
                        icon: Icon(_obscureCurrent ? Icons.visibility_off : Icons.visibility),
                        onPressed: () => setState(() => _obscureCurrent = !_obscureCurrent),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _newController,
                    obscureText: _obscureNew,
                    decoration: InputDecoration(
                      labelText: 'Kata sandi baru',
                      suffixIcon: IconButton(
                        icon: Icon(_obscureNew ? Icons.visibility_off : Icons.visibility),
                        onPressed: () => setState(() => _obscureNew = !_obscureNew),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _confirmController,
                    obscureText: _obscureConfirm,
                    decoration: InputDecoration(
                      labelText: 'Ulangi kata sandi baru',
                      suffixIcon: IconButton(
                        icon: Icon(_obscureConfirm ? Icons.visibility_off : Icons.visibility),
                        onPressed: () => setState(() => _obscureConfirm = !_obscureConfirm),
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  PrimaryButton(
                    label: 'Simpan',
                    loading: _isLoading,
                    onPressed: (_isLoading || !online) ? null : _change,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
