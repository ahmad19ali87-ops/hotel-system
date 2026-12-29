import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import 'main.dart';

Map<String, String> _headers() => {
      'Authorization': 'Bearer ${AppState.token}',
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };

void _notify(BuildContext context, String message, {bool error = false}) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
    content: Text(message),
    backgroundColor: error ? const Color(0xFFDC2626) : const Color(0xFF059669),
  ));
}

String _errorOf(http.Response res) {
  try {
    return jsonDecode(res.body)['message']?.toString() ?? 'HTTP ${res.statusCode}';
  } catch (_) {
    return 'HTTP ${res.statusCode}';
  }
}

/// يحفظ ملف PDF القادم من الخادم في مجلد مؤقت ويفتحه للطباعة
Future<void> _openPdf(BuildContext context, http.Response res) async {
  if (res.statusCode != 200 || !(res.headers['content-type'] ?? '').contains('pdf')) {
    if (context.mounted) _notify(context, _errorOf(res), error: true);
    return;
  }
  final file = File('${Directory.systemTemp.path}/invoice_${DateTime.now().millisecondsSinceEpoch}.pdf');
  await file.writeAsBytes(res.bodyBytes);
  await NativePrintAndSaveService.openFile(file.path);
}

/// فاتورة حقيقية بقالب الفندق المعتمد (نفس ما يخرج من الموقع)
Future<void> openInvoiceWithHotelTemplate(BuildContext context, dynamic invoiceId) async {
  final id = int.tryParse('$invoiceId');
  if (id == null) {
    _notify(context, AppLocale.tr('لا توجد فاتورة محفوظة بعد لهذا الحجز.', 'No saved invoice yet.'), error: true);
    return;
  }
  try {
    final res = await http.get(Uri.parse('${AppState.apiUrl}/staff/invoices/$id/pdf'), headers: _headers());
    if (context.mounted) await _openPdf(context, res);
  } catch (e) {
    if (context.mounted) _notify(context, '$e', error: true);
  }
}

class InvoiceTemplatesTab extends StatefulWidget {
  const InvoiceTemplatesTab({super.key});

  @override
  State<InvoiceTemplatesTab> createState() => _InvoiceTemplatesTabState();
}

class _InvoiceTemplatesTabState extends State<InvoiceTemplatesTab> {
  static const _colors = [
    '#0f172a', '#1d4ed8', '#0f766e', '#166534', '#92400e', '#991b1b',
    '#6b21a8', '#475569', '#64748b', '#78350f', '#ffffff', '#f8fafc',
  ];

  List<dynamic> _templates = [];
  Map<String, dynamic> _options = {};
  Map<String, dynamic> _settings = {};
  final Map<String, TextEditingController> _text = {};
  String? _key;
  String? _loadError;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final controller in _text.values) {
      controller.dispose();
    }
    super.dispose();
  }

  Uri _url([String path = '']) => Uri.parse('${AppState.apiUrl}/staff/invoice-templates$path');

  Future<void> _load() async {
    try {
      final res = await http.get(_url(), headers: _headers());
      if (!mounted) return;
      if (res.statusCode != 200) {
        setState(() => _loadError = _errorOf(res));
        return;
      }
      final body = jsonDecode(res.body);
      _templates = body['templates'] as List;
      _options = Map<String, dynamic>.from(body['options']);
      final keys = _templates.map((t) => t['key']).toList();
      final wanted = keys.contains(_key) ? _key! : _templates.firstWhere((t) => t['is_active'] == true)['key'];
      setState(() {
        _loadError = null;
        _select(wanted);
      });
    } catch (e) {
      if (mounted) setState(() => _loadError = '$e');
    }
  }

  void _select(String key) {
    _key = key;
    _settings = Map<String, dynamic>.from(_templates.firstWhere((t) => t['key'] == key)['settings']);
    for (final entry in _settings.entries) {
      if (entry.value is String || entry.value is num) {
        _controller(entry.key).text = '${entry.value}';
      }
    }
  }

  TextEditingController _controller(String name) => _text.putIfAbsent(name, () => TextEditingController());

  /// قيم النموذج كما يتوقعها الخادم
  Map<String, dynamic> _payload() {
    final data = Map<String, dynamic>.from(_settings);
    for (final entry in _text.entries) {
      if (data.containsKey(entry.key) && data[entry.key] is! bool) {
        data[entry.key] = entry.value.text;
      }
    }
    return data;
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
    } catch (e) {
      if (mounted) _notify(context, '$e', error: true);
    }
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _send(Future<http.Response> request) async {
    final res = await request;
    if (!mounted) return;
    if (res.statusCode == 200) {
      _notify(context, jsonDecode(res.body)['message']);
      await _load();
    } else {
      _notify(context, _errorOf(res), error: true);
    }
  }

  Future<void> _save({bool activate = false}) => _run(() =>
      _send(http.put(_url('/$_key'), headers: _headers(), body: jsonEncode({..._payload(), 'activate': activate}))));

  Future<void> _reset() => _run(() => _send(http.delete(_url('/$_key'), headers: _headers())));

  Future<void> _preview() => _run(() async {
        final res = await http.post(_url('/$_key/preview'), headers: _headers(), body: jsonEncode(_payload()));
        if (mounted) await _openPdf(context, res);
      });

  @override
  Widget build(BuildContext context) {
    if (_loadError != null) {
      return Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(_loadError!),
          const SizedBox(height: 8),
          OutlinedButton(onPressed: _load, child: Text(AppLocale.tr('إعادة المحاولة', 'Retry'))),
        ]),
      );
    }
    if (_key == null) return const Center(child: CircularProgressIndicator());

    final active = _templates.firstWhere((t) => t['key'] == _key)['is_active'] == true;

    return Column(children: [
      Padding(
        padding: const EdgeInsets.all(12),
        child: Wrap(spacing: 8, runSpacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [
          for (final t in _templates)
            ChoiceChip(
              label: Text('${t['name']}${t['is_active'] == true ? ' ✓' : ''}'),
              selected: t['key'] == _key,
              onSelected: (_) => setState(() => _select(t['key'])),
            ),
          const SizedBox(width: 24),
          OutlinedButton.icon(
              onPressed: _busy ? null : _preview,
              icon: const Icon(Icons.visibility_outlined),
              label: Text(AppLocale.tr('معاينة', 'Preview'))),
          FilledButton.icon(
              onPressed: _busy ? null : () => _save(),
              icon: const Icon(Icons.save_outlined),
              label: Text(AppLocale.tr('حفظ', 'Save'))),
          if (!active)
            FilledButton.icon(
                style: FilledButton.styleFrom(backgroundColor: const Color(0xFF059669)),
                onPressed: _busy ? null : () => _save(activate: true),
                icon: const Icon(Icons.check_circle_outline),
                label: Text(AppLocale.tr('حفظ واعتماد', 'Save & use'))),
          TextButton(
              onPressed: _busy ? null : _reset,
              child: Text(AppLocale.tr('استعادة الافتراضي', 'Restore defaults'))),
        ]),
      ),
      if (_busy) const LinearProgressIndicator(),
      Expanded(
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 0, 16, 24), children: [
          _card(AppLocale.tr('الشكل العام', 'General'), [
            _dropdown('paper', AppLocale.tr('قياس الورق', 'Paper size'), _options['papers']),
            _dropdown('font', AppLocale.tr('الخط', 'Font'), _options['fonts']),
            _dropdown('logo_position', AppLocale.tr('مكان الشعار', 'Logo position'),
                {..._options['positions'], 'none': AppLocale.tr('بدون شعار', 'No logo')}),
            _field('logo_size', AppLocale.tr('ارتفاع الشعار (30-130)', 'Logo height (30-130)')),
            _color('accent', AppLocale.tr('اللون الرئيسي', 'Main colour')),
            _switch('show_status', AppLocale.tr('إظهار حالة الدفع', 'Show payment status')),
            _switch('show_qr', AppLocale.tr('إظهار رمز QR', 'Show QR code')),
            _switch('show_signatures', AppLocale.tr('إظهار التوقيعات', 'Show signatures')),
          ]),
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(
              '${AppLocale.tr('رموز يمكن كتابتها داخل الخانات', 'Placeholders')}: '
              '${(_options['placeholders'] as Map).entries.map((e) => '${e.key} ${e.value}').join('  ·  ')}',
              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
          ),
          for (final part in ['header', 'footer'])
            _card(part == 'header' ? AppLocale.tr('الهيدر', 'Header') : AppLocale.tr('الفوتر', 'Footer'), [
              _field('${part}_right', AppLocale.tr('يمين', 'Right'), lines: 4),
              _field('${part}_center', AppLocale.tr('وسط', 'Centre'), lines: 4),
              _field('${part}_left', AppLocale.tr('يسار', 'Left'), lines: 4),
              _color('${part}_color', AppLocale.tr('لون الكتابة', 'Text colour')),
              _field('${part}_size', AppLocale.tr('حجم الخط', 'Font size')),
              if (part == 'header') _color('header_bg', AppLocale.tr('لون الخلفية', 'Background')),
              if (part == 'header') _switch('header_title_first', AppLocale.tr('السطر الأول عنوان كبير', 'First line as title')),
            ]),
          _card(AppLocale.tr('عناوين الفاتورة', 'Invoice labels'), [
            for (final label in (_options['labels'] as Map).entries) _field(label.key, '${label.value}'),
          ]),
        ]),
      ),
    ]);
  }

  Widget _card(String title, List<Widget> children) => Card(
        margin: const EdgeInsets.only(bottom: 12),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
            const SizedBox(height: 12),
            Wrap(spacing: 12, runSpacing: 12, children: children),
          ]),
        ),
      );

  Widget _field(String name, String label, {int lines = 1}) => SizedBox(
        width: 260,
        child: TextField(
          controller: _controller(name),
          maxLines: lines,
          decoration: InputDecoration(labelText: label, border: const OutlineInputBorder(), alignLabelWithHint: true),
        ),
      );

  Widget _dropdown(String name, String label, dynamic choices) => SizedBox(
        width: 260,
        child: DropdownButtonFormField<String>(
          key: ValueKey('$_key-$name-${_settings[name]}'),
          initialValue: '${_settings[name]}',
          isExpanded: true,
          decoration: InputDecoration(labelText: label, border: const OutlineInputBorder()),
          items: [
            for (final choice in (choices as Map).entries)
              DropdownMenuItem(value: '${choice.key}', child: Text('${choice.value}')),
          ],
          onChanged: (value) => _settings[name] = value,
        ),
      );

  Widget _switch(String name, String label) => SizedBox(
        width: 260,
        child: SwitchListTile(
          title: Text(label, style: const TextStyle(fontSize: 13)),
          value: _settings[name] == true,
          onChanged: (value) => setState(() => _settings[name] = value),
        ),
      );

  /// ألوان جاهزة مع إمكانية كتابة رمز أي لون
  Widget _color(String name, String label) => SizedBox(
        width: 260,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          TextField(
            controller: _controller(name),
            textDirection: TextDirection.ltr,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(
              labelText: label,
              border: const OutlineInputBorder(),
              prefixIcon: Icon(Icons.square_rounded, color: _parse(_controller(name).text)),
            ),
          ),
          const SizedBox(height: 6),
          Wrap(spacing: 4, runSpacing: 4, children: [
            for (final hex in _colors)
              InkWell(
                onTap: () => setState(() => _controller(name).text = hex),
                child: Container(
                  width: 18,
                  height: 18,
                  decoration: BoxDecoration(color: _parse(hex), border: Border.all(color: const Color(0xFF94A3B8))),
                ),
              ),
          ]),
        ]),
      );

  Color _parse(String hex) {
    final value = int.tryParse(hex.replaceFirst('#', ''), radix: 16);
    return value == null || hex.length != 7 ? const Color(0x00000000) : Color(0xFF000000 | value);
  }
}
