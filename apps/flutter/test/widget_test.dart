import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:jagapadi_flutter/core/api_client.dart';
import 'package:jagapadi_flutter/core/app_container.dart';
import 'package:jagapadi_flutter/core/reference.dart';
import 'package:jagapadi_flutter/features/auth_screen.dart';
import 'package:jagapadi_flutter/ui/components.dart';
import 'package:jagapadi_flutter/ui/theme.dart';
import 'package:shared_preferences/shared_preferences.dart';

Widget _wrap(Widget child) {
  return MaterialApp(
    theme: JagapadiTheme.of('sawah'),
    home: Scaffold(body: Center(child: child)),
  );
}

void main() {
  testWidgets('InstitutionBadge renders BPS and Dinas TPHP labels', (tester) async {
    await tester.pumpWidget(
      _wrap(
        const Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            InstitutionBadge(institution: 'bps'),
            InstitutionBadge(institution: 'dinas_tphp'),
          ],
        ),
      ),
    );

    expect(find.text('BPS'), findsOneWidget);
    expect(find.text('Dinas TPHP'), findsOneWidget);
  });

  testWidgets('StatusChip translates Submitted to Dikirim and keeps other labels', (tester) async {
    await tester.pumpWidget(
      _wrap(
        const Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            StatusChip(status: 'Submitted'),
            StatusChip(status: 'Diverifikasi'),
            StatusChip(status: 'Ditolak'),
          ],
        ),
      ),
    );

    expect(find.text('Dikirim'), findsOneWidget);
    expect(find.text('Diverifikasi'), findsOneWidget);
    expect(find.text('Ditolak'), findsOneWidget);
  });

  testWidgets('DateField clear button clears value when clearable is true', (tester) async {
    String? latest = '2026-12-01';
    await tester.pumpWidget(
      _wrap(
        DateField(
          label: 'Tanggal Kejadian',
          value: latest,
          clearable: true,
          onChanged: (value) => latest = value,
        ),
      ),
    );

    expect(find.text('1 Des 2026'), findsOneWidget);
    final clearButton = find.byIcon(Icons.clear);
    expect(clearButton, findsOneWidget);

    await tester.tap(clearButton);
    await tester.pump();
    expect(latest, isNull);
  });

  test('Formatters.formatDate and formatNumber follow Indonesian format', () {
    expect(Formatters.formatDate('2026-12-01'), '1 Des 2026');
    expect(Formatters.formatDate(null), '—');
    expect(Formatters.formatNumber(1104113), '1.104.113');
    expect(Formatters.formatNumber(99.76), '99,76');
    expect(Formatters.formatNumber(12.50), '12,5');
    expect(Formatters.formatNumber(null), '—');
  });

  testWidgets('LoginScreen blocks login offline with clear notice', (tester) async {
    SharedPreferences.setMockInitialValues({});
    FlutterSecureStorage.setMockInitialValues({});
    final container = await tester.runAsync(() async {
      final prefs = await SharedPreferences.getInstance();
      final kamus = await Kamus.load();
      return AppContainer.create(
        sessionPrefs: prefs,
        referencePrefs: prefs,
        kamus: kamus,
        initConnectivity: false,
        initialOnline: false,
      );
    });
    expect(container, isNotNull);
    addTearDown(container!.dispose);

    final router = GoRouter(
      initialLocation: AppRoutes.login,
      routes: [
        GoRoute(
          path: AppRoutes.login,
          builder: (_, __) => const LoginScreen(),
        ),
      ],
    );
    addTearDown(router.dispose);

    await tester.pumpWidget(
      AppScope(
        container: container,
        child: MaterialApp.router(
          theme: JagapadiTheme.of('sawah'),
          routerConfig: router,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.textContaining('Login memerlukan koneksi internet'),
      findsOneWidget,
    );

    final button = tester.widget<FilledButton>(find.byType(FilledButton));
    expect(button.onPressed, isNull);

    await expectLater(
      container.signIn('petugas@jagapadi.test', 'secret123'),
      throwsA(isA<ApiException>().having((e) => e.status, 'status', 0)),
    );
  });
}
