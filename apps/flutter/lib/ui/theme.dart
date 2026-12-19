import 'package:flutter/material.dart';

class ChipTone {
  final Color background;
  final Color foreground;
  const ChipTone(this.background, this.foreground);
}

class JagapadiExtraColors extends ThemeExtension<JagapadiExtraColors> {
  final Color header;
  final Color onHeader;
  final Color success;
  final Color warning;
  final Color danger;
  final Color info;
  final Color neutral;
  final Color bpsTone;
  final Color tphpTone;

  const JagapadiExtraColors({
    required this.header,
    required this.onHeader,
    required this.success,
    required this.warning,
    required this.danger,
    required this.info,
    required this.neutral,
    required this.bpsTone,
    required this.tphpTone,
  });

  @override
  JagapadiExtraColors copyWith({
    Color? header,
    Color? onHeader,
    Color? success,
    Color? warning,
    Color? danger,
    Color? info,
    Color? neutral,
    Color? bpsTone,
    Color? tphpTone,
  }) {
    return JagapadiExtraColors(
      header: header ?? this.header,
      onHeader: onHeader ?? this.onHeader,
      success: success ?? this.success,
      warning: warning ?? this.warning,
      danger: danger ?? this.danger,
      info: info ?? this.info,
      neutral: neutral ?? this.neutral,
      bpsTone: bpsTone ?? this.bpsTone,
      tphpTone: tphpTone ?? this.tphpTone,
    );
  }

  @override
  JagapadiExtraColors lerp(ThemeExtension<JagapadiExtraColors>? other, double t) {
    if (other is! JagapadiExtraColors) return this;
    return JagapadiExtraColors(
      header: Color.lerp(header, other.header, t)!,
      onHeader: Color.lerp(onHeader, other.onHeader, t)!,
      success: Color.lerp(success, other.success, t)!,
      warning: Color.lerp(warning, other.warning, t)!,
      danger: Color.lerp(danger, other.danger, t)!,
      info: Color.lerp(info, other.info, t)!,
      neutral: Color.lerp(neutral, other.neutral, t)!,
      bpsTone: Color.lerp(bpsTone, other.bpsTone, t)!,
      tphpTone: Color.lerp(tphpTone, other.tphpTone, t)!,
    );
  }
}

extension JagapadiColors on BuildContext {
  JagapadiExtraColors get jagapadiColors => Theme.of(this).extension<JagapadiExtraColors>()!;
}

class JagapadiTheme {
  const JagapadiTheme._();

  static ThemeData of(String name) {
    final isDark = name == 'dark';
    final extra = _extra(name);
    final scaffoldBg = isDark
        ? const Color(0xFF0B1410)
        : (name == 'white' ? const Color(0xFFF8FAFC) : const Color(0xFFF4F6F3));

    final scheme = (isDark ? const ColorScheme.dark() : const ColorScheme.light()).copyWith(
      primary: isDark ? const Color(0xFF6FCF97) : const Color(0xFF1A6B41),
      onPrimary: isDark ? const Color(0xFF06301B) : const Color(0xFFFFFFFF),
      primaryContainer: isDark ? const Color(0xFF1E5B3E) : const Color(0xFFE7F4EA),
      onPrimaryContainer: isDark ? const Color(0xFFD5F5E1) : const Color(0xFF14532D),
      secondary: isDark ? const Color(0xFF86EFAC) : const Color(0xFF175438),
      onSecondary: isDark ? const Color(0xFF06301B) : const Color(0xFFFFFFFF),
      secondaryContainer: isDark ? const Color(0xFF1E4430) : const Color(0xFFD5EBDC),
      onSecondaryContainer: isDark ? const Color(0xFFD5F5E1) : const Color(0xFF14532D),
      surface: isDark ? const Color(0xFF14221B) : const Color(0xFFFFFFFF),
      onSurface: isDark ? const Color(0xFFE9EEE9) : const Color(0xFF1B2A21),
      surfaceContainerHighest: isDark ? const Color(0xFF1D2D23) : const Color(0xFFF7FAF5),
      onSurfaceVariant: isDark ? const Color(0xFFA9B8AD) : const Color(0xFF4A5A50),
      outline: isDark ? const Color(0xFF6B8073) : const Color(0xFF6F8376),
      outlineVariant: isDark ? const Color(0xFF2A3B2F) : const Color(0xFFDDE5DC),
      error: isDark ? const Color(0xFFFCA5A5) : const Color(0xFFB91C1C),
      onError: isDark ? const Color(0xFF450A0A) : const Color(0xFFFFFFFF),
      errorContainer: isDark ? const Color(0xFF452222) : const Color(0xFFFEE2E2),
      onErrorContainer: isDark ? const Color(0xFFFCA5A5) : const Color(0xFF991B1B),
      inverseSurface: isDark ? const Color(0xFFE9EEE9) : const Color(0xFF1B2A21),
      onInverseSurface: isDark ? const Color(0xFF1B2A21) : const Color(0xFFE9EEE9),
      surfaceTint: isDark ? const Color(0xFF6FCF97) : const Color(0xFF1A6B41),
    );

    return ThemeData(
      useMaterial3: true,
      brightness: isDark ? Brightness.dark : Brightness.light,
      colorScheme: scheme,
      scaffoldBackgroundColor: scaffoldBg,
      extensions: [extra],
      appBarTheme: AppBarTheme(
        backgroundColor: extra.header,
        foregroundColor: extra.onHeader,
        elevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(
          color: extra.onHeader,
          fontSize: 16,
          fontWeight: FontWeight.w600,
        ),
        iconTheme: IconThemeData(color: extra.onHeader),
      ),
      cardTheme: CardThemeData(
        color: scheme.surface,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: scheme.outlineVariant),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: scheme.surfaceContainerHighest,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.outline),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.outline),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.primary, width: 2),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.error),
        ),
        focusedErrorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.error, width: 2),
        ),
        disabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: scheme.onSurfaceVariant.withValues(alpha: 0.32)),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        indicatorColor: scheme.primaryContainer,
        labelTextStyle: WidgetStateTextStyle.resolveWith(
          (states) => TextStyle(
            color: states.contains(WidgetState.selected) ? scheme.onPrimaryContainer : scheme.onSurfaceVariant,
            fontSize: 12,
            fontWeight: FontWeight.w500,
          ),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(double.infinity, 52),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(double.infinity, 52),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          side: BorderSide(color: scheme.outline),
        ),
      ),
    );
  }

  static JagapadiExtraColors _extra(String name) {
    if (name == 'dark') {
      return const JagapadiExtraColors(
        header: Color(0xFF0C1B12),
        onHeader: Color(0xFFE9EEE9),
        success: Color(0xFF86EFAC),
        warning: Color(0xFFFDE68A),
        danger: Color(0xFFFCA5A5),
        info: Color(0xFF93C5FD),
        neutral: Color(0xFFB8C2BB),
        bpsTone: Color(0xFF1D4E37),
        tphpTone: Color(0xFFB7791F),
      );
    }
    return const JagapadiExtraColors(
      header: Color(0xFF133D2B),
      onHeader: Color(0xFFFFFFFF),
      success: Color(0xFF15803D),
      warning: Color(0xFF92400E),
      danger: Color(0xFF991B1B),
      info: Color(0xFF0369A1),
      neutral: Color(0xFF475569),
      bpsTone: Color(0xFF133D2B),
      tphpTone: Color(0xFFB45309),
    );
  }
}
