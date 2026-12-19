import 'package:flutter/material.dart';
import 'theme.dart';

class AppTopBar extends StatelessWidget implements PreferredSizeWidget {
  const AppTopBar({super.key, required this.title, this.onBack, this.actions});

  final String title;
  final VoidCallback? onBack;
  final List<Widget>? actions;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final colors = context.jagapadiColors;
    return AppBar(
      backgroundColor: colors.header,
      foregroundColor: colors.onHeader,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(color: colors.onHeader, fontSize: 16, fontWeight: FontWeight.w600),
      title: Text(
        title,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
      ),
      leading: onBack == null
          ? null
          : IconButton(
              icon: const Icon(Icons.arrow_back),
              onPressed: onBack,
              tooltip: 'Kembali',
            ),
      actions: actions,
    );
  }
}

class SectionCard extends StatelessWidget {
  const SectionCard({super.key, this.title, this.onTap, required this.child});

  final String? title;
  final VoidCallback? onTap;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final content = Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (title != null) ...[
            Text(
              title!,
              style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 12),
          ],
          child,
        ],
      ),
    );
    final card = Card(
      color: scheme.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: scheme.outlineVariant),
      ),
      child: content,
    );
    if (onTap != null) {
      return InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: card,
      );
    }
    return card;
  }
}

class InfoRow extends StatelessWidget {
  const InfoRow({super.key, required this.label, this.value});

  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final text = value?.trim();
    final empty = text == null || text.isEmpty;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 118,
            child: Text(
              label,
              style: Theme.of(context).textTheme.labelMedium?.copyWith(color: scheme.onSurfaceVariant),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              empty ? '—' : text,
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
        ],
      ),
    );
  }
}

class StatusChip extends StatelessWidget {
  const StatusChip({super.key, required this.status});

  final String status;

  ChipTone _tone(JagapadiExtraColors colors) {
    switch (status) {
      case 'Diverifikasi':
        return ChipTone(colors.success.withValues(alpha: 0.14), colors.success);
      case 'Submitted':
        return ChipTone(colors.info.withValues(alpha: 0.14), colors.info);
      case 'Ditolak':
      case 'Gagal':
        return ChipTone(colors.danger.withValues(alpha: 0.14), colors.danger);
      case 'Menunggu':
        return ChipTone(colors.warning.withValues(alpha: 0.14), colors.warning);
      case 'Diarsipkan':
      case 'Draf':
      default:
        return ChipTone(colors.neutral.withValues(alpha: 0.14), colors.neutral);
    }
  }

  String _label(String value) => value == 'Submitted' ? 'Dikirim' : value;

  @override
  Widget build(BuildContext context) {
    final tone = _tone(context.jagapadiColors);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: tone.background,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        _label(status),
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(color: tone.foreground, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

class InstitutionBadge extends StatelessWidget {
  const InstitutionBadge({super.key, this.institution});

  final String? institution;

  @override
  Widget build(BuildContext context) {
    final colors = context.jagapadiColors;
    final lower = (institution ?? '').toLowerCase();
    final isTphp = lower.contains('tphp') || lower.contains('dinas');
    final label = isTphp ? 'Dinas TPHP' : 'BPS';
    final bg = isTphp ? colors.tphpTone : colors.bpsTone;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: bg.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: bg.withValues(alpha: 0.35)),
      ),
      child: Text(
        label,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(color: bg, fontSize: 11, fontWeight: FontWeight.w700),
      ),
    );
  }
}

class MessageBox extends StatelessWidget {
  const MessageBox({super.key, required this.message, this.isError = true});

  final String message;
  final bool isError;

  @override
  Widget build(BuildContext context) {
    final colors = context.jagapadiColors;
    final accent = isError ? colors.danger : colors.warning;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: accent.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: accent.withValues(alpha: 0.4)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(isError ? Icons.error_outline : Icons.warning_amber_rounded, color: accent, size: 20),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              message,
              style: TextStyle(color: Theme.of(context).colorScheme.onSurface, fontSize: 13),
              softWrap: true,
            ),
          ),
        ],
      ),
    );
  }
}

class PrimaryButton extends StatelessWidget {
  const PrimaryButton({
    super.key,
    required this.label,
    this.onPressed,
    this.loading = false,
    this.enabled = true,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool loading;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: FilledButton(
        onPressed: (enabled && !loading) ? onPressed : null,
        style: FilledButton.styleFrom(
          minimumSize: const Size(double.infinity, 52),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
        child: loading
            ? const SizedBox(
                height: 20,
                width: 20,
                child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
              )
            : Text(label),
      ),
    );
  }
}

class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final textTheme = Theme.of(context).textTheme;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 48, color: scheme.outline),
            const SizedBox(height: 12),
            Text(title, style: textTheme.titleMedium, textAlign: TextAlign.center),
            if (message != null && message!.isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(
                message!,
                style: textTheme.bodyMedium?.copyWith(color: scheme.onSurfaceVariant),
                textAlign: TextAlign.center,
              ),
            ],
            if (actionLabel != null && onAction != null) ...[
              const SizedBox(height: 16),
              FilledButton(onPressed: onAction, child: Text(actionLabel!)),
            ],
          ],
        ),
      ),
    );
  }
}

class PickerOption<T> {
  final T value;
  final String label;
  final String? subtitle;
  const PickerOption(this.value, this.label, {this.subtitle});
}

class PickerField<T> extends StatefulWidget {
  const PickerField({
    super.key,
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelect,
    this.enabled = true,
    this.errorText,
    this.hint,
    this.clearable = false,
  });

  final String label;
  final List<PickerOption<T>> options;
  final T? selected;
  final ValueChanged<T?> onSelect;
  final bool enabled;
  final String? errorText;
  final String? hint;
  final bool clearable;

  @override
  State<PickerField<T>> createState() => _PickerFieldState<T>();
}

class _PickerFieldState<T> extends State<PickerField<T>> {
  late final TextEditingController _controller;

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(text: _currentLabel(widget.selected));
  }

  @override
  void didUpdateWidget(PickerField<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.selected != oldWidget.selected || widget.options != oldWidget.options) {
      _controller.text = _currentLabel(widget.selected);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  String _currentLabel(T? value) {
    for (final option in widget.options) {
      if (option.value == value) return option.label;
    }
    return '';
  }

  void _openSheet(BuildContext context) {
    if (!widget.enabled) return;
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (sheetContext) {
        String query = '';
        return StatefulBuilder(
          builder: (context, setSheetState) {
            final shown = _shownOptions(query);
            final maxHeight = MediaQuery.of(context).size.height * 0.72;
            return ConstrainedBox(
              constraints: BoxConstraints(maxHeight: maxHeight),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
                    child: Text(
                      widget.label,
                      style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                  if (widget.options.length > 6)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
                      child: TextField(
                        decoration: InputDecoration(
                          hintText: 'Cari…',
                          prefixIcon: const Icon(Icons.search),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                        ),
                        onChanged: (text) => setSheetState(() => query = text),
                      ),
                    ),
                  Flexible(
                    child: ListView.builder(
                      shrinkWrap: true,
                      itemCount: _itemCount(shown),
                      itemBuilder: (context, index) => _buildRow(context, shown, index, sheetContext),
                    ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  List<PickerOption<T>> _shownOptions(String query) {
    final words = query.toLowerCase().split(' ').where((w) => w.trim().isNotEmpty).toList();
    if (words.isEmpty) return widget.options;
    return widget.options.where((option) {
      final haystack = '${option.label} ${option.subtitle ?? ''}'.toLowerCase();
      return words.every(haystack.contains);
    }).toList();
  }

  int _itemCount(List<PickerOption<T>> shown) {
    var count = shown.isEmpty ? 1 : shown.length;
    if (widget.clearable && widget.selected != null) count += 1;
    return count;
  }

  Widget _buildRow(BuildContext context, List<PickerOption<T>> shown, int index, BuildContext sheetContext) {
    final scheme = Theme.of(context).colorScheme;
    var optionIndex = index;
    if (widget.clearable && widget.selected != null) {
      if (index == 0) return _clearRow(sheetContext);
      optionIndex = index - 1;
    }
    if (shown.isEmpty) return _emptyRow();
    final option = shown[optionIndex];
    final isSelected = option.value == widget.selected;
    return Semantics(
      button: true,
      selected: isSelected,
      label: '${option.label}${option.subtitle != null ? ' ${option.subtitle}' : ''}',
      child: InkWell(
        onTap: () {
          widget.onSelect(option.value);
          Navigator.pop(sheetContext);
        },
        child: Container(
          constraints: const BoxConstraints(minHeight: 52),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
          color: isSelected ? scheme.primaryContainer : null,
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(option.label, style: Theme.of(context).textTheme.bodyLarge),
                    if (option.subtitle != null && option.subtitle!.isNotEmpty)
                      Text(
                        option.subtitle!,
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                      ),
                  ],
                ),
              ),
              if (isSelected) Icon(Icons.check, color: scheme.onPrimaryContainer),
            ],
          ),
        ),
      ),
    );
  }

  Widget _clearRow(BuildContext sheetContext) {
    return Semantics(
      button: true,
      label: 'Kosongkan pilihan',
      child: InkWell(
        onTap: () {
          widget.onSelect(null);
          Navigator.pop(sheetContext);
        },
        child: Container(
          constraints: const BoxConstraints(minHeight: 52),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
          child: const Row(
            children: [
              Icon(Icons.clear, size: 18),
              SizedBox(width: 8),
              Text('Kosongkan pilihan'),
            ],
          ),
        ),
      ),
    );
  }

  Widget _emptyRow() {
    return Container(
      constraints: const BoxConstraints(minHeight: 52),
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
      child: const Text('Tidak ada pilihan yang cocok.'),
    );
  }

  @override
  Widget build(BuildContext context) {
    final empty = _controller.text.isEmpty;
    return Semantics(
      button: true,
      label: '${widget.label} ${empty ? 'belum dipilih' : _controller.text}',
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: TextFormField(
          controller: _controller,
          readOnly: true,
          enabled: widget.enabled,
          onTap: () => _openSheet(context),
          decoration: InputDecoration(
            labelText: widget.label,
            hintText: widget.hint,
            errorText: widget.errorText,
            suffixIcon: const Icon(Icons.keyboard_arrow_down),
          ),
        ),
      ),
    );
  }
}

class DateField extends StatefulWidget {
  const DateField({
    super.key,
    required this.label,
    this.value,
    required this.onChanged,
    this.clearable = false,
    this.enabled = true,
    this.firstDate,
    this.lastDate,
    this.errorText,
  });

  final String label;
  final String? value;
  final ValueChanged<String?> onChanged;
  final bool clearable;
  final bool enabled;
  final DateTime? firstDate;
  final DateTime? lastDate;
  final String? errorText;

  @override
  State<DateField> createState() => _DateFieldState();
}

class _DateFieldState extends State<DateField> {
  late final TextEditingController _controller;

  @override
  void initState() {
    super.initState();
    _controller = TextEditingController(text: _display(widget.value));
  }

  @override
  void didUpdateWidget(DateField oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.value != oldWidget.value) {
      _controller.text = _display(widget.value);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  String _display(String? value) {
    if (value == null || value.isEmpty) return '';
    return Formatters.formatDate(value);
  }

  Future<void> _pickDate(BuildContext context) async {
    if (!widget.enabled) return;
    final now = DateTime.now();
    final first = widget.firstDate ?? DateTime(now.year - 10);
    final last = widget.lastDate ?? DateTime(now.year + 10);
    var initial = (widget.value != null ? DateTime.tryParse(widget.value!) : null) ?? now;
    if (initial.isBefore(first)) initial = first;
    if (initial.isAfter(last)) initial = last;
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: first,
      lastDate: last,
    );
    if (picked != null && context.mounted) {
      widget.onChanged(
        '${picked.year}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final showClear = widget.clearable && widget.enabled && widget.value != null && widget.value!.isNotEmpty;
    return Semantics(
      button: true,
      label: '${widget.label} ${_controller.text.isEmpty ? 'belum dipilih' : _controller.text}',
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: TextFormField(
          controller: _controller,
          readOnly: true,
          enabled: widget.enabled,
          onTap: () => _pickDate(context),
          decoration: InputDecoration(
            labelText: widget.label,
            errorText: widget.errorText,
            suffixIcon: showClear
                ? IconButton(
                    icon: const Icon(Icons.clear),
                    tooltip: 'Kosongkan ${widget.label}',
                    onPressed: () => widget.onChanged(null),
                  )
                : const Icon(Icons.calendar_today),
          ),
        ),
      ),
    );
  }
}

class Formatters {
  Formatters._();

  static const _jakartaOffset = Duration(hours: 7);
  static const _months = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des',
  ];

  static DateTime _parseJakarta(String raw) {
    final parsed = DateTime.parse(raw);
    if (raw.contains('T')) {
      return parsed.toUtc().add(_jakartaOffset);
    }
    return DateTime(parsed.year, parsed.month, parsed.day);
  }

  static String formatDate(String? raw) {
    if (raw == null || raw.isEmpty) return '—';
    try {
      final date = _parseJakarta(raw);
      return '${date.day} ${_months[date.month - 1]} ${date.year}';
    } catch (_) {
      return raw;
    }
  }

  static String formatDateTimeWib(String? raw) {
    if (raw == null || raw.isEmpty) return '—';
    try {
      final date = _parseJakarta(raw);
      final hh = date.hour.toString().padLeft(2, '0');
      final mm = date.minute.toString().padLeft(2, '0');
      return '${date.day} ${_months[date.month - 1]} ${date.year}, $hh.$mm WIB';
    } catch (_) {
      return raw;
    }
  }

  static String formatNumber(num? value, {int decimals = 2}) {
    if (value == null) return '—';
    final negative = value < 0;
    final fixed = value.abs().toStringAsFixed(decimals);
    final parts = fixed.split('.');
    final intPart = parts[0];
    final buffer = StringBuffer();
    for (var i = 0; i < intPart.length; i++) {
      final idxFromEnd = intPart.length - i;
      buffer.write(intPart[i]);
      if (idxFromEnd > 1 && idxFromEnd % 3 == 1) {
        buffer.write('.');
      }
    }
    var decPart = parts.length > 1 ? parts[1] : '';
    decPart = decPart.replaceFirst(RegExp(r'0+$'), '');
    final sign = negative ? '-' : '';
    if (decPart.isEmpty) return '$sign$buffer';
    return '$sign$buffer,$decPart';
  }
}
