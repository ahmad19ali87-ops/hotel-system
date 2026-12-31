// ============================================================================
// GUEST TOOLS: اختيار نزيل مسجل، مرافقو الغرفة، وثائق النزيل وطباعة بطاقته
// ============================================================================
import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import 'main.dart';

Map<String, String> _headers({bool json = false}) => {
      'Authorization': 'Bearer ${AppState.token}',
      'Accept': 'application/json',
      if (json) 'Content-Type': 'application/json',
    };

Map<String, dynamic> _decode(http.Response res) {
  try {
    final body = jsonDecode(res.body);
    if (body is Map<String, dynamic>) return body;
  } catch (_) {}
  return {};
}

void _notify(BuildContext context, String message, {bool error = false}) {
  if (!context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message), backgroundColor: error ? Colors.red : Colors.green));
}

String _connectionError() => AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.');

String guestSubtitle(Map<String, dynamic> g) {
  final parts = [g['phone'], g['id_number'] ?? g['national_id'], g['email'], g['nationality']];
  return parts.where((p) => p != null && p.toString().isNotEmpty).join('  •  ');
}

/// يعيد النزيل المختار (أو المسجل حديثاً)، أو null عند الإلغاء.
Future<Map<String, dynamic>?> pickGuest(BuildContext context, {Set<int> exclude = const {}, String? title}) {
  return showDialog<Map<String, dynamic>>(
    context: context,
    builder: (ctx) => GuestPickerDialog(exclude: exclude, title: title),
  );
}

class GuestPickerDialog extends StatefulWidget {
  final Set<int> exclude;
  final String? title;
  const GuestPickerDialog({super.key, this.exclude = const {}, this.title});

  @override
  State<GuestPickerDialog> createState() => _GuestPickerDialogState();
}

class _GuestPickerDialogState extends State<GuestPickerDialog> {
  final _searchCtrl = TextEditingController();
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _idCtrl = TextEditingController();
  Timer? _debounce;
  List<dynamic> _results = [];
  bool _loading = true;
  bool _adding = false;
  bool _saving = false;
  String? _error;
  int _request = 0;

  @override
  void initState() {
    super.initState();
    _search('');
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchCtrl.dispose();
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _idCtrl.dispose();
    super.dispose();
  }

  Future<void> _search(String q) async {
    final current = ++_request;
    setState(() {
      _loading = true;
      _error = null;
    });
    List<dynamic> results = [];
    String? error;
    try {
      final res = await http.get(Uri.parse('${AppState.apiUrl}/staff/guests?q=${Uri.encodeQueryComponent(q.trim())}'), headers: _headers());
      final body = _decode(res);
      if (res.statusCode == 200) {
        final raw = body['data'];
        results = (raw is Map ? raw['data'] : raw) ?? [];
      } else {
        error = body['message']?.toString() ?? _connectionError();
      }
    } catch (_) {
      error = _connectionError();
    }
    // تجاهل نتيجة بحث أقدم وصلت متأخرة
    if (!mounted || current != _request) return;
    setState(() {
      _results = results.where((g) => !widget.exclude.contains(g['id'])).toList();
      _error = error;
      _loading = false;
    });
  }

  Future<void> _create() async {
    if (_nameCtrl.text.trim().isEmpty) return;
    setState(() => _saving = true);
    try {
      final res = await http.post(
        Uri.parse('${AppState.apiUrl}/staff/guests'),
        headers: _headers(json: true),
        body: jsonEncode({
          'name': _nameCtrl.text.trim(),
          if (_phoneCtrl.text.trim().isNotEmpty) 'phone': _phoneCtrl.text.trim(),
          if (_idCtrl.text.trim().isNotEmpty) 'id_number': _idCtrl.text.trim(),
        }),
      );
      final body = _decode(res);
      if (!mounted) return;
      if (res.statusCode == 200 && body['guest'] is Map) {
        Navigator.pop(context, AppState.safeMap(body['guest']));
        return;
      }
      _notify(context, body['message']?.toString() ?? _connectionError(), error: true);
    } catch (_) {
      if (mounted) _notify(context, _connectionError(), error: true);
    }
    if (mounted) setState(() => _saving = false);
  }

  Widget _field(TextEditingController ctrl, String label, IconData icon) => Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: TextField(
          controller: ctrl,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon), border: const OutlineInputBorder()),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: AppLocale.direction,
      child: AlertDialog(
        title: Text(widget.title ?? AppLocale.tr('اختيار نزيل', 'Choose a guest'), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
        content: SizedBox(
          width: 500,
          height: 420,
          child: _adding
              ? ListView(
                  children: [
                    const SizedBox(height: 6),
                    _field(_nameCtrl, AppLocale.tr('اسم النزيل الكامل *', 'Guest full name *'), Icons.badge_outlined),
                    _field(_phoneCtrl, AppLocale.tr('رقم الهاتف', 'Phone number'), Icons.phone_outlined),
                    _field(_idCtrl, AppLocale.tr('رقم الهوية / الجواز', 'ID / passport number'), Icons.credit_card_outlined),
                  ],
                )
              : Column(
                  children: [
                    TextField(
                      controller: _searchCtrl,
                      autofocus: true,
                      decoration: InputDecoration(
                        labelText: AppLocale.tr('ابحث بالاسم أو الهاتف أو البريد أو رقم الهوية', 'Search by name, phone, email or ID number'),
                        prefixIcon: const Icon(Icons.search),
                        border: const OutlineInputBorder(),
                      ),
                      onChanged: (v) {
                        _debounce?.cancel();
                        _debounce = Timer(const Duration(milliseconds: 400), () => _search(v));
                      },
                    ),
                    const SizedBox(height: 8),
                    Expanded(
                      child: _loading
                          ? const Center(child: CircularProgressIndicator())
                          : _error != null
                              ? Center(child: Text(_error!, style: const TextStyle(color: Colors.red)))
                              : _results.isEmpty
                                  ? Center(child: Text(AppLocale.tr('لا يوجد نزيل مطابق.', 'No matching guest.')))
                                  : ListView.separated(
                                      itemCount: _results.length,
                                      separatorBuilder: (_, _) => const Divider(height: 1),
                                      itemBuilder: (_, i) {
                                        final g = AppState.safeMap(_results[i]);
                                        return ListTile(
                                          leading: const CircleAvatar(child: Icon(Icons.person)),
                                          title: Text('${g['name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                                          subtitle: Text(guestSubtitle(g)),
                                          onTap: () => Navigator.pop(context, g),
                                        );
                                      },
                                    ),
                    ),
                  ],
                ),
        ),
        actions: [
          TextButton.icon(
            onPressed: () => setState(() {
              _adding = !_adding;
              if (_adding && _nameCtrl.text.isEmpty) _nameCtrl.text = _searchCtrl.text.trim();
            }),
            icon: Icon(_adding ? Icons.search : Icons.person_add_alt_1, size: 18),
            label: Text(_adding ? AppLocale.tr('العودة للبحث', 'Back to search') : AppLocale.tr('تسجيل نزيل جديد', 'Register a new guest')),
          ),
          TextButton(onPressed: () => Navigator.pop(context), child: Text(AppLocale.tr('إلغاء', 'Cancel'))),
          if (_adding)
            ElevatedButton(
              onPressed: _saving || _nameCtrl.text.trim().isEmpty ? null : _create,
              child: Text(AppLocale.tr('حفظ واختيار', 'Save and choose')),
            ),
        ],
      ),
    );
  }
}

/// مرافقو غرفة محجوزة أو مشغولة.
class BookingGuestsDialog extends StatefulWidget {
  final int bookingId;
  final VoidCallback? onChanged;
  const BookingGuestsDialog({super.key, required this.bookingId, this.onChanged});

  @override
  State<BookingGuestsDialog> createState() => _BookingGuestsDialogState();
}

class _BookingGuestsDialogState extends State<BookingGuestsDialog> {
  Map<String, dynamic>? _data;
  String? _error;
  bool _busy = false;

  String get _base => '${AppState.apiUrl}/staff/bookings/${widget.bookingId}/guests';

  @override
  void initState() {
    super.initState();
    _run(() => http.get(Uri.parse(_base), headers: _headers()));
  }

  Future<void> _run(Future<http.Response> Function() request, {bool changes = false}) async {
    setState(() => _busy = true);
    try {
      final res = await request();
      final body = _decode(res);
      if (!mounted) return;
      if (res.statusCode == 200) {
        setState(() {
          _data = body;
          _error = null;
        });
        if (changes) {
          widget.onChanged?.call();
          _notify(context, body['message']?.toString() ?? '');
        }
      } else {
        final message = body['message']?.toString() ?? _connectionError();
        setState(() => _error = _data == null ? message : null);
        _notify(context, message, error: true);
      }
    } catch (_) {
      if (mounted) setState(() => _error = _connectionError());
    }
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _add() async {
    final data = _data!;
    final exclude = <int>{
      if (data['primary'] != null) data['primary']['id'] as int,
      for (final c in (data['companions'] as List)) c['id'] as int,
    };
    final guest = await pickGuest(context, exclude: exclude, title: AppLocale.tr('إضافة مرافق إلى الغرفة', 'Add a companion to the room'));
    if (guest == null || !mounted) return;
    await _run(() => http.post(Uri.parse(_base), headers: _headers(json: true), body: jsonEncode({'guest_id': guest['id']})), changes: true);
  }

  Widget _tile(Map<String, dynamic> g, {required bool primary}) {
    final id = g['id'] as int;
    final owner = AppState.isReadOnlyOwner();
    return ListTile(
      leading: CircleAvatar(child: Icon(primary ? Icons.star : Icons.person)),
      title: Text('${g['name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
      subtitle: Text([if (primary) AppLocale.tr('صاحب الحجز', 'Booking holder'), guestSubtitle(g)].where((s) => s.isNotEmpty).join('  •  ')),
      trailing: owner
          ? null
          : Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                IconButton(
                  tooltip: AppLocale.tr('الوثائق والطباعة', 'Documents and printing'),
                  icon: const Icon(Icons.folder_shared_outlined),
                  onPressed: () => showDialog(context: context, builder: (_) => GuestDocumentsDialog(guestId: id, guestName: '${g['name']}')),
                ),
                if (!primary)
                  IconButton(
                    tooltip: AppLocale.tr('إزالة من الغرفة', 'Remove from the room'),
                    icon: const Icon(Icons.person_remove_outlined, color: Colors.red),
                    onPressed: _busy ? null : () => _run(() => http.delete(Uri.parse('$_base/$id'), headers: _headers()), changes: true),
                  ),
              ],
            ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    final companions = data == null ? const [] : data['companions'] as List;

    return Directionality(
      textDirection: AppLocale.direction,
      child: AlertDialog(
        title: Text(
          AppLocale.tr('نزلاء الغرفة ${data?['room_number'] ?? ''}', 'Guests of room ${data?['room_number'] ?? ''}'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        content: SizedBox(
          width: 520,
          height: 360,
          child: data == null
              ? Center(child: _error != null ? Text(_error!, style: const TextStyle(color: Colors.red)) : const CircularProgressIndicator())
              : ListView(
                  children: [
                    if (data['primary'] != null) _tile(AppState.safeMap(data['primary']), primary: true),
                    for (final c in companions) _tile(AppState.safeMap(c), primary: false),
                    if (companions.isEmpty)
                      Padding(
                        padding: const EdgeInsets.all(16),
                        child: Text(AppLocale.tr('لا يوجد مرافقون بعد.', 'No companions yet.'), textAlign: TextAlign.center),
                      ),
                  ],
                ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: Text(AppLocale.tr('إغلاق', 'Close'))),
          if (!AppState.isReadOnlyOwner())
            ElevatedButton.icon(
              onPressed: data == null || _busy ? null : _add,
              icon: const Icon(Icons.group_add_outlined, size: 18),
              label: Text(AppLocale.tr('إضافة مرافق', 'Add companion')),
            ),
        ],
      ),
    );
  }
}

/// نافذة Windows لاختيار ملفات (صور أو PDF).
Future<List<String>> pickDocumentFiles() async {
  const script = r'''
[System.Reflection.Assembly]::LoadWithPartialName("System.Windows.Forms") | Out-Null
$d = New-Object System.Windows.Forms.OpenFileDialog
$d.Filter = "Images and PDF|*.jpg;*.jpeg;*.png;*.webp;*.pdf"
$d.Multiselect = $true
if ($d.ShowDialog() -eq [System.Windows.Forms.DialogResult]::OK) {
    [Console]::OutputEncoding = [System.Text.Encoding]::UTF8
    $d.FileNames | ForEach-Object { Write-Output $_ }
}
''';
  final res = await Process.run('powershell', ['-NoProfile', '-STA', '-Command', script], stdoutEncoding: utf8);
  if (res.exitCode != 0) return [];
  return (res.stdout as String).split(RegExp(r'[\r\n]+')).map((s) => s.trim()).where((s) => s.isNotEmpty).toList();
}

/// يفتح ملفاً مؤقتاً ثم يحذفه بعد دقائق حتى لا تبقى بيانات الهوية على الجهاز.
Future<void> _openTemporary(String name, List<int> bytes) async {
  final dir = await Directory.systemTemp.createTemp('hotel_doc_');
  final file = File('${dir.path}${Platform.pathSeparator}$name');
  await file.writeAsBytes(bytes, flush: true);
  await NativePrintAndSaveService.openFile(file.path);
  Timer(const Duration(minutes: 5), () {
    try {
      dir.deleteSync(recursive: true);
    } catch (_) {}
  });
}

Future<void> printGuestCard(BuildContext context, int guestId, {required bool withDocuments}) async {
  try {
    final uri = Uri.parse('${AppState.apiUrl}/staff/guests/$guestId/print?lang=${AppLocale.isArabic ? 'ar' : 'en'}&documents=${withDocuments ? 1 : 0}');
    final res = await http.get(uri, headers: _headers());
    if (res.statusCode != 200) {
      if (context.mounted) _notify(context, _decode(res)['message']?.toString() ?? AppLocale.tr('تعذر تجهيز الطباعة.', 'Could not prepare the print page.'), error: true);
      return;
    }
    await _openTemporary('guest_$guestId.html', res.bodyBytes);
  } catch (_) {
    if (context.mounted) _notify(context, _connectionError(), error: true);
  }
}

/// وثائق النزيل (هوية/جواز): رفع وعرض وحذف، مع طباعة بطاقته.
class GuestDocumentsDialog extends StatefulWidget {
  final int guestId;
  final String guestName;
  const GuestDocumentsDialog({super.key, required this.guestId, required this.guestName});

  @override
  State<GuestDocumentsDialog> createState() => _GuestDocumentsDialogState();
}

class _GuestDocumentsDialogState extends State<GuestDocumentsDialog> {
  List<dynamic>? _documents;
  String? _error;
  bool _busy = false;
  bool _printDocuments = true;

  String get _base => '${AppState.apiUrl}/staff/guests/${widget.guestId}';

  @override
  void initState() {
    super.initState();
    _apply(() => http.get(Uri.parse(_base), headers: _headers()));
  }

  Future<void> _apply(Future<http.Response> Function() request) async {
    setState(() => _busy = true);
    try {
      final res = await request();
      final body = _decode(res);
      if (!mounted) return;
      if (res.statusCode == 200) {
        setState(() {
          _documents = body['documents'] ?? [];
          _error = null;
        });
        if (body['message'] != null) _notify(context, body['message'].toString());
      } else {
        final message = body['message']?.toString() ?? _connectionError();
        setState(() => _error = _documents == null ? message : null);
        _notify(context, message, error: true);
      }
    } catch (_) {
      if (mounted) {
        setState(() => _error = _connectionError());
        _notify(context, _connectionError(), error: true);
      }
    }
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _upload() async {
    final paths = await pickDocumentFiles();
    if (paths.isEmpty || !mounted) return;
    await _apply(() async {
      final request = http.MultipartRequest('POST', Uri.parse('$_base/attachments'))..headers.addAll(_headers());
      for (final path in paths) {
        request.files.add(await http.MultipartFile.fromPath('attachments[]', path));
      }
      return http.Response.fromStream(await request.send());
    });
  }

  Future<void> _open(String name) async {
    // اسم الملف يأتي من الخادم: لا نقبل إلا اسماً بسيطاً بامتداد معروف
    if (!RegExp(r'^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp|pdf)$', caseSensitive: false).hasMatch(name)) return;
    try {
      final res = await http.get(Uri.parse('$_base/attachments/$name'), headers: _headers());
      if (res.statusCode == 200) {
        await _openTemporary(name, res.bodyBytes);
      } else if (mounted) {
        _notify(context, AppLocale.tr('تعذر فتح الملف.', 'Could not open the file.'), error: true);
      }
    } catch (_) {
      if (mounted) _notify(context, _connectionError(), error: true);
    }
  }

  Future<void> _delete(String name) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: AlertDialog(
          title: Text(AppLocale.tr('حذف الملف؟', 'Delete the file?')),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(AppLocale.tr('إلغاء', 'Cancel'))),
            TextButton(onPressed: () => Navigator.pop(ctx, true), child: Text(AppLocale.tr('حذف', 'Delete'), style: const TextStyle(color: Colors.red))),
          ],
        ),
      ),
    );
    if (ok == true) await _apply(() => http.delete(Uri.parse('$_base/attachments/$name'), headers: _headers()));
  }

  @override
  Widget build(BuildContext context) {
    final documents = _documents;

    return Directionality(
      textDirection: AppLocale.direction,
      child: AlertDialog(
        title: Text(
          AppLocale.tr('وثائق النزيل: ${widget.guestName}', 'Documents: ${widget.guestName}'),
          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        content: SizedBox(
          width: 500,
          height: 380,
          child: Column(
            children: [
              if (_busy) const LinearProgressIndicator(),
              Expanded(
                child: documents == null
                    ? Center(child: Text(_error ?? AppLocale.tr('جار التحميل...', 'Loading...')))
                    : documents.isEmpty
                        ? Center(child: Text(AppLocale.tr('لم يُرفع أي ملف بعد (صورة الهوية أو الجواز).', 'No files yet (ID card or passport image).')))
                        : ListView.builder(
                            itemCount: documents.length,
                            itemBuilder: (_, i) {
                              final d = AppState.safeMap(documents[i]);
                              final name = '${d['name']}';
                              final isPdf = d['type'] == 'pdf';
                              return ListTile(
                                leading: Icon(isPdf ? Icons.picture_as_pdf : Icons.image_outlined),
                                title: Text(AppLocale.tr('وثيقة ${i + 1} (${d['type']})', 'Document ${i + 1} (${d['type']})')),
                                onTap: () => _open(name),
                                trailing: IconButton(
                                  tooltip: AppLocale.tr('حذف', 'Delete'),
                                  icon: const Icon(Icons.delete_outline, color: Colors.red),
                                  onPressed: _busy ? null : () => _delete(name),
                                ),
                              );
                            },
                          ),
              ),
              CheckboxListTile(
                value: _printDocuments,
                onChanged: (v) => setState(() => _printDocuments = v ?? true),
                title: Text(AppLocale.tr('طباعة صور الوثائق مع البطاقة', 'Print document images with the card'), style: const TextStyle(fontSize: 12)),
                subtitle: Text(AppLocale.tr('ملفات PDF تُطبع من فتحها مباشرة', 'Print PDF files by opening them'), style: const TextStyle(fontSize: 11)),
                controlAffinity: ListTileControlAffinity.leading,
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: Text(AppLocale.tr('إغلاق', 'Close'))),
          OutlinedButton.icon(
            onPressed: () => printGuestCard(context, widget.guestId, withDocuments: _printDocuments),
            icon: const Icon(Icons.print_outlined, size: 18),
            label: Text(AppLocale.tr('طباعة النزيل وإقاماته', 'Print guest and stays')),
          ),
          ElevatedButton.icon(
            onPressed: documents == null || _busy ? null : _upload,
            icon: const Icon(Icons.upload_file, size: 18),
            label: Text(AppLocale.tr('رفع ملفات', 'Upload files')),
          ),
        ],
      ),
    );
  }
}
