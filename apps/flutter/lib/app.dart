import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import 'core/app_container.dart';
import 'features/account_screen.dart';
import 'features/auth_screen.dart';
import 'features/home_screen.dart';
import 'features/map_reports_screen.dart';
import 'features/notifications_screen.dart';
import 'features/opt_catalog_screen.dart';
import 'features/opt_proposal_screen.dart';
import 'features/outbox_screen.dart';
import 'features/report_detail_screen.dart';
import 'features/report_form_screen.dart';
import 'features/report_list_screen.dart';
import 'ui/theme.dart';

class JagapadiApp extends StatefulWidget {
  const JagapadiApp({super.key, required this.container});

  final AppContainer container;

  @override
  State<JagapadiApp> createState() => _JagapadiAppState();
}

class _JagapadiAppState extends State<JagapadiApp> {
  late final GoRouter _router;

  @override
  void initState() {
    super.initState();
    _router = GoRouter(
      initialLocation: AppRoutes.login,
      refreshListenable: widget.container.session,
      redirect: _redirect,
      routes: [
        GoRoute(
          path: AppRoutes.login,
          builder: (context, state) => const LoginScreen(),
        ),
        ShellRoute(
          builder: (context, state, child) => _AppShell(
            container: widget.container,
            location: state.matchedLocation,
            child: child,
          ),
          routes: [
            GoRoute(
              path: AppRoutes.home,
              builder: (context, state) => const HomeScreen(),
            ),
            GoRoute(
              path: AppRoutes.reports,
              builder: (context, state) => const ReportListScreen(),
            ),
            GoRoute(
              path: AppRoutes.reportDetail,
              builder: (context, state) {
                final id = int.tryParse(state.pathParameters['id'] ?? '');
                return ReportDetailScreen(reportId: id ?? 0);
              },
            ),
            GoRoute(
              path: AppRoutes.form,
              builder: (context, state) {
                final query = state.uri.queryParameters;
                return ReportFormScreen(
                  reportId: int.tryParse(query['reportId'] ?? ''),
                  outboxId: query['outboxId'],
                );
              },
            ),
            GoRoute(
              path: AppRoutes.outbox,
              builder: (context, state) => const OutboxScreen(),
            ),
            GoRoute(
              path: AppRoutes.account,
              builder: (context, state) => const AccountScreen(),
            ),
            GoRoute(
              path: AppRoutes.opts,
              builder: (context, state) => const OptCatalogScreen(),
            ),
            GoRoute(
              path: AppRoutes.optDetail,
              builder: (context, state) {
                final id = int.tryParse(state.pathParameters['id'] ?? '');
                return OptDetailScreen(optId: id ?? 0);
              },
            ),
            GoRoute(
              path: AppRoutes.proposals,
              builder: (context, state) => const OptProposalScreen(),
            ),
            GoRoute(
              path: AppRoutes.map,
              builder: (context, state) => const MapReportsScreen(),
            ),
            GoRoute(
              path: AppRoutes.verification,
              builder: (context, state) => const ReportListScreen(verificationMode: true),
            ),
            GoRoute(
              path: AppRoutes.notifications,
              builder: (context, state) => const NotificationsScreen(),
            ),
            GoRoute(
              path: AppRoutes.changePassword,
              builder: (context, state) => const ChangePasswordScreen(),
            ),
          ],
        ),
      ],
    );
  }

  String? _redirect(BuildContext context, GoRouterState state) {
    final session = widget.container.session.session;
    final onLogin = state.matchedLocation == AppRoutes.login;
    if (session == null) {
      return onLogin ? null : AppRoutes.login;
    }
    if (onLogin) return AppRoutes.home;
    return null;
  }

  @override
  void dispose() {
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.container.session,
      builder: (context, _) {
        return MaterialApp.router(
          title: 'JAGAPADI Lapangan',
          theme: JagapadiTheme.of(widget.container.session.theme),
          routerConfig: _router,
          debugShowCheckedModeBanner: false,
        );
      },
    );
  }
}

class _AppShell extends StatelessWidget {
  const _AppShell({
    required this.container,
    required this.location,
    required this.child,
  });

  final AppContainer container;
  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: container,
      builder: (context, _) {
        final user = container.session.user;
        final total = user == null
            ? 0
            : container.outbox.queuedCountForOwner(user.id) +
                container.outbox.failedCountForOwner(user.id);
        return Scaffold(
          body: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (!container.isOnline)
                Container(
                  width: double.infinity,
                  color: context.jagapadiColors.danger.withValues(alpha: 0.12),
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(
                        Icons.cloud_off,
                        size: 18,
                        color: context.jagapadiColors.danger,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Mode Offline — Data tersimpan tetap bisa dibuka; laporan & aksi baru masuk ke Antrian.',
                          style: TextStyle(
                            color: context.jagapadiColors.danger,
                            fontSize: 12,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              Expanded(child: child),
              NavigationBar(
                selectedIndex: _indexFor(location),
                onDestinationSelected: (index) => _go(context, index),
                destinations: [
                  const NavigationDestination(
                    icon: Icon(Icons.home_outlined),
                    selectedIcon: Icon(Icons.home),
                    label: 'Beranda',
                  ),
                  const NavigationDestination(
                    icon: Icon(Icons.folder_open_outlined),
                    selectedIcon: Icon(Icons.folder_open),
                    label: 'Laporan',
                  ),
                  const NavigationDestination(
                    icon: Icon(Icons.edit_note_outlined),
                    selectedIcon: Icon(Icons.edit_note),
                    label: 'Lapor',
                  ),
                  NavigationDestination(
                    icon: Badge(
                      isLabelVisible: total > 0,
                      label: Text('$total'),
                      child: const Icon(Icons.sync_outlined),
                    ),
                    selectedIcon: Badge(
                      isLabelVisible: total > 0,
                      label: Text('$total'),
                      child: const Icon(Icons.sync),
                    ),
                    label: 'Antrian',
                  ),
                  const NavigationDestination(
                    icon: Icon(Icons.person_outline),
                    selectedIcon: Icon(Icons.person),
                    label: 'Akun',
                  ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }

  int _indexFor(String location) {
    if (location == AppRoutes.home) return 0;
    if (location == AppRoutes.reports) return 1;
    if (location == AppRoutes.form) return 2;
    if (location == AppRoutes.outbox) return 3;
    if (location == AppRoutes.account) return 4;
    return 0;
  }

  void _go(BuildContext context, int index) {
    switch (index) {
      case 0:
        context.go(AppRoutes.home);
        break;
      case 1:
        context.go(AppRoutes.reports);
        break;
      case 2:
        context.go(AppRoutes.form);
        break;
      case 3:
        context.go(AppRoutes.outbox);
        break;
      case 4:
        context.go(AppRoutes.account);
        break;
    }
  }
}