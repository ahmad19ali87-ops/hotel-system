import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:google_sign_in/google_sign_in.dart';

/// Arabic is the default; the choice is remembered on the device.
class AppLocale {
  static final ValueNotifier<String> notifier = ValueNotifier<String>('ar');
  static bool get isAr => notifier.value == 'ar';
  static TextDirection get direction => isAr ? TextDirection.rtl : TextDirection.ltr;

  static String tr(String ar, String en) => isAr ? ar : en;

  static Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      notifier.value = prefs.getString('language') == 'en' ? 'en' : 'ar';
    } catch (_) {}
  }

  static Future<void> set(String lang) async {
    notifier.value = lang;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('language', lang);
    } catch (_) {}
  }

  static const Map<String, String> _data = {
    'دمشق': 'Damascus', 'ريف دمشق': 'Rif Dimashq', 'اللاذقية': 'Latakia', 'طرطوس': 'Tartus',
    'حلب': 'Aleppo', 'حمص': 'Homs', 'حماة': 'Hama', 'السويداء': 'As-Suwayda', 'درعا': 'Daraa',
    'القنيطرة': 'Quneitra', 'دير الزور': 'Deir ez-Zor', 'الحسكة': 'Al-Hasakah', 'الرقة': 'Raqqa',
    'إدلب': 'Idlib', 'سوري': 'Syrian',
  };

  /// Server values stay Arabic; only what is shown gets translated.
  static String data(dynamic value) => isAr ? '$value' : (_data['$value'] ?? '$value');

  static String role(dynamic role) =>
      (role == null || role == 'guest') ? tr('نزيل', 'Guest') : '$role';

  static String status(dynamic status, dynamic label) {
    if (isAr) return '${label ?? ''}';
    const en = {
      'pending': 'Pending review', 'confirmed': 'Confirmed', 'checked_in': 'Staying now',
      'checked_out': 'Completed', 'cancelled': 'Cancelled',
      'new': 'New', 'in_progress': 'In progress', 'closed': 'Resolved',
    };
    return en[status] ?? '${label ?? ''}';
  }
}

void main() => http.runWithClient(() async {
  WidgetsFlutterBinding.ensureInitialized();
  await AppLocale.load();
  await MobileState.loadSession();
  await MobileNotificationService.init();
  runApp(const HotelMobileApp());
}, _LanguageClient.new);

/// Tells the server which language to answer in, on every request.
class _LanguageClient extends http.BaseClient {
  final http.Client _inner = http.Client();

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) {
    request.headers['X-App-Language'] = AppLocale.notifier.value;
    return _inner.send(request);
  }

  @override
  void close() => _inner.close();
}

// Background & Local Push Notifications Service (Outside App)
class MobileNotificationService {
  static final FlutterLocalNotificationsPlugin _notificationsPlugin = FlutterLocalNotificationsPlugin();
  static final Set<int> _knownNotifIds = {};
  static final Set<int> _knownMsgIds = {};
  static Timer? _pollingTimer;

  static Future<void> init() async {
    // Phone notifications exist only in the Android build; the web build keeps the in-app list.
    if (!kIsWeb) await _initPlugin();
    _startBackgroundPolling();
  }

  static Future<void> _initPlugin() async {
    const AndroidInitializationSettings initializationSettingsAndroid =
        AndroidInitializationSettings('@mipmap/ic_launcher');

    const InitializationSettings initializationSettings = InitializationSettings(
      android: initializationSettingsAndroid,
    );

    await _notificationsPlugin.initialize(settings: initializationSettings);

    try {
      await _notificationsPlugin
          .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
          ?.requestNotificationsPermission();
    } catch (_) {}
  }

  static void _startBackgroundPolling() {
    _pollingTimer?.cancel();
    _pollingTimer = Timer.periodic(const Duration(seconds: 15), (timer) async {
      if (MobileState.isLoggedIn) {
        await checkNewNotifications();
      }
    });
  }

  static Future<void> reset() async {
    _knownNotifIds.clear();
    _knownMsgIds.clear();
    try {
      await _notificationsPlugin.cancelAll();
    } catch (_) {}
  }

  static Future<void> checkNewNotifications() async {
    if (!MobileState.isLoggedIn) return;

    // 1. Fetch system & broadcast notifications
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/notifications?unread_only=1'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      await MobileState.expireIfUnauthorized(res);
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        final List<dynamic> notifs = body['data'] ?? [];
        MobileState.unreadNotificationsNotifier.value = notifs.length;
        for (final n in notifs) {
          final id = (n['id'] is num) ? (n['id'] as num).toInt() : 1;
          if (!_knownNotifIds.contains(id)) {
            _knownNotifIds.add(id);
            await showNotification(
              id: id,
              title: n['title'] ?? AppLocale.tr('إشعار فندقي جديد 🛎️', 'New hotel notification 🛎️'),
              body: n['message'] ?? '',
            );
          }
        }
      }
    } catch (_) {}

    // 2. Fetch direct messages & conversations from hotels
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/chat/conversations'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        final List<dynamic> convs = body['data'] ?? [];
        int totalUnread = 0;
        for (final c in convs) {
          final unread = (c['unread_count'] is num) ? (c['unread_count'] as num).toInt() : 0;
          totalUnread += unread;
          final lastId = (c['last_message_id'] is num)
              ? (c['last_message_id'] as num).toInt()
              : (c['id'] is num ? (c['id'] as num).toInt() : 0);
          if (unread > 0 && lastId > 0 && !_knownMsgIds.contains(lastId)) {
            _knownMsgIds.add(lastId);
            await showNotification(
              id: 700000 + lastId,
              title: AppLocale.tr('رسالة جديدة من ${c['name']} 💬', 'New message from ${c['name']} 💬'),
              body: c['last_message'] ?? AppLocale.tr('أرسل لك رسالة جديدة', 'Sent you a new message'),
            );
          }
        }
        MobileState.unreadMessagesNotifier.value = totalUnread;
      }
    } catch (_) {}
  }

  static Future<void> showNotification({
    required int id,
    required String title,
    required String body,
    String? payload,
  }) async {
    if (kIsWeb) return;
    try {
      final AndroidNotificationDetails androidNotificationDetails = AndroidNotificationDetails(
        'hotel_notifications_channel',
        AppLocale.tr('تنبيهات الفندق والحجوزات', 'Hotel and booking alerts'),
        channelDescription: AppLocale.tr('تنبيهات حالة الحجز، العروض الخاصة، والرسائل المباشرة', 'Booking status, special offers and direct messages'),
        importance: Importance.max,
        priority: Priority.high,
        ticker: AppLocale.tr('تنبيه فندقي جديد', 'New hotel alert'),
        icon: '@mipmap/ic_launcher',
      );

      final NotificationDetails notificationDetails = NotificationDetails(
        android: androidNotificationDetails,
      );

      await _notificationsPlugin.show(
        id: id,
        title: title,
        body: body,
        notificationDetails: notificationDetails,
        payload: payload,
      );
    } catch (_) {}
  }
}

class HotelMobileApp extends StatelessWidget {
  const HotelMobileApp({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLocale.notifier,
      builder: (context, lang, _) => MaterialApp(
      key: ValueKey(lang),
      title: AppLocale.tr('بوابة حجز الفنادق - تطبيق الجوال', 'Hotel Booking Portal - Mobile App'),
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        fontFamily: 'Segoe UI',
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF003580), // Booking.com Navy
          primary: const Color(0xFF003580),
          secondary: const Color(0xFFFEBB02), // Booking.com Gold
          surface: Colors.white,
        ),
        scaffoldBackgroundColor: const Color(0xFFF5F7FA),
      ),
      home: Directionality(
        textDirection: AppLocale.direction,
        child: const MobileMainScreen(),
      ),
      ),
    );
  }
}

// Global Mobile State with Persistent Session Storage
class MobileState {
  static const String defaultProductionApiUrl = 'https://hotel.ahmadinsights.online/api';
  // Developers can point a build elsewhere with --dart-define=API_URL=...
  static const String apiUrl = String.fromEnvironment('API_URL', defaultValue: defaultProductionApiUrl);
  static String get siteUrl => apiUrl.replaceFirst(RegExp(r'/api/?$'), '');
  static String? token;
  /// Changes on every sign in / sign out so screens reload their data.
  static final ValueNotifier<int> sessionNotifier = ValueNotifier<int>(0);
  static Map<String, dynamic>? currentUser;

  static final ValueNotifier<int> unreadMessagesNotifier = ValueNotifier<int>(0);
  static final ValueNotifier<int> unreadNotificationsNotifier = ValueNotifier<int>(0);

  static bool get isLoggedIn => token != null && currentUser != null;

  static Future<void> loadSession() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('custom_api_url'); // no longer user-editable
      token = prefs.getString('auth_token');
      final userStr = prefs.getString('auth_user');
      if (userStr != null) {
        currentUser = jsonDecode(userStr);
      }
    } catch (_) {}
  }

  static Future<void> refreshProfile() async {
    if (token == null) return;
    try {
      final res = await http.get(
        Uri.parse('$apiUrl/profile'),
        headers: {
          'Authorization': 'Bearer $token',
          'Accept': 'application/json',
        },
      );
      await expireIfUnauthorized(res);
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (body['user'] != null) {
          currentUser = body['user'];
          final prefs = await SharedPreferences.getInstance();
          await prefs.setString('auth_user', jsonEncode(currentUser));
          if (body['user']['unread_messages'] is num) {
            unreadMessagesNotifier.value = (body['user']['unread_messages'] as num).toInt();
          }
          if (body['user']['unread_notifications'] is num) {
            unreadNotificationsNotifier.value = (body['user']['unread_notifications'] as num).toInt();
          }
        }
      }
    } catch (_) {}
  }

  static Future<void> saveSession(String newToken, Map<String, dynamic> user) async {
    final changed = token != newToken;
    token = newToken;
    currentUser = user;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('auth_token', newToken);
      await prefs.setString('auth_user', jsonEncode(user));
    } catch (_) {}
    if (changed) sessionNotifier.value++;
  }

  /// The server revokes the token after a sign in on another device or a password change.
  static Future<void> expireIfUnauthorized(http.Response res) async {
    if (res.statusCode == 401 && token != null) await clearSession();
  }

  static Future<void> logout() async {
    try {
      await http.post(
        Uri.parse('$apiUrl/auth/logout'),
        headers: {'Authorization': 'Bearer $token', 'Accept': 'application/json'},
      );
    } catch (_) {}
    await clearSession();
  }

  static Future<void> clearSession() async {
    token = null;
    currentUser = null;
    unreadMessagesNotifier.value = 0;
    unreadNotificationsNotifier.value = 0;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('auth_token');
      await prefs.remove('auth_user');
    } catch (_) {}
    await MobileNotificationService.reset();
    sessionNotifier.value++;
  }
}

class MobileMainScreen extends StatefulWidget {
  const MobileMainScreen({super.key});

  @override
  State<MobileMainScreen> createState() => _MobileMainScreenState();
}

class _MobileMainScreenState extends State<MobileMainScreen> {
  int _currentNavIndex = 0;

  void _onSessionChanged() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    MobileState.sessionNotifier.removeListener(_onSessionChanged);
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    MobileState.sessionNotifier.addListener(_onSessionChanged);
    if (MobileState.isLoggedIn) {
      MobileState.refreshProfile();
      MobileNotificationService.checkNewNotifications();
    }
  }

  void _onLoginChanged() {
    if (MobileState.isLoggedIn) {
      MobileState.refreshProfile();
      MobileNotificationService.checkNewNotifications();
    }
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final screens = [
      ExploreScreen(onOpenAuth: _openAuthModal),
      const OffersScreen(),
      MyBookingsScreen(key: ValueKey('bookings-${MobileState.token}'), onOpenAuth: _openAuthModal),
      MessengerScreen(key: ValueKey('chat-${MobileState.token}'), onOpenAuth: _openAuthModal),
      ProfileScreen(onOpenAuth: _openAuthModal, onLoginChanged: _onLoginChanged),
    ];

    return Scaffold(
      body: IndexedStack(
        index: _currentNavIndex,
        children: screens,
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _currentNavIndex,
        onDestinationSelected: (idx) {
          setState(() => _currentNavIndex = idx);
        },
        backgroundColor: Colors.white,
        elevation: 8,
        indicatorColor: const Color(0xFFE6EFFD),
        destinations: [
          NavigationDestination(icon: Icon(Icons.search), label: AppLocale.tr('استكشاف', 'Explore')),
          NavigationDestination(icon: Icon(Icons.local_offer_outlined), label: AppLocale.tr('العروض', 'Offers')),
          NavigationDestination(icon: Icon(Icons.calendar_month_outlined), label: AppLocale.tr('حجوزاتي', 'My bookings')),
          ValueListenableBuilder<int>(
            valueListenable: MobileState.unreadMessagesNotifier,
            builder: (ctx, unreadCount, _) => NavigationDestination(
              icon: Badge.count(
                count: unreadCount,
                isLabelVisible: unreadCount > 0,
                backgroundColor: Colors.redAccent,
                child: const Icon(Icons.chat_bubble_outline),
              ),
              selectedIcon: Badge.count(
                count: unreadCount,
                isLabelVisible: unreadCount > 0,
                backgroundColor: Colors.redAccent,
                child: const Icon(Icons.chat_bubble),
              ),
              label: AppLocale.tr('الرسائل', 'Messages'),
            ),
          ),
          NavigationDestination(icon: Icon(Icons.person_outline), label: AppLocale.tr('حسابي', 'Account')),
        ],
      ),
    );
  }

  void _openAuthModal() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: AuthBottomSheet(onSuccess: () {
          Navigator.pop(ctx);
          _onLoginChanged();
        }),
      ),
    );
  }
}

// ============================================================================
// 1. EXPLORE SCREEN (Booking.com style UX)
// ============================================================================
class ExploreScreen extends StatefulWidget {
  final VoidCallback onOpenAuth;
  const ExploreScreen({super.key, required this.onOpenAuth});

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  final _searchCtrl = TextEditingController();
  final _scrollController = ScrollController();
  String _selectedCity = '';
  String _selectedAmenity = '';
  String _sortBy = 'default';
  DateTime? _checkInDate;
  DateTime? _checkOutDate;
  int _unreadCount = 0;
  bool _isLoading = true;
  List<dynamic> _hotels = [];
  List<dynamic> _destinations = [];
  List<dynamic> _banners = [];

  static const List<String> _syrianProvinces = [
    'دمشق',
    'ريف دمشق',
    'اللاذقية',
    'طرطوس',
    'حلب',
    'حمص',
    'حماة',
    'السويداء',
    'درعا',
    'القنيطرة',
    'دير الزور',
    'الحسكة',
    'الرقة',
    'إدلب',
  ];

  @override
  void dispose() {
    _searchCtrl.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _fetchDestinations();
    _fetchBanners();
    _fetchHotels();
    _fetchUnreadNotifications();
  }

  Future<void> _fetchUnreadNotifications() async {
    if (!MobileState.isLoggedIn) return;
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/notifications'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          setState(() {
            _unreadCount = body['unread_count'] ?? 0;
          });
        }
      }
    } catch (_) {}
  }

  Future<void> _fetchDestinations() async {
    try {
      final res = await http.get(Uri.parse('${MobileState.apiUrl}/destinations'));
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _destinations = body['data'] ?? []);
      }
    } catch (_) {}
  }

  Future<void> _fetchBanners() async {
    try {
      final res = await http.get(Uri.parse('${MobileState.apiUrl}/app-banners'));
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _banners = body['data'] ?? []);
      }
    } catch (_) {}
  }

  String _formatDate(DateTime d) {
    return '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
  }

  String _formatDateArabic(DateTime d) {
    final months = [
      AppLocale.tr('كانون الثاني', 'January'), AppLocale.tr('شباط', 'February'), AppLocale.tr('آذار', 'March'), AppLocale.tr('نيسان', 'April'), AppLocale.tr('أيار', 'May'), AppLocale.tr('حزيران', 'June'),
      AppLocale.tr('تموز', 'July'), AppLocale.tr('آب', 'August'), AppLocale.tr('أيلول', 'September'), AppLocale.tr('تشرين الأول', 'October'), AppLocale.tr('تشرين الثاني', 'November'), AppLocale.tr('كانون الأول', 'December')
    ];
    return '${d.day} ${months[d.month - 1]}';
  }

  Future<void> _pickBookingDates() async {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final firstDate = today;
    final lastDate = today.add(const Duration(days: 365));
    final initialRange = DateTimeRange(
      start: (_checkInDate != null && !_checkInDate!.isBefore(today)) ? DateTime(_checkInDate!.year, _checkInDate!.month, _checkInDate!.day) : today,
      end: (_checkOutDate != null && !_checkOutDate!.isBefore(today)) ? DateTime(_checkOutDate!.year, _checkOutDate!.month, _checkOutDate!.day) : today.add(const Duration(days: 2)),
    );

    final picked = await showDateRangePicker(
      context: context,
      firstDate: firstDate,
      lastDate: lastDate,
      initialDateRange: initialRange,
      helpText: AppLocale.tr('اختر تاريخ الوصول وتاريخ المغادرة', 'Select arrival and departure dates'),
      cancelText: AppLocale.tr('إلغاء', 'Cancel'),
      confirmText: AppLocale.tr('تطبيق الفلتر', 'Apply filter'),
      saveText: AppLocale.tr('تأكيد', 'Confirm'),
      builder: (context, child) {
        return Theme(
          data: Theme.of(context).copyWith(
            colorScheme: const ColorScheme.light(
              primary: Color(0xFF003580),
              onPrimary: Colors.white,
              surface: Colors.white,
              onSurface: Color(0xFF0F172A),
              secondary: Color(0xFFFEBB02),
            ),
          ),
          child: Directionality(
            textDirection: AppLocale.direction,
            child: child!,
          ),
        );
      },
    );

    if (picked != null) {
      setState(() {
        _checkInDate = picked.start;
        _checkOutDate = picked.end;
      });
      _fetchHotels();
    }
  }

  void _selectProvince(String prov) {
    setState(() {
      if (_selectedCity == prov) {
        _selectedCity = '';
      } else {
        _selectedCity = prov;
      }
    });
    _fetchHotels();
    if (_selectedCity.isNotEmpty && _scrollController.hasClients) {
      Future.delayed(const Duration(milliseconds: 150), () {
        if (_scrollController.hasClients) {
          _scrollController.animateTo(
            490.0,
            duration: const Duration(milliseconds: 400),
            curve: Curves.easeOutCubic,
          );
        }
      });
    }
  }

  void _openProvinceSelector() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: Container(
          height: MediaQuery.of(context).size.height * 0.75,
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
          ),
          child: Column(
            children: [
              Container(
                margin: const EdgeInsets.only(top: 10, bottom: 8),
                width: 40,
                height: 4,
                decoration: BoxDecoration(
                  color: Colors.grey.shade300,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Row(
                      children: [
                        Icon(Icons.location_city, color: Color(0xFF003580)),
                        SizedBox(width: 8),
                        Text(
                          AppLocale.tr('تحديد المحافظة والوجهة', 'Choose governorate and destination'),
                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                        ),
                      ],
                    ),
                    IconButton(
                      icon: const Icon(Icons.close),
                      onPressed: () => Navigator.pop(ctx),
                    ),
                  ],
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: CircleAvatar(
                  backgroundColor: _selectedCity.isEmpty ? const Color(0xFF003580) : const Color(0xFFF1F5F9),
                  child: Icon(
                    Icons.map,
                    color: _selectedCity.isEmpty ? Colors.white : const Color(0xFF003580),
                    size: 20,
                  ),
                ),
                title: Text(AppLocale.tr('جميع المحافظات السورية', 'All Syrian governorates'), style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(AppLocale.tr('عرض جميع الفنادق والمنتجعات دون تصفية', 'Show all hotels and resorts without filtering'), style: TextStyle(fontSize: 11)),
                trailing: _selectedCity.isEmpty
                    ? const Icon(Icons.check_circle, color: Color(0xFF003580))
                    : null,
                onTap: () {
                  Navigator.pop(ctx);
                  _selectProvince('');
                },
              ),
              const Divider(height: 1),
              Expanded(
                child: ListView.separated(
                  itemCount: _syrianProvinces.length,
                  separatorBuilder: (c, i) => const Divider(height: 1, indent: 64),
                  itemBuilder: (ctx, idx) {
                    final prov = _syrianProvinces[idx];
                    final isSel = _selectedCity == prov;
                    final dest = _destinations.firstWhere(
                      (d) => d['name'] == prov,
                      orElse: () => null,
                    );
                    final count = dest != null ? (dest['count'] ?? 0) : null;

                    return ListTile(
                      leading: CircleAvatar(
                        backgroundColor: isSel ? const Color(0xFF003580) : const Color(0xFFF1F5F9),
                        child: Text(
                          AppLocale.data(prov).characters.take(1).toString(),
                          style: TextStyle(
                            color: isSel ? Colors.white : const Color(0xFF003580),
                            fontWeight: FontWeight.bold,
                          ),
                        ),
                      ),
                      title: Text(
                        AppLocale.tr('محافظة $prov', '${AppLocale.data(prov)} Governorate'),
                        style: TextStyle(
                          fontWeight: isSel ? FontWeight.bold : FontWeight.w500,
                          color: isSel ? const Color(0xFF003580) : const Color(0xFF0F172A),
                        ),
                      ),
                      subtitle: count != null ? Text(AppLocale.tr('$count أماكن إقامة متوفرة', '$count places to stay available'), style: const TextStyle(fontSize: 11)) : null,
                      trailing: isSel
                          ? const Icon(Icons.check_circle, color: Color(0xFF003580))
                          : const Icon(Icons.arrow_back_ios_new, size: 14, color: Colors.grey),
                      onTap: () {
                        Navigator.pop(ctx);
                        _selectProvince(prov);
                      },
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _openComplaintsSheet() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: ComplaintsBottomSheet(
          hotels: _hotels,
          onOpenAuth: widget.onOpenAuth,
        ),
      ),
    );
  }

  void _openNotificationsSheet() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: NotificationsBottomSheet(
          onOpenAuth: widget.onOpenAuth,
          onUpdated: _fetchUnreadNotifications,
        ),
      ),
    );
  }

  Future<void> _fetchHotels() async {
    setState(() => _isLoading = true);
    try {
      final uri = Uri.parse('${MobileState.apiUrl}/hotels').replace(queryParameters: {
        if (_searchCtrl.text.isNotEmpty) 'search': _searchCtrl.text.trim(),
        if (_selectedCity.isNotEmpty) 'province': _selectedCity,
        if (_selectedAmenity.isNotEmpty) 'amenity': _selectedAmenity,
        if (_sortBy != 'default') 'sort': _sortBy,
        if (_checkInDate != null) 'check_in': _formatDate(_checkInDate!),
        if (_checkOutDate != null) 'check_out': _formatDate(_checkOutDate!),
      });

      final res = await http.get(uri);
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _hotels = body['data']['data'] ?? []);
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  void _openSettingsMenu() {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
          ),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 44,
                height: 5,
                decoration: BoxDecoration(
                  color: Colors.grey.shade300,
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    AppLocale.tr('خيارات وإعدادات التطبيق', 'App options and settings'),
                    style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                  ),
                  IconButton(
                    onPressed: () => Navigator.pop(ctx),
                    icon: const Icon(Icons.close, color: Colors.grey),
                  ),
                ],
              ),
              const Divider(height: 20),
              ListTile(
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(color: Colors.blue.shade50, borderRadius: BorderRadius.circular(10)),
                  child: const Icon(Icons.language, color: Color(0xFF003580)),
                ),
                title: Text(AppLocale.tr('اللغة (Language)', 'اللغة (Language)'), style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(AppLocale.tr('العربية (افتراضي) / English', 'العربية / English'), style: TextStyle(fontSize: 12)),
                trailing: const Icon(Icons.chevron_left),
                onTap: () {
                  Navigator.pop(ctx);
                  _showLanguageDialog();
                },
              ),
              ListTile(
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(color: Colors.amber.shade50, borderRadius: BorderRadius.circular(10)),
                  child: const Icon(Icons.info_outline, color: Color(0xFFD97706)),
                ),
                title: Text(AppLocale.tr('حول التطبيق (About)', 'About the app'), style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(AppLocale.tr('إصدار التطبيق وبيانات المطور المهندس أحمد العلي', 'App version and developer: Eng. Ahmad Al-Ali'), style: TextStyle(fontSize: 12)),
                trailing: const Icon(Icons.chevron_left),
                onTap: () {
                  Navigator.pop(ctx);
                  _showAboutDialog();
                },
              ),
              ListTile(
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(color: Colors.green.shade50, borderRadius: BorderRadius.circular(10)),
                  child: const Icon(Icons.help_outline, color: Colors.green),
                ),
                title: Text(AppLocale.tr('مساعدة وتعليمات الاستخدام (Help)', 'Help and instructions'), style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(AppLocale.tr('شرح مفصل لطريقة الفلترة والحجز وميزات المنظومة', 'How filtering, booking and the app\'s features work'), style: TextStyle(fontSize: 12)),
                trailing: const Icon(Icons.chevron_left),
                onTap: () {
                  Navigator.pop(ctx);
                  _showHelpDialog();
                },
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showLanguageDialog() {
    showDialog(
      context: context,
      builder: (ctx) => SimpleDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        title: Text(AppLocale.tr('اختر لغة التطبيق', 'Choose app language')),
        children: [
          for (final (code, name) in const [('ar', 'العربية 🇸🇾'), ('en', 'English 🇬🇧')])
            ListTile(
              title: Text(name),
              trailing: AppLocale.notifier.value == code ? const Icon(Icons.check_circle, color: Color(0xFF003580)) : null,
              onTap: () {
                Navigator.pop(ctx);
                AppLocale.set(code);
              },
            ),
        ],
      ),
    );
  }

  void _showAboutDialog() {
    showDialog(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
          title: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(color: const Color(0x1A003580), borderRadius: BorderRadius.circular(12)),
                child: const Text('🏨', style: TextStyle(fontSize: 22)),
              ),
              const SizedBox(width: 10),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(AppLocale.tr('حول التطبيق', 'About the app'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF003580))),
                  Text(AppLocale.tr('بوابة حجز الفنادق الذكية', 'Smart hotel booking portal'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                ],
              ),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: const Color(0xFFF8FAFC),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Icon(Icons.verified, size: 18, color: Color(0xFF003580)),
                        SizedBox(width: 6),
                        Text(AppLocale.tr('رقم الإصدار: ', 'Version: '), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                        Text('v1.2.0 (Build 2026.10)', style: TextStyle(color: Color(0xFF003580), fontWeight: FontWeight.bold, fontSize: 13)),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(Icons.engineering, size: 18, color: Color(0xFFD97706)),
                        SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            AppLocale.tr('بناء وتطوير المهندس احمد العلي', 'Built and developed by Eng. Ahmad Al-Ali'),
                            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF0F172A)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        const Icon(Icons.email_outlined, size: 18, color: Colors.blueGrey),
                        const SizedBox(width: 6),
                        const Expanded(
                          child: Text(
                            'ahmad19ali87@gmail.com',
                            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF003580)),
                          ),
                        ),
                        InkWell(
                          onTap: () async {
                            final uri = Uri.parse('mailto:ahmad19ali87@gmail.com');
                            if (await canLaunchUrl(uri)) {
                              await launchUrl(uri);
                            }
                          },
                          child: const Padding(
                            padding: EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                            child: Icon(Icons.send, size: 16, color: Color(0xFF003580)),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              Text(
                AppLocale.tr('المنظومة السحابية المتكاملة لحجز الفنادق وتشغيل المنشآت السياحية في سوريا، تدعم استعراض الغرف الشاغرة بالتواريخ، والأسعار المزدوجة (ل.س / USD)، وتوجيه الخرائط والمحادثات المباشرة.', 'A cloud platform for booking hotels and running tourism properties in Syria: free rooms by date, prices in SYP and USD, map directions and direct chat.'),
                style: TextStyle(fontSize: 12, height: 1.5, color: Color(0xFF475569)),
              ),
            ],
          ),
          actions: [
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF003580),
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: () => Navigator.pop(ctx),
              child: Text(AppLocale.tr('حسناً', 'OK')),
            ),
          ],
        ),
      ),
    );
  }

  void _showHelpDialog() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: Container(
          height: MediaQuery.of(context).size.height * 0.85,
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
          ),
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.all(16),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Row(
                      children: [
                        Icon(Icons.help_outline, color: Color(0xFF003580), size: 24),
                        SizedBox(width: 8),
                        Text(
                          AppLocale.tr('دليل المساعدة واستخدام التطبيق', 'User guide'),
                          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                        ),
                      ],
                    ),
                    IconButton(onPressed: () => Navigator.pop(ctx), icon: const Icon(Icons.close)),
                  ],
                ),
              ),
              const Divider(height: 1),
              Expanded(
                child: ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    _buildHelpCard(
                      icon: '🔍',
                      title: AppLocale.tr('1. البحث وفلترة الغرف المتاحة بالتواريخ', '1. Searching and filtering free rooms by date'),
                      content: AppLocale.tr('من شريط البحث أعلى الشاشة الرئيسية، حدد تاريخ الوصول وتاريخ المغادرة ثم انقر "تطبيق الفلتر". سيقوم التطبيق باستبعاد جميع الغرف المحجوزة مسبقاً وعرض الغرف الشاغرة فقط لتلك المدة، وعند فتح الفندق ستظهر لك فقط الغرف القابلة للحجز وفق تاريخك.', 'In the search bar at the top of the home screen, choose your arrival and departure dates and tap "Apply filter". Booked rooms are excluded, and opening a hotel shows only the rooms you can book for your dates.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '💵',
                      title: AppLocale.tr('2. الأسعار المزدوجة (ل.س / USD)', '2. Dual prices (SYP / USD)'),
                      content: AppLocale.tr('تظهر أسعار الغرف بالليرة السورية أو الدولار الأمريكي أو كليهما، حسب ما يحدده كل فندق.', 'Room prices are shown in Syrian pounds, US dollars or both, as each hotel sets them.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '📍',
                      title: AppLocale.tr('3. الوصول للفندق عبر خرائط Google', '3. Finding the hotel with Google Maps'),
                      content: AppLocale.tr('عند استعراض أي فندق، انقر على زر "الموقع والاتجاهات (Google Maps)" وسيتم فتح تطبيق الخرائط فورياً ليرسم لك المسار الدقيق للوصول إلى بوابة الفندق.', 'On any hotel, tap "Location & directions (Google Maps)" to open the maps app with the route to the hotel.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '💬',
                      title: AppLocale.tr('4. الرسائل والتواصل المباشر مع الفندق', '4. Messaging the hotel'),
                      content: AppLocale.tr('يمكنك إرسال استفسار خاص لإدارة كل فندق عبر زر "مراسلة الفندق". وتظهر كافة محادثاتك منظمة في تبويب "الرسائل" أسفل الشاشة مثل الماسنجر لتلقي الردود ومتابعتها بسهولة.', 'Send a private question to any hotel with "Message hotel". Your conversations are listed under the "Messages" tab so you can follow the replies.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '⭐',
                      title: AppLocale.tr('5. التقييمات والردود', '5. Ratings and replies'),
                      content: AppLocale.tr('بعد تسجيل دخولك إلى الفندق يمكنك تقييمه وإضافة رأيك، وتستطيع إدارة الفندق الرد على تقييمك.', 'Once you have checked in at a hotel you can rate it, and the hotel can reply to your review.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '🔔',
                      title: AppLocale.tr('6. الإشعارات', '6. Notifications'),
                      content: AppLocale.tr('تصلك التنبيهات بتحديثات حجزك والرسائل الجديدة أثناء تشغيل التطبيق، وتجدها دائماً في قائمة الإشعارات.', 'You get alerts about booking updates and new messages while the app is running, and can always find them in the notifications list.'),
                    ),
                    const SizedBox(height: 12),
                    _buildHelpCard(
                      icon: '🔑',
                      title: AppLocale.tr('7. التسجيل والتفعيل وGoogle', '7. Sign up, verification and Google'),
                      content: AppLocale.tr('عند التسجيل بالبريد، يصلك كود التحقق المكون من 6 أرقام من info@ahmadinsights.online. كما يمكنك التسجيل السريع المباشر بحسابك الحقيقي على Google بنقرة زر واحدة.', 'When you register by email you receive a 6-digit code from info@ahmadinsights.online. You can also sign in with your Google account.'),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildHelpCard({required String icon, required String title, required String content}) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(icon, style: const TextStyle(fontSize: 20)),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  title,
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF003580)),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            content,
            style: const TextStyle(fontSize: 12.5, height: 1.5, color: Color(0xFF334155)),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return CustomScrollView(
      controller: _scrollController,
      slivers: [
        // Booking.com Navy Header & Top Actions
        SliverAppBar(
          pinned: true,
          backgroundColor: const Color(0xFF003580),
          title: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Row(
                children: [
                  Text('Booking', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 20)),
                  Text('.sy', style: TextStyle(color: Color(0xFFFEBB02), fontWeight: FontWeight.bold, fontSize: 20)),
                ],
              ),
              Row(
                children: [
                  // Complaints Button (زر الشكاوي)
                  IconButton(
                    icon: const Icon(Icons.support_agent, color: Colors.white),
                    tooltip: AppLocale.tr('الشكاوى والمقترحات', 'Complaints & suggestions'),
                    onPressed: _openComplaintsSheet,
                  ),
                  // Notifications Button (زر الإشعارات)
                  ValueListenableBuilder<int>(
                    valueListenable: MobileState.unreadNotificationsNotifier,
                    builder: (ctx, notifCount, _) {
                      final effectiveCount = notifCount > 0 ? notifCount : _unreadCount;
                      return Badge.count(
                        count: effectiveCount,
                        isLabelVisible: effectiveCount > 0,
                        backgroundColor: Colors.redAccent,
                        child: IconButton(
                          icon: const Icon(Icons.notifications_outlined, color: Colors.white),
                          tooltip: AppLocale.tr('الإشعارات والتنبيهات', 'Notifications'),
                          onPressed: _openNotificationsSheet,
                        ),
                      );
                    },
                  ),
                  IconButton(
                    onPressed: _openSettingsMenu,
                    tooltip: AppLocale.tr('خيارات وإعدادات التطبيق', 'App options and settings'),
                    icon: const Icon(Icons.settings_outlined, color: Colors.white70),
                  ),
                  if (!MobileState.isLoggedIn)
                    TextButton(
                      onPressed: widget.onOpenAuth,
                      style: TextButton.styleFrom(
                        backgroundColor: const Color(0xFFFEBB02),
                        foregroundColor: const Color(0xFF003580),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                      ),
                      child: Text(AppLocale.tr('دخول', 'Sign in'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                    )
                  else
                    const CircleAvatar(
                      radius: 15,
                      backgroundColor: Color(0xFFFEBB02),
                      child: Icon(Icons.person, color: Color(0xFF003580), size: 18),
                    ),
                ],
              ),
            ],
          ),
        ),

        // Hero Header: Search Box & Booking Date Filter Card (فلتر تاريخ الحجز)
        SliverToBoxAdapter(
          child: Container(
            color: const Color(0xFF003580),
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  AppLocale.tr('اعثر على مكان إقامتك المثالي', 'Find your ideal place to stay'),
                  style: TextStyle(color: Colors.white, fontSize: 17, fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 2),
                Text(
                  AppLocale.tr('اختر مواعيد الحجز، تصفح التقييمات، وتواصل مباشرة مع إدارة الفندق', 'Pick your dates, browse reviews and contact the hotel directly'),
                  style: TextStyle(color: Color(0xFFE2E8F0), fontSize: 11),
                ),
                const SizedBox(height: 12),

                // Search Input Box
                Container(
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: const Color(0xFFFEBB02), width: 1.5),
                    boxShadow: const [BoxShadow(color: Colors.black12, blurRadius: 4)],
                  ),
                  child: TextField(
                    controller: _searchCtrl,
                    decoration: InputDecoration(
                      hintText: AppLocale.tr('إلى أين وجهتك؟ (اسم الفندق أو المدينة)', 'Where to? (hotel or city name)'),
                      hintStyle: const TextStyle(fontSize: 12, color: Colors.grey),
                      prefixIcon: const Icon(Icons.search, color: Color(0xFF003580), size: 20),
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.arrow_back_ios_new, size: 14, color: Color(0xFF003580)),
                        onPressed: _fetchHotels,
                      ),
                      border: InputBorder.none,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    ),
                    onSubmitted: (_) => _fetchHotels(),
                  ),
                ),
                const SizedBox(height: 8),

                // Province Filter Card (فلتر تحديد المحافظة والوجهة)
                Material(
                  color: Colors.transparent,
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: _openProvinceSelector,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(
                          color: _selectedCity.isNotEmpty ? const Color(0xFFFEBB02) : const Color(0xFFCBD5E1),
                          width: _selectedCity.isNotEmpty ? 2 : 1,
                        ),
                        boxShadow: const [BoxShadow(color: Colors.black12, blurRadius: 4)],
                      ),
                      child: Row(
                        children: [
                          Icon(
                            Icons.location_city_rounded,
                            color: _selectedCity.isNotEmpty ? const Color(0xFF003580) : const Color(0xFF64748B),
                            size: 22,
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(AppLocale.tr('المحافظة والوجهة السياحية (فلتر المحافظة):', 'Governorate and destination (filter):'), style: TextStyle(fontSize: 10, color: Colors.grey)),
                                Text(
                                  _selectedCity.isNotEmpty ? AppLocale.tr('محافظة ${AppLocale.data(_selectedCity)}', '${AppLocale.data(_selectedCity)} Governorate') : AppLocale.tr('جميع المحافظات السورية (اضغط للتحديد)', 'All Syrian governorates (tap to choose)'),
                                  style: TextStyle(
                                    fontSize: 12,
                                    fontWeight: _selectedCity.isNotEmpty ? FontWeight.bold : FontWeight.w500,
                                    color: _selectedCity.isNotEmpty ? const Color(0xFF003580) : const Color(0xFF334155),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          if (_selectedCity.isNotEmpty)
                            IconButton(
                              icon: const Icon(Icons.cancel, size: 18, color: Colors.red),
                              padding: EdgeInsets.zero,
                              constraints: const BoxConstraints(),
                              tooltip: AppLocale.tr('إلغاء فلتر المحافظة', 'Clear governorate filter'),
                              onPressed: () => _selectProvince(''),
                            )
                          else
                            const Icon(Icons.keyboard_arrow_down, color: Color(0xFF003580), size: 22),
                        ],
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 8),

                // Booking Date Filter Card (فلتر تاريخ الحجز)
                Material(
                  color: Colors.transparent,
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: _pickBookingDates,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(
                          color: _checkInDate != null ? const Color(0xFFFEBB02) : const Color(0xFFCBD5E1),
                          width: _checkInDate != null ? 2 : 1,
                        ),
                        boxShadow: const [BoxShadow(color: Colors.black12, blurRadius: 4)],
                      ),
                    child: Row(
                      children: [
                        const Icon(Icons.calendar_month, color: Color(0xFF003580), size: 22),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(AppLocale.tr('تواريخ الإقامة والحجز (فلتر التوفر):', 'Stay dates (availability filter):'), style: TextStyle(fontSize: 10, color: Colors.grey)),
                              Text(
                                _checkInDate != null && _checkOutDate != null
                                    ? AppLocale.tr('${_formatDateArabic(_checkInDate!)}  ➔  ${_formatDateArabic(_checkOutDate!)} (${_checkOutDate!.difference(_checkInDate!).inDays} ليالٍ)', '${_formatDateArabic(_checkInDate!)}  ➔  ${_formatDateArabic(_checkOutDate!)} (${_checkOutDate!.difference(_checkInDate!).inDays} nights)')
                                    : AppLocale.tr('اضغط لاختيار تاريخ الوصول وتاريخ المغادرة', 'Tap to choose arrival and departure dates'),
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: _checkInDate != null ? FontWeight.bold : FontWeight.w500,
                                  color: _checkInDate != null ? const Color(0xFF003580) : const Color(0xFF334155),
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (_checkInDate != null)
                          IconButton(
                            icon: const Icon(Icons.cancel, size: 18, color: Colors.red),
                            padding: EdgeInsets.zero,
                            constraints: const BoxConstraints(),
                            tooltip: AppLocale.tr('إلغاء فلتر التواريخ', 'Clear date filter'),
                            onPressed: () {
                              setState(() {
                                _checkInDate = null;
                                _checkOutDate = null;
                              });
                              _fetchHotels();
                            },
                          )
                        else
                          const Icon(Icons.arrow_drop_down, color: Color(0xFF003580), size: 22),
                      ],
                    ),
                  ),
                ),
              ),
            ],
            ),
          ),
        ),

        // Filter Chips Row
        SliverToBoxAdapter(
          child: Container(
            color: Colors.white,
            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 12),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  if (_selectedCity.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(left: 6),
                      child: InputChip(
                        avatar: const Icon(Icons.location_on, size: 16, color: Color(0xFF003580)),
                        label: Text(
                          AppLocale.tr('📍 محافظة ${AppLocale.data(_selectedCity)}', '📍 ${AppLocale.data(_selectedCity)} Governorate'),
                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                        ),
                        backgroundColor: const Color(0xFFFEBB02).withValues(alpha: 0.25),
                        onDeleted: () => _selectProvince(''),
                      ),
                    ),
                  if (_checkInDate != null)
                    Padding(
                      padding: const EdgeInsets.only(left: 6),
                      child: InputChip(
                        avatar: const Icon(Icons.calendar_month, size: 16, color: Color(0xFF003580)),
                        label: Text(
                          '📅 ${_formatDateArabic(_checkInDate!)} - ${_formatDateArabic(_checkOutDate!)}',
                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                        ),
                        backgroundColor: const Color(0xFFFEBB02).withValues(alpha: 0.25),
                        onDeleted: () {
                          setState(() {
                            _checkInDate = null;
                            _checkOutDate = null;
                          });
                          _fetchHotels();
                        },
                      ),
                    ),
                  _buildFilterChip(AppLocale.tr('الكل', 'All'), _selectedCity.isEmpty && _selectedAmenity.isEmpty && _checkInDate == null, () {
                    setState(() {
                      _selectedCity = '';
                      _selectedAmenity = '';
                      _sortBy = 'default';
                      _checkInDate = null;
                      _checkOutDate = null;
                    });
                    _fetchHotels();
                  }),
                  _buildFilterChip(AppLocale.tr('🎧 الشكاوى والمقترحات', '🎧 Complaints & suggestions'), false, _openComplaintsSheet),
                  _buildFilterChip(AppLocale.tr('🔔 الإشعارات', '🔔 Notifications'), false, _openNotificationsSheet),
                  _buildFilterChip(AppLocale.tr('⭐ الأعلى تقييماً', '⭐ Top rated'), _sortBy == 'rating_desc' || _sortBy == 'stars_desc', () {
                    setState(() => _sortBy = (_sortBy == 'rating_desc') ? 'default' : 'rating_desc');
                    _fetchHotels();
                  }),
                  _buildFilterChip(AppLocale.tr('🏷️ الأقل سعراً', '🏷️ Lowest price'), _sortBy == 'price_asc', () {
                    setState(() => _sortBy = (_sortBy == 'price_asc') ? 'default' : 'price_asc');
                    _fetchHotels();
                  }),
                  _buildFilterChip(AppLocale.tr('🏊 مسبح', '🏊 Pool'), _selectedAmenity == 'مسبح', () {
                    setState(() => _selectedAmenity = (_selectedAmenity == 'مسبح') ? '' : 'مسبح');
                    _fetchHotels();
                  }),
                  _buildFilterChip(AppLocale.tr('📶 واي فاي', '📶 Wi-Fi'), _selectedAmenity == 'واي فاي', () {
                    setState(() => _selectedAmenity = (_selectedAmenity == 'واي فاي') ? '' : 'واي فاي');
                    _fetchHotels();
                  }),
                  _buildFilterChip(AppLocale.tr('☕ إفطار', '☕ Breakfast'), _selectedAmenity == 'إفطار', () {
                    setState(() => _selectedAmenity = (_selectedAmenity == 'إفطار') ? '' : 'إفطار');
                    _fetchHotels();
                  }),
                ],
              ),
            ),
          ),
        ),

        // Destinations Carousel Section
        if (_destinations.isNotEmpty) ...[
          SliverToBoxAdapter(
            child: Padding(
              padding: EdgeInsets.fromLTRB(16, 20, 16, 10),
              child: Text(
                AppLocale.tr('استكشف أشهر الوجهات والمحافظات', 'Explore popular destinations'),
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: SizedBox(
              height: 125,
              child: ListView.builder(
                padding: const EdgeInsets.symmetric(horizontal: 12),
                scrollDirection: Axis.horizontal,
                itemCount: _destinations.length,
                itemBuilder: (ctx, idx) {
                  final d = _destinations[idx];
                  final isSelected = _selectedCity == d['name'];
                  return GestureDetector(
                    onTap: () => _selectProvince(d['name'] ?? ''),
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 250),
                      width: 145,
                      margin: const EdgeInsets.symmetric(horizontal: 5, vertical: 2),
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(
                          color: isSelected ? const Color(0xFFFEBB02) : Colors.transparent,
                          width: isSelected ? 3 : 1,
                        ),
                        boxShadow: isSelected
                            ? [
                                BoxShadow(
                                  color: const Color(0xFFFEBB02).withValues(alpha: 0.5),
                                  blurRadius: 8,
                                  spreadRadius: 1,
                                )
                              ]
                            : [
                                const BoxShadow(
                                  color: Colors.black12,
                                  blurRadius: 4,
                                  offset: Offset(0, 2),
                                )
                              ],
                        image: DecorationImage(
                          image: NetworkImage(d['image'] ?? 'https://images.unsplash.com/photo-1578895101408-1a36b834405b?w=600'),
                          fit: BoxFit.cover,
                          colorFilter: ColorFilter.mode(
                            isSelected ? Colors.black.withValues(alpha: 0.2) : Colors.black.withValues(alpha: 0.38),
                            BlendMode.darken,
                          ),
                        ),
                      ),
                      child: Stack(
                        children: [
                          if (isSelected)
                            Positioned(
                              top: 8,
                              right: 8,
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFFEBB02),
                                  borderRadius: BorderRadius.circular(12),
                                  boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 4)],
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(Icons.check, size: 12, color: Color(0xFF003580)),
                                    SizedBox(width: 3),
                                    Text(
                                      AppLocale.tr('محددة', 'Selected'),
                                      style: TextStyle(
                                        color: Color(0xFF003580),
                                        fontWeight: FontWeight.bold,
                                        fontSize: 10,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          Padding(
                            padding: const EdgeInsets.all(10),
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.end,
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  AppLocale.data(d['name'] ?? ''),
                                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                                ),
                                Text(
                                  AppLocale.tr('${d['count'] ?? 0} فندق متوفر', '${d['count'] ?? 0} hotels available'),
                                  style: const TextStyle(color: Colors.white70, fontSize: 10),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ],

        // Promotional Ads & Banners Section ("أشهر الواجهات والكلمات الإعلانية")
        if (_banners.isNotEmpty) ...[
          SliverToBoxAdapter(
            child: Padding(
              padding: EdgeInsets.fromLTRB(16, 20, 16, 10),
              child: Row(
                children: [
                  Text(
                    AppLocale.tr('أشهر الواجهات والكلمات الإعلانية', 'Featured spots and promotions'),
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                  ),
                  SizedBox(width: 6),
                  Text('✨', style: TextStyle(fontSize: 16)),
                ],
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: SizedBox(
              height: 165,
              child: ListView.builder(
                padding: const EdgeInsets.symmetric(horizontal: 12),
                scrollDirection: Axis.horizontal,
                itemCount: _banners.length,
                itemBuilder: (ctx, idx) {
                  final b = _banners[idx];
                  return GestureDetector(
                    onTap: () {
                      if (b['link_type'] == 'destination' && b['link_value'] != null) {
                        _selectProvince(b['link_value'].toString());
                      } else if (b['link_type'] == 'hotel' && b['link_value'] != null) {
                        final hotelId = int.tryParse(b['link_value'].toString());
                        if (hotelId != null) {
                          Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => Directionality(
                                textDirection: AppLocale.direction,
                                child: HotelDetailScreen(
                                  hotelId: hotelId,
                                  onOpenAuth: widget.onOpenAuth,
                                  initialCheckInDate: _checkInDate,
                                  initialCheckOutDate: _checkOutDate,
                                ),
                              ),
                            ),
                          );
                        }
                      }
                    },
                    child: Container(
                      width: 290,
                      margin: const EdgeInsets.symmetric(horizontal: 5),
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(16),
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: 0.1),
                            blurRadius: 8,
                            offset: const Offset(0, 3),
                          ),
                        ],
                        image: b['image'] != null
                            ? DecorationImage(
                                image: NetworkImage(b['image']),
                                fit: BoxFit.cover,
                                colorFilter: ColorFilter.mode(Colors.black.withValues(alpha: 0.45), BlendMode.darken),
                              )
                            : null,
                        color: b['image'] == null ? const Color(0xFF003580) : null,
                      ),
                      child: Stack(
                        children: [
                          // Badge
                          Positioned(
                            top: 10,
                            right: 10,
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFEBB02),
                                borderRadius: BorderRadius.circular(8),
                                boxShadow: [
                                  BoxShadow(color: Colors.black.withValues(alpha: 0.2), blurRadius: 4),
                                ],
                              ),
                              child: Text(
                                b['badge'] ?? AppLocale.tr('أشهر الواجهات', 'Featured'),
                                style: const TextStyle(
                                  color: Color(0xFF003580),
                                  fontWeight: FontWeight.bold,
                                  fontSize: 10,
                                ),
                              ),
                            ),
                          ),
                          // Content (Words & Taglines)
                          Positioned(
                            bottom: 12,
                            left: 12,
                            right: 12,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  b['title'] ?? '',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.bold,
                                    fontSize: 14,
                                    shadows: [Shadow(color: Colors.black54, blurRadius: 4)],
                                  ),
                                ),
                                if (b['subtitle'] != null && b['subtitle'].toString().isNotEmpty) ...[
                                  const SizedBox(height: 3),
                                  Text(
                                    b['subtitle'],
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      color: Colors.white70,
                                      fontSize: 11,
                                      height: 1.25,
                                      shadows: [Shadow(color: Colors.black54, blurRadius: 4)],
                                    ),
                                  ),
                                ],
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ],

        // Hotels List Title
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 24, 16, 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Row(
                    children: [
                      Text(
                        _selectedCity.isEmpty ? AppLocale.tr('جميع الفنادق والمنتجعات', 'All hotels and resorts') : AppLocale.tr('فنادق محافظة ${AppLocale.data(_selectedCity)}', 'Hotels in ${AppLocale.data(_selectedCity)}'),
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                      ),
                      if (_selectedCity.isNotEmpty) ...[
                        const SizedBox(width: 8),
                        InkWell(
                          onTap: () => _selectProvince(''),
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                            decoration: BoxDecoration(
                              color: const Color(0xFFFEE2E2),
                              borderRadius: BorderRadius.circular(4),
                            ),
                            child: Text(AppLocale.tr('إلغاء الفلتر ✕', 'Clear filter ✕'), style: TextStyle(fontSize: 10, color: Colors.red, fontWeight: FontWeight.bold)),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                Text(AppLocale.tr('${_hotels.length} مكان إقامة', '${_hotels.length} places to stay'), style: const TextStyle(fontSize: 12, color: Colors.grey)),
              ],
            ),
          ),
        ),

        // Hotels List
        if (_isLoading)
          const SliverFillRemaining(
            child: Center(child: CircularProgressIndicator()),
          )
        else if (_hotels.isEmpty)
          SliverFillRemaining(
            hasScrollBody: false,
            child: Center(
              child: Padding(
                padding: const EdgeInsets.all(24.0),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Icon(Icons.hotel_outlined, size: 64, color: Colors.grey),
                    const SizedBox(height: 12),
                    Text(
                      _selectedCity.isNotEmpty
                          ? AppLocale.tr('لا توجد فنادق متاحة حالياً في محافظة ${AppLocale.data(_selectedCity)}.', 'No hotels are available in ${AppLocale.data(_selectedCity)} at the moment.')
                          : AppLocale.tr('لا توجد فنادق تطابق معايير البحث الحالية.', 'No hotels match your search.'),
                      style: const TextStyle(color: Colors.grey, fontSize: 14),
                      textAlign: TextAlign.center,
                    ),
                    if (_selectedCity.isNotEmpty) ...[
                      const SizedBox(height: 14),
                      ElevatedButton.icon(
                        onPressed: () => _selectProvince(''),
                        icon: const Icon(Icons.clear_all, size: 16),
                        label: Text(AppLocale.tr('عرض جميع المحافظات', 'Show all governorates')),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: const Color(0xFF003580),
                          foregroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          )
        else
          SliverList(
            delegate: SliverChildBuilderDelegate(
              (ctx, idx) {
                final h = _hotels[idx];
                return HotelCard(
                  hotel: h,
                  onOpenAuth: widget.onOpenAuth,
                  checkInDate: _checkInDate,
                  checkOutDate: _checkOutDate,
                );
              },
              childCount: _hotels.length,
            ),
          ),
      ],
    );
  }

  Widget _buildFilterChip(String label, bool isSelected, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(left: 6),
      child: FilterChip(
        label: Text(label, style: TextStyle(fontSize: 12, fontWeight: isSelected ? FontWeight.bold : FontWeight.normal)),
        selected: isSelected,
        onSelected: (_) => onTap(),
        selectedColor: const Color(0xFF003580),
        labelStyle: TextStyle(color: isSelected ? Colors.white : const Color(0xFF0F172A)),
        backgroundColor: const Color(0xFFF1F5F9),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      ),
    );
  }
}

// ============================================================================
// 2. HOTEL CARD COMPONENT (Booking.com style)
// ============================================================================
class HotelCard extends StatelessWidget {
  final Map<String, dynamic> hotel;
  final VoidCallback onOpenAuth;
  final DateTime? checkInDate;
  final DateTime? checkOutDate;

  const HotelCard({
    super.key,
    required this.hotel,
    required this.onOpenAuth,
    this.checkInDate,
    this.checkOutDate,
  });

  String _ratingQuality(double r) {
    if (r >= 4.7) return AppLocale.tr('استثنائي', 'Exceptional');
    if (r >= 4.3) return AppLocale.tr('رائع', 'Wonderful');
    if (r >= 4.0) return AppLocale.tr('جيد جداً', 'Very good');
    if (r >= 3.5) return AppLocale.tr('جيد', 'Good');
    return AppLocale.tr('مقبول', 'Fair');
  }

  @override
  Widget build(BuildContext context) {
    final double ratingNum = (hotel['rating'] is num) ? (hotel['rating'] as num).toDouble() : 0;
    final int reviewsCount = (hotel['reviews_count'] is num) ? (hotel['reviews_count'] as num).toInt() : 0;
    final recentReviews = (hotel['recent_reviews'] as List?) ?? [];

    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 10, offset: const Offset(0, 4)),
        ],
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () {
          Navigator.push(
            context,
            MaterialPageRoute(
              builder: (ctx) => Directionality(
                textDirection: AppLocale.direction,
                child: HotelDetailScreen(
                  hotelId: hotel['id'],
                  onOpenAuth: onOpenAuth,
                  initialCheckInDate: checkInDate,
                  initialCheckOutDate: checkOutDate,
                ),
              ),
            ),
          );
        },
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Hotel Image & Rating Tag
            Stack(
              children: [
                ClipRRect(
                  borderRadius: const BorderRadius.vertical(top: Radius.circular(16)),
                  child: AspectRatio(
                    aspectRatio: 16 / 9,
                    child: Image.network(
                      hotel['cover_image'] ?? 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800',
                      fit: BoxFit.cover,
                      errorBuilder: (context, error, stackTrace) => Container(
                        color: const Color(0xFF003580),
                        child: const Center(child: Icon(Icons.hotel, color: Colors.white, size: 48)),
                      ),
                    ),
                  ),
                ),
                Positioned(
                  top: 12,
                  right: 12,
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                    decoration: BoxDecoration(
                      color: const Color(0xFF003580),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.star, color: Color(0xFFFEBB02), size: 14),
                        const SizedBox(width: 4),
                        Text(
                          AppLocale.tr('${hotel['stars'] ?? 5} نجوم', '${hotel['stars'] ?? 5} stars'),
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 11),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),

            // Info
            Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Text(
                          hotel['name'] ?? '',
                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: Color(0xFF0F172A)),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: const Color(0xFF003580),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(Icons.star, color: Color(0xFFFEBB02), size: 12),
                            const SizedBox(width: 4),
                            Text(
                              reviewsCount > 0 ? ratingNum.toStringAsFixed(1) : AppLocale.tr('جديد', 'New'),
                              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 12),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      const Icon(Icons.location_on, size: 14, color: Color(0xFF64748B)),
                      const SizedBox(width: 4),
                      Text(
                        hotel['province'] ?? '',
                        style: const TextStyle(color: Color(0xFF64748B), fontSize: 12),
                      ),
                      const SizedBox(width: 10),
                      Container(width: 4, height: 4, decoration: const BoxDecoration(color: Colors.grey, shape: BoxShape.circle)),
                      const SizedBox(width: 10),
                      Text(
                        reviewsCount > 0 ? AppLocale.tr('${_ratingQuality(ratingNum)} ($reviewsCount تقييم)', '${_ratingQuality(ratingNum)} ($reviewsCount reviews)') : AppLocale.tr('لا توجد تقييمات بعد', 'No reviews yet'),
                        style: const TextStyle(color: Color(0xFF003580), fontSize: 12, fontWeight: FontWeight.w600),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Text(
                    hotel['tagline'] ?? AppLocale.tr('إقامة متميزة بأرقى معايير الضيافة', 'A distinguished stay with top hospitality'),
                    style: const TextStyle(fontSize: 11, color: Color(0xFF475569)),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),

                  // Hotel Review Snippet (ظهور الريفيو والتقييمات للفندق)
                  if (recentReviews.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAFC),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              const Icon(Icons.format_quote_rounded, size: 14, color: Color(0xFF003580)),
                              const SizedBox(width: 4),
                              Text(
                                AppLocale.tr('تقييم النزيل (${recentReviews[0]['guest_name'] ?? 'نزيل'}):', 'Guest review (${recentReviews[0]['guest_name'] ?? 'Guest'}):'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 11, color: Color(0xFF1E293B)),
                              ),
                              const Spacer(),
                              Row(
                                children: List.generate(
                                  (recentReviews[0]['rating'] is int ? recentReviews[0]['rating'] as int : 5),
                                  (_) => const Icon(Icons.star, size: 11, color: Color(0xFFFEBB02)),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 3),
                          Text(
                            '"${recentReviews[0]['comment'] ?? ''}"',
                            style: const TextStyle(fontSize: 11, color: Color(0xFF475569), fontStyle: FontStyle.italic),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
                    ),
                  ],

                  // Button to view all reviews modal
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: InkWell(
                      onTap: () {
                        showModalBottomSheet(
                          context: context,
                          isScrollControlled: true,
                          backgroundColor: Colors.transparent,
                          builder: (ctx) => Directionality(
                            textDirection: AppLocale.direction,
                            child: HotelReviewsBottomSheet(
                              hotelId: hotel['id'],
                              hotelName: hotel['name'] ?? '',
                              currentRating: ratingNum,
                              reviewsCount: reviewsCount,
                              initialReviews: recentReviews,
                            ),
                          ),
                        );
                      },
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        decoration: BoxDecoration(
                          color: const Color(0xFFEFF6FF),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(Icons.rate_review_outlined, size: 14, color: Color(0xFF003580)),
                            const SizedBox(width: 6),
                            Text(
                              AppLocale.tr('عرض كافة التقييمات والريفيو ($reviewsCount)', 'See all reviews ($reviewsCount)'),
                              style: const TextStyle(color: Color(0xFF003580), fontWeight: FontWeight.bold, fontSize: 11),
                            ),
                            const SizedBox(width: 4),
                            const Icon(Icons.arrow_forward_ios, size: 10, color: Color(0xFF003580)),
                          ],
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  const Divider(height: 1),
                  const SizedBox(height: 10),

                  // Dual Currency Pricing Display (Booking.com style)
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(AppLocale.tr('يبدأ من لليلة الواحدة:', 'From, per night:'), style: TextStyle(fontSize: 10, color: Colors.grey)),
                          Text(AppLocale.tr('شامل الضرائب والرسوم', 'Taxes and fees included'), style: TextStyle(fontSize: 10, color: Colors.green, fontWeight: FontWeight.w600)),
                        ],
                      ),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          if (hotel['min_price_usd'] != null)
                            Text(
                              '\$${hotel['min_price_usd']}',
                              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                            ),
                          if (hotel['min_price_syp'] != null)
                            Text(
                              AppLocale.tr('${hotel['min_price_syp']} ل.س', 'SYP ${hotel['min_price_syp']}'),
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Color(0xFF059669)),
                            ),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  const Divider(height: 1),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(
                            foregroundColor: const Color(0xFF003580),
                            side: const BorderSide(color: Color(0xFF003580)),
                            padding: const EdgeInsets.symmetric(vertical: 8),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                          ),
                          onPressed: () => openHotelMessageDialog(context, hotel, onOpenAuth),
                          icon: const Icon(Icons.chat_bubble_outline, size: 15),
                          label: Text(AppLocale.tr('مراسلة الفندق', 'Message hotel'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                        ),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(
                          foregroundColor: const Color(0xFF16A34A),
                          side: const BorderSide(color: Color(0xFF16A34A)),
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                        ),
                        onPressed: () => openGoogleMaps(context, hotel),
                        icon: const Icon(Icons.location_on, size: 15),
                        label: Text(AppLocale.tr('الخريطة ↗', 'Map ↗'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// ============================================================================
// 3. HOTEL DETAIL & BOOKING SCREEN
// ============================================================================
class HotelDetailScreen extends StatefulWidget {
  final int hotelId;
  final VoidCallback onOpenAuth;
  final DateTime? initialCheckInDate;
  final DateTime? initialCheckOutDate;

  const HotelDetailScreen({
    super.key,
    required this.hotelId,
    required this.onOpenAuth,
    this.initialCheckInDate,
    this.initialCheckOutDate,
  });

  @override
  State<HotelDetailScreen> createState() => _HotelDetailScreenState();
}

class _HotelDetailScreenState extends State<HotelDetailScreen> {
  bool _isLoading = true;
  Map<String, dynamic>? _hotel;
  DateTime? _checkInDate;
  DateTime? _checkOutDate;

  @override
  void initState() {
    super.initState();
    _checkInDate = widget.initialCheckInDate;
    _checkOutDate = widget.initialCheckOutDate;
    _fetchDetails();
  }

  String _formatDate(DateTime d) {
    return '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
  }

  String _formatDateArabic(DateTime d) {
    final months = [
      AppLocale.tr('كانون الثاني', 'January'), AppLocale.tr('شباط', 'February'), AppLocale.tr('آذار', 'March'), AppLocale.tr('نيسان', 'April'), AppLocale.tr('أيار', 'May'), AppLocale.tr('حزيران', 'June'),
      AppLocale.tr('تموز', 'July'), AppLocale.tr('آب', 'August'), AppLocale.tr('أيلول', 'September'), AppLocale.tr('تشرين الأول', 'October'), AppLocale.tr('تشرين الثاني', 'November'), AppLocale.tr('كانون الأول', 'December')
    ];
    return '${d.day} ${months[d.month - 1]}';
  }

  Future<void> _pickDates() async {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final firstDate = today;
    final lastDate = today.add(const Duration(days: 365));
    final initialRange = DateTimeRange(
      start: (_checkInDate != null && !_checkInDate!.isBefore(today)) ? DateTime(_checkInDate!.year, _checkInDate!.month, _checkInDate!.day) : today,
      end: (_checkOutDate != null && !_checkOutDate!.isBefore(today)) ? DateTime(_checkOutDate!.year, _checkOutDate!.month, _checkOutDate!.day) : today.add(const Duration(days: 2)),
    );

    final picked = await showDateRangePicker(
      context: context,
      firstDate: firstDate,
      lastDate: lastDate,
      initialDateRange: initialRange,
      helpText: AppLocale.tr('اختر مواعيد الحجز لعرض الغرف المتاحة', 'Choose booking dates to see free rooms'),
      cancelText: AppLocale.tr('إلغاء', 'Cancel'),
      confirmText: AppLocale.tr('تطبيق الفلتر', 'Apply filter'),
      saveText: AppLocale.tr('تأكيد', 'Confirm'),
      builder: (context, child) {
        return Theme(
          data: Theme.of(context).copyWith(
            colorScheme: const ColorScheme.light(
              primary: Color(0xFF003580),
              onPrimary: Colors.white,
              surface: Colors.white,
              onSurface: Color(0xFF0F172A),
              secondary: Color(0xFFFEBB02),
            ),
          ),
          child: Directionality(
            textDirection: AppLocale.direction,
            child: child!,
          ),
        );
      },
    );

    if (picked != null) {
      setState(() {
        _checkInDate = picked.start;
        _checkOutDate = picked.end;
      });
      _fetchDetails();
    }
  }

  Future<void> _fetchDetails() async {
    setState(() => _isLoading = true);
    try {
      final uri = Uri.parse('${MobileState.apiUrl}/hotels/${widget.hotelId}').replace(
        queryParameters: {
          if (_checkInDate != null) 'check_in': _formatDate(_checkInDate!),
          if (_checkOutDate != null) 'check_out': _formatDate(_checkOutDate!),
        },
      );
      final res = await http.get(uri);
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _hotel = body['hotel']);
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  void _bookRoom(Map<String, dynamic> room) {
    if (!MobileState.isLoggedIn) {
      widget.onOpenAuth();
      return;
    }

    if (_checkInDate == null || _checkOutDate == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('يرجى تحديد تواريخ الوصول والمغادرة أولاً لعرض التوفر وتأكيد الحجز.', 'Choose your arrival and departure dates first to see availability and book.'))),
      );
      _pickDates();
      return;
    }

    final nights = _checkOutDate!.difference(_checkInDate!).inDays;

    // Direct booking flow
    showDialog(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
          title: Text(AppLocale.tr('طلب حجز غرفة ${room['room_number']}', 'Request room ${room['room_number']}')),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(AppLocale.tr('نوع الغرفة: ${room['room_type']}', 'Room type: ${room['room_type']}'), style: const TextStyle(fontWeight: FontWeight.bold)),
              const SizedBox(height: 8),
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: const Color(0xFFEFF6FF),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.calendar_month, size: 16, color: Color(0xFF003580)),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        AppLocale.tr('الفترة: ${_formatDateArabic(_checkInDate!)} ➔ ${_formatDateArabic(_checkOutDate!)} ($nights ليالٍ)', 'Period: ${_formatDateArabic(_checkInDate!)} ➔ ${_formatDateArabic(_checkOutDate!)} ($nights nights)'),
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFF003580)),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
              Text(AppLocale.tr('سعر الليلة: ${priceText(room['price_usd'], room['price_syp'])}', 'Per night: ${priceText(room['price_usd'], room['price_syp'])}')),
              const SizedBox(height: 4),
              Text(AppLocale.tr('السعر الإجمالي: ${priceText(room['price_usd'], room['price_syp'], nights > 0 ? nights : 1)}', 'Total: ${priceText(room['price_usd'], room['price_syp'], nights > 0 ? nights : 1)}'), style: const TextStyle(fontWeight: FontWeight.bold, color: Colors.green, fontSize: 14)),
              const SizedBox(height: 12),
              Text(AppLocale.tr('سيُرسل طلبك إلى الفندق، ويظهر «مؤكد» في حجوزاتي بعد موافقة الاستقبال.', 'Your request goes to the hotel and shows as "Confirmed" in My bookings once reception approves it.'), style: TextStyle(fontSize: 13)),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: Text(AppLocale.tr('إلغاء', 'Cancel'))),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF003580),
                foregroundColor: Colors.white,
              ),
              onPressed: () async {
                Navigator.pop(ctx);
                await _submitBooking(room['id']);
              },
              child: Text(AppLocale.tr('إرسال طلب الحجز', 'Send booking request')),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _submitBooking(int roomId) async {
    try {
      final checkIn = _formatDate(_checkInDate!);
      final checkOut = _formatDate(_checkOutDate!);

      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/bookings'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({
          'hotel_id': widget.hotelId,
          'room_id': roomId,
          'check_in': checkIn,
          'check_out': checkOut,
          'currency': 'USD',
        }),
      );

      final body = jsonDecode(res.body);
      if (res.statusCode == 200) {
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: Colors.green,
            content: Text(body['message'] ?? AppLocale.tr('تم إرسال طلب الحجز.', 'Booking request sent.')),
          ),
        );
        _fetchDetails();
      } else {
        await MobileState.expireIfUnauthorized(res);
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(body['message'] ?? AppLocale.tr('فشل الحجز.', 'Booking failed.'))),
        );
      }
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('تعذر الاتصال بالخادم، لم يُرسل الطلب.', 'Could not reach the server, the request was not sent.'))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_hotel == null) {
      return Scaffold(body: Center(child: Text(AppLocale.tr('تعذر تحميل بيانات الفندق.', 'Could not load the hotel.'))));
    }

    final h = _hotel!;
    final rooms = (h['rooms'] as List?) ?? [];

    return Scaffold(
      appBar: AppBar(
        title: Text(h['name'] ?? ''),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
      ),
      body: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: Image.network(
                h['cover_image'] ?? '',
                fit: BoxFit.cover,
                errorBuilder: (context, error, stackTrace) => Container(color: Colors.grey),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Text(
                          h['name'] ?? '',
                          style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                        decoration: BoxDecoration(color: const Color(0xFF003580), borderRadius: BorderRadius.circular(8)),
                        child: Text('${h['rating'] ?? 9.2}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Text('📍 ${h['province']} - ${h['address'] ?? ''}', style: const TextStyle(color: Colors.grey, fontSize: 13)),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(
                            foregroundColor: const Color(0xFF16A34A),
                            side: const BorderSide(color: Color(0xFF16A34A)),
                            padding: const EdgeInsets.symmetric(vertical: 9),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          ),
                          onPressed: () => openGoogleMaps(context, h),
                          icon: const Icon(Icons.directions, color: Color(0xFF16A34A), size: 18),
                          label: Text(AppLocale.tr('الموقع والاتجاهات (Google Maps)', 'Location & directions (Google Maps)'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                        ),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(
                          foregroundColor: const Color(0xFF003580),
                          side: const BorderSide(color: Color(0xFF003580)),
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                        ),
                        onPressed: () => openHotelMessageDialog(context, h, widget.onOpenAuth),
                        icon: const Icon(Icons.chat_bubble_outline, color: Color(0xFF003580), size: 16),
                        label: Text(AppLocale.tr('مراسلة الفندق', 'Message hotel'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),

                  // Booking Dates Filter / Indicator in HotelDetailScreen
                  Material(
                    color: Colors.transparent,
                    child: InkWell(
                      borderRadius: BorderRadius.circular(12),
                      onTap: _pickDates,
                      child: Container(
                        margin: const EdgeInsets.only(bottom: 14),
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                        decoration: BoxDecoration(
                          color: _checkInDate != null ? const Color(0xFFEFF6FF) : const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(
                            color: _checkInDate != null ? const Color(0xFF003580) : const Color(0xFFCBD5E1),
                            width: _checkInDate != null ? 1.5 : 1,
                          ),
                        ),
                        child: Row(
                          children: [
                            const Icon(Icons.calendar_month, color: Color(0xFF003580), size: 22),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    _checkInDate != null
                                        ? AppLocale.tr('الغرف المتاحة لفترة إقامتك المحددة:', 'Rooms available for your dates:')
                                        : AppLocale.tr('تواريخ الحجز (اضغط لعرض الغرف المتاحة وفق التاريخ):', 'Booking dates (tap to see rooms free on those dates):'),
                                    style: const TextStyle(fontSize: 10, color: Colors.grey, fontWeight: FontWeight.bold),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    _checkInDate != null && _checkOutDate != null
                                        ? AppLocale.tr('${_formatDateArabic(_checkInDate!)}  ➔  ${_formatDateArabic(_checkOutDate!)} (${_checkOutDate!.difference(_checkInDate!).inDays} ليالٍ)', '${_formatDateArabic(_checkInDate!)}  ➔  ${_formatDateArabic(_checkOutDate!)} (${_checkOutDate!.difference(_checkInDate!).inDays} nights)')
                                        : AppLocale.tr('اضغط لاختيار تاريخ الوصول وتاريخ المغادرة', 'Tap to choose arrival and departure dates'),
                                    style: TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.bold,
                                      color: _checkInDate != null ? const Color(0xFF003580) : const Color(0xFF334155),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                              decoration: BoxDecoration(
                                color: const Color(0xFF003580),
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: Row(
                                children: [
                                  const Icon(Icons.edit_calendar, size: 14, color: Colors.white),
                                  const SizedBox(width: 4),
                                  Text(
                                    _checkInDate != null ? AppLocale.tr('تغيير', 'Change') : AppLocale.tr('تحديد', 'Choose'),
                                    style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold),
                                  ),
                                ],
                              ),
                            ),
                            if (_checkInDate != null)
                              Padding(
                                padding: const EdgeInsets.only(right: 6),
                                child: IconButton(
                                  icon: const Icon(Icons.cancel, size: 20, color: Colors.red),
                                  tooltip: AppLocale.tr('إلغاء فلتر التواريخ', 'Clear date filter'),
                                  constraints: const BoxConstraints(),
                                  padding: EdgeInsets.zero,
                                  onPressed: () {
                                    setState(() {
                                      _checkInDate = null;
                                      _checkOutDate = null;
                                    });
                                    _fetchDetails();
                                  },
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  ),

                  if (_checkInDate == null) ...[
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(vertical: 36, horizontal: 20),
                      margin: const EdgeInsets.symmetric(vertical: 12),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEFF6FF),
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: const Color(0xFFBFDBFE), width: 1.5),
                        boxShadow: [
                          BoxShadow(color: const Color(0xFF003580).withValues(alpha: 0.05), blurRadius: 10, offset: const Offset(0, 4)),
                        ],
                      ),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: const Color(0xFF003580).withValues(alpha: 0.1),
                              shape: BoxShape.circle,
                            ),
                            child: const Icon(Icons.date_range, size: 48, color: Color(0xFF003580)),
                          ),
                          const SizedBox(height: 16),
                          Text(
                            AppLocale.tr('الرجاء اختيار تاريخ وصولك لمعرفة الغرف المتاحة', 'Choose your arrival date to see available rooms'),
                            textAlign: TextAlign.center,
                            style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF1E3A8A)),
                          ),
                          const SizedBox(height: 8),
                          Text(
                            AppLocale.tr('حدد موعد الوصول والمغادرة لعرض كافة الغرف الشاغرة والأسعار الدقيقة لإقامتك.', 'Set arrival and departure to see all free rooms and exact prices for your stay.'),
                            textAlign: TextAlign.center,
                            style: TextStyle(fontSize: 12, color: Color(0xFF475569)),
                          ),
                          const SizedBox(height: 20),
                          ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF003580),
                              foregroundColor: Colors.white,
                              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                              elevation: 2,
                            ),
                            onPressed: _pickDates,
                            icon: const Icon(Icons.calendar_month, size: 18),
                            label: Text(AppLocale.tr('اختيار تاريخ الوصول والإقامة 📅', 'Choose stay dates 📅'), style: TextStyle(fontWeight: FontWeight.bold)),
                          ),
                        ],
                      ),
                    ),
                  ] else ...[
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(AppLocale.tr('الغرف والخيارات المتاحة:', 'Available rooms and options:'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: Colors.green.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(6),
                            border: Border.all(color: Colors.green.withValues(alpha: 0.3)),
                          ),
                          child: Text(
                            AppLocale.tr('${rooms.length} غرف متاحة', '${rooms.length} rooms available'),
                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.green),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),

                    if (rooms.isEmpty)
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(20),
                        margin: const EdgeInsets.symmetric(vertical: 8),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEF2F2),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFFECACA)),
                        ),
                        child: Column(
                          children: [
                            const Icon(Icons.event_busy, size: 44, color: Color(0xFFDC2626)),
                            const SizedBox(height: 8),
                            Text(
                              AppLocale.tr('لا توجد غرف متاحة للحجز في هذه الفترة', 'No rooms can be booked for this period'),
                              style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: Color(0xFF991B1B)),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              _checkInDate != null && _checkOutDate != null
                                  ? AppLocale.tr('جميع غرف هذا الفندق محجوزة بين ${_formatDateArabic(_checkInDate!)} و ${_formatDateArabic(_checkOutDate!)}. يرجى تجربة مواعيد أخرى.', 'All rooms here are booked between ${_formatDateArabic(_checkInDate!)} and ${_formatDateArabic(_checkOutDate!)}. Please try other dates.')
                                  : AppLocale.tr('لا توجد غرف شاغرة حالياً في هذا الفندق.', 'This hotel has no free rooms at the moment.'),
                              textAlign: TextAlign.center,
                              style: const TextStyle(fontSize: 12, color: Color(0xFF7F1D1D)),
                            ),
                            const SizedBox(height: 12),
                            ElevatedButton.icon(
                              onPressed: _pickDates,
                              icon: const Icon(Icons.calendar_month, size: 16),
                              label: Text(AppLocale.tr('اختيار تواريخ بديلة', 'Choose other dates')),
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFFDC2626),
                                foregroundColor: Colors.white,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                              ),
                            ),
                          ],
                        ),
                      )
                    else
                      ...rooms.map((r) {
                        return Container(
                          margin: const EdgeInsets.only(bottom: 12),
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(14),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                          ),
                          child: Row(
                            children: [
                              Container(
                                width: 60,
                                height: 60,
                                decoration: BoxDecoration(color: const Color(0xFFEFF6FF), borderRadius: BorderRadius.circular(12)),
                                child: const Center(child: Text('🚪', style: TextStyle(fontSize: 24))),
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Text(AppLocale.tr('غرفة ${r['room_number']}', 'Room ${r['room_number']}'), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                                        const SizedBox(width: 8),
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                          decoration: BoxDecoration(
                                            color: Colors.green.withValues(alpha: 0.1),
                                            borderRadius: BorderRadius.circular(4),
                                          ),
                                          child: Text(AppLocale.tr('متاحة للحجز ✓', 'Available ✓'), style: TextStyle(color: Colors.green, fontSize: 10, fontWeight: FontWeight.bold)),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 2),
                                    Text(r['room_type'] ?? AppLocale.tr('قياسية', 'Standard'), style: const TextStyle(color: Colors.grey, fontSize: 12)),
                                    Text(priceText(r['price_usd'], r['price_syp']), style: const TextStyle(color: Color(0xFF003580), fontWeight: FontWeight.bold, fontSize: 13)),
                                  ],
                                ),
                              ),
                              ElevatedButton(
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: const Color(0xFF003580),
                                  foregroundColor: Colors.white,
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                ),
                                onPressed: () => _bookRoom(r),
                                child: Text(AppLocale.tr('احجز', 'Book')),
                              ),
                            ],
                          ),
                        );
                      }),
                  ],
                  const SizedBox(height: 20),
                  const Divider(height: 1),
                  const SizedBox(height: 16),

                  // Hotel Reviews Section in HotelDetailScreen (ظهور الريفيو والتقييمات للفندق)
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        AppLocale.tr('آراء وتقييمات النزلاء (الريفيو):', 'Guest ratings and reviews:'),
                        style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                      ),
                      TextButton.icon(
                        icon: const Icon(Icons.rate_review_outlined, size: 16),
                        label: Text(AppLocale.tr('أضف تقييمك', 'Add your review')),
                        onPressed: () {
                          showModalBottomSheet(
                            context: context,
                            isScrollControlled: true,
                            backgroundColor: Colors.transparent,
                            builder: (ctx) => Directionality(
                              textDirection: AppLocale.direction,
                              child: HotelReviewsBottomSheet(
                                hotelId: widget.hotelId,
                                hotelName: h['name'] ?? '',
                                currentRating: (h['rating'] is num) ? (h['rating'] as num).toDouble() : 0,
                                reviewsCount: (h['reviews_count'] is num) ? (h['reviews_count'] as num).toInt() : 0,
                                initialReviews: (h['reviews'] as List?) ?? [],
                              ),
                            ),
                          );
                        },
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),

                  // Rating Summary Card
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: const Color(0xFF003580).withValues(alpha: 0.05),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: const Color(0xFF003580).withValues(alpha: 0.15)),
                    ),
                    child: Row(
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          decoration: BoxDecoration(
                            color: const Color(0xFF003580),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Row(
                            children: [
                              const Icon(Icons.star, color: Color(0xFFFEBB02), size: 16),
                              const SizedBox(width: 4),
                              Text(
                                (h['reviews_count'] ?? 0) > 0 ? '${h['rating']}' : AppLocale.tr('جديد', 'New'),
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                (h['reviews_count'] ?? 0) == 0 ? AppLocale.tr('لا توجد تقييمات بعد', 'No reviews yet') : ((h['rating'] is num) && (h['rating'] as num) >= 4.5) ? AppLocale.tr('تقييم استثنائي', 'Exceptional rating') : AppLocale.tr('تقييم ممتاز', 'Excellent rating'),
                                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF003580)),
                              ),
                              Text(
                                AppLocale.tr('بناءً على ${h['reviews_count'] ?? 0} تقييم موثق من النزلاء والضيوف', 'Based on ${h['reviews_count'] ?? 0} guest reviews'),
                                style: const TextStyle(color: Colors.grey, fontSize: 11),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),

                  // Reviews List
                  ...((h['reviews'] as List?) ?? []).take(5).map((rev) {
                    final int s = (rev['rating'] is int) ? rev['rating'] : 5;
                    return Container(
                      margin: const EdgeInsets.only(bottom: 10),
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                        boxShadow: [
                          BoxShadow(color: Colors.black.withValues(alpha: 0.02), blurRadius: 4, offset: const Offset(0, 2)),
                        ],
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              CircleAvatar(
                                radius: 14,
                                backgroundColor: const Color(0xFF003580),
                                child: Text((rev['guest_name'] ?? AppLocale.tr('ن', 'G'))[0], style: const TextStyle(color: Colors.white, fontSize: 12)),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(rev['guest_name'] ?? AppLocale.tr('نزيل', 'Guest'), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                                    Text(rev['time_ago'] ?? rev['date'] ?? AppLocale.tr('مؤخراً', 'Recently'), style: const TextStyle(color: Colors.grey, fontSize: 10)),
                                  ],
                                ),
                              ),
                              Row(
                                children: List.generate(s, (_) => const Icon(Icons.star, size: 12, color: Color(0xFFFEBB02))),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(rev['comment'] ?? '', style: const TextStyle(fontSize: 12, color: Color(0xFF334155), height: 1.3)),
                          if (rev['hotel_reply'] != null && rev['hotel_reply'].toString().trim().isNotEmpty) ...[
                            const SizedBox(height: 8),
                            Container(
                              width: double.infinity,
                              padding: const EdgeInsets.all(10),
                              decoration: BoxDecoration(
                                color: const Color(0xFFEFF6FF),
                                borderRadius: BorderRadius.circular(8),
                                border: Border.all(color: const Color(0xFFBFDBFE)),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Icon(Icons.reply_all, size: 14, color: Color(0xFF003580)),
                                      SizedBox(width: 4),
                                      Text(
                                        AppLocale.tr('رد إدارة الفندق 🏨', 'Hotel reply 🏨'),
                                        style: TextStyle(fontWeight: FontWeight.bold, fontSize: 11, color: Color(0xFF003580)),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    rev['hotel_reply'].toString(),
                                    style: const TextStyle(fontSize: 11, color: Color(0xFF1E3A8A)),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ],
                      ),
                    );
                  }),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// ============================================================================
// HOTEL REVIEWS BOTTOM SHEET (عرض التقييمات والريفيو وإضافة تقييم جديد)
// ============================================================================
class HotelReviewsBottomSheet extends StatefulWidget {
  final int hotelId;
  final String hotelName;
  final double currentRating;
  final int reviewsCount;
  final List<dynamic> initialReviews;

  const HotelReviewsBottomSheet({
    super.key,
    required this.hotelId,
    required this.hotelName,
    required this.currentRating,
    required this.reviewsCount,
    this.initialReviews = const [],
  });

  @override
  State<HotelReviewsBottomSheet> createState() => _HotelReviewsBottomSheetState();
}

class _HotelReviewsBottomSheetState extends State<HotelReviewsBottomSheet> {
  bool _isLoading = true;
  List<dynamic> _reviews = [];
  double _avgRating = 0;
  int _count = 0;

  @override
  void initState() {
    super.initState();
    _avgRating = widget.currentRating;
    _count = widget.reviewsCount;
    _reviews = List.from(widget.initialReviews);
    _fetchReviews();
  }

  /// Replying belongs to this hotel's own staff, not to guests.
  bool get _canReply {
    final u = MobileState.currentUser;
    if (u == null) return false;
    if (u['role'] == 'super_admin') return true;
    return u['hotel_id'] == widget.hotelId && const ['hotel_admin', 'admin', 'reception'].contains(u['role']);
  }

  Future<void> _fetchReviews() async {
    try {
      final res = await http.get(Uri.parse('${MobileState.apiUrl}/hotels/${widget.hotelId}/reviews'));
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          setState(() {
            _reviews = body['data']['data'] ?? [];
            _avgRating = (body['average_rating'] is num) ? (body['average_rating'] as num).toDouble() : widget.currentRating;
            _count = (body['reviews_count'] is num) ? (body['reviews_count'] as num).toInt() : widget.reviewsCount;
          });
        }
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  void _showAddReviewDialog() {
    int selectedRating = 5;
    final nameCtrl = TextEditingController(text: MobileState.currentUser?['name'] ?? '');
    final commentCtrl = TextEditingController();
    bool isSubmitting = false;

    showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (context, setDialogState) => Directionality(
          textDirection: AppLocale.direction,
          child: AlertDialog(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            title: Row(
              children: [
                Icon(Icons.star, color: Color(0xFFFEBB02)),
                SizedBox(width: 8),
                Text(AppLocale.tr('أضف تقييمك وتجربتك', 'Add your rating and experience'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
              ],
            ),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(AppLocale.tr('فندق: ${widget.hotelName}', 'Hotel: ${widget.hotelName}'), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13, color: Color(0xFF003580))),
                  const SizedBox(height: 12),
                  Text(AppLocale.tr('تقييمك الإجمالي:', 'Your overall rating:'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: List.generate(5, (index) {
                      final star = index + 1;
                      return IconButton(
                        icon: Icon(
                          star <= selectedRating ? Icons.star : Icons.star_border,
                          color: const Color(0xFFFEBB02),
                          size: 32,
                        ),
                        onPressed: () => setDialogState(() => selectedRating = star),
                      );
                    }),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: nameCtrl,
                    decoration: InputDecoration(
                      labelText: AppLocale.tr('اسمك (النزيل)', 'Your name'),
                      border: OutlineInputBorder(),
                      contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: commentCtrl,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: AppLocale.tr('اكتب رأيك وتجربتك في الإقامة...', 'Write about your stay...'),
                      border: OutlineInputBorder(),
                      contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: isSubmitting ? null : () => Navigator.pop(ctx),
                child: Text(AppLocale.tr('إلغاء', 'Cancel')),
              ),
              ElevatedButton(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF003580),
                  foregroundColor: Colors.white,
                ),
                onPressed: isSubmitting ? null : () async {
                  if (commentCtrl.text.trim().isEmpty) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: Text(AppLocale.tr('يرجى كتابة تعليق أو رأي حول الإقامة.', 'Please write a comment about your stay.'))),
                    );
                    return;
                  }
                  final messenger = ScaffoldMessenger.of(context);
                  final nav = Navigator.of(ctx);
                  setDialogState(() => isSubmitting = true);
                  try {
                    final res = await http.post(
                      Uri.parse('${MobileState.apiUrl}/hotels/${widget.hotelId}/reviews'),
                      headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        if (MobileState.token != null) 'Authorization': 'Bearer ${MobileState.token}',
                      },
                      body: jsonEncode({
                        'rating': selectedRating,
                        'guest_name': nameCtrl.text.trim().isNotEmpty ? nameCtrl.text.trim() : AppLocale.tr('نزيل موثوق', 'Verified guest'),
                        'comment': commentCtrl.text.trim(),
                      }),
                    );
                    if (res.statusCode != 200) {
                      await MobileState.expireIfUnauthorized(res);
                      messenger.showSnackBar(
                        SnackBar(content: Text(switch (res.statusCode) {
                          401 => AppLocale.tr('سجل الدخول أولاً لإضافة تقييمك.', 'Sign in first to add your review.'),
                          403 => AppLocale.tr('التقييم متاح لمن أقام في هذا الفندق فقط.', 'Only guests who have stayed at this hotel can rate it.'),
                          _ => AppLocale.tr('تعذر إرسال التقييم، حاول لاحقاً.', 'Could not send the review, try again later.'),
                        })),
                      );
                    }
                    if (res.statusCode == 200) {
                      nav.pop();
                      _fetchReviews();
                      messenger.showSnackBar(
                        SnackBar(
                          backgroundColor: Colors.green,
                          content: Text(AppLocale.tr('شكراً لمشاركتك! تم تسجيل تقييمك بنجاح.', 'Thank you! Your review has been recorded.')),
                        ),
                      );
                    }
                  } catch (_) {
                    messenger.showSnackBar(
                      SnackBar(content: Text(AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'))),
                    );
                  }
                  if (context.mounted) setDialogState(() => isSubmitting = false);
                },
                child: isSubmitting
                    ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : Text(AppLocale.tr('إرسال التقييم', 'Send review')),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showReplyDialog(Map<String, dynamic> review) {
    if (!MobileState.isLoggedIn) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('يرجى تسجيل الدخول أولاً للرد على تقييمات النزلاء.', 'Sign in first to reply to reviews.'))),
      );
      return;
    }

    final replyCtrl = TextEditingController(text: review['hotel_reply']?.toString() ?? '');
    bool isSubmitting = false;

    showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (context, setDialogState) => Directionality(
          textDirection: AppLocale.direction,
          child: AlertDialog(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            title: Row(
              children: [
                const Icon(Icons.reply, color: Color(0xFF003580)),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    AppLocale.tr('الرد على تقييم (${review['guest_name'] ?? 'النزيل'})', 'Reply to review (${review['guest_name'] ?? 'Guest'})'),
                    style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
                  ),
                ),
              ],
            ),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: const Color(0xFFF8FAFC),
                      borderRadius: BorderRadius.circular(8),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: Text(
                      '"${review['comment'] ?? ''}"',
                      style: const TextStyle(fontSize: 12, fontStyle: FontStyle.italic, color: Color(0xFF475569)),
                    ),
                  ),
                  const SizedBox(height: 12),
                  Text(AppLocale.tr('رد إدارة الفندق المعتمد:', 'Official hotel reply:'), style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  TextField(
                    controller: replyCtrl,
                    maxLines: 4,
                    decoration: InputDecoration(
                      hintText: AppLocale.tr('اكتب رد الفندق الترحيبي أو التوضيحي للنزيل...', 'Write the hotel\'s reply to the guest...'),
                      border: OutlineInputBorder(),
                      contentPadding: EdgeInsets.all(10),
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(ctx),
                child: Text(AppLocale.tr('إلغاء', 'Cancel')),
              ),
              ElevatedButton(
                style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white),
                onPressed: isSubmitting
                    ? null
                    : () async {
                        final replyText = replyCtrl.text.trim();
                        if (replyText.isEmpty) return;
                        final messenger = ScaffoldMessenger.of(context);
                        final nav = Navigator.of(ctx);
                        setDialogState(() => isSubmitting = true);
                        try {
                          final res = await http.post(
                            Uri.parse('${MobileState.apiUrl}/hotels/${widget.hotelId}/reviews/${review['id']}/reply'),
                            headers: {
                              'Authorization': 'Bearer ${MobileState.token}',
                              'Content-Type': 'application/json',
                              'Accept': 'application/json',
                            },
                            body: jsonEncode({'reply': replyText}),
                          );
                          if (res.statusCode == 200) {
                            nav.pop();
                            _fetchReviews();
                            messenger.showSnackBar(
                              SnackBar(
                                backgroundColor: Colors.green,
                                content: Text(AppLocale.tr('تم نشر رد إدارة الفندق بنجاح!', 'The hotel reply was published!')),
                              ),
                            );
                          } else {
                            final err = jsonDecode(res.body);
                            messenger.showSnackBar(
                              SnackBar(content: Text(err['message'] ?? AppLocale.tr('فشل نشر الرد.', 'Could not publish the reply.'))),
                            );
                          }
                        } catch (_) {
                          messenger.showSnackBar(
                            SnackBar(content: Text(AppLocale.tr('حدث خطأ أثناء إرسال الرد.', 'Something went wrong while sending the reply.'))),
                          );
                        }
                        if (ctx.mounted) setDialogState(() => isSubmitting = false);
                      },
                child: Text(isSubmitting ? AppLocale.tr('جارٍ النشر...', 'Publishing...') : AppLocale.tr('نشر الرد', 'Publish reply')),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.85,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          // Drag handle
          Center(
            child: Container(
              margin: const EdgeInsets.only(top: 10, bottom: 6),
              width: 40,
              height: 4,
              decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2)),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        AppLocale.tr('تقييمات وآراء النزلاء (الريفيو)', 'Guest ratings and reviews'),
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                      ),
                      Text(
                        widget.hotelName,
                        style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: const Icon(Icons.close),
                ),
              ],
            ),
          ),
          // Overall Rating Box
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 16),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF003580), Color(0xFF0052B4)],
                begin: Alignment.topRight,
                end: Alignment.bottomLeft,
              ),
              borderRadius: BorderRadius.circular(14),
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  decoration: BoxDecoration(
                    color: const Color(0xFFFEBB02),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.star, color: Color(0xFF003580), size: 18),
                      const SizedBox(width: 4),
                      Text(
                        _count > 0 ? _avgRating.toStringAsFixed(1) : AppLocale.tr('جديد', 'New'),
                        style: const TextStyle(color: Color(0xFF003580), fontWeight: FontWeight.bold, fontSize: 17),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _count == 0 ? AppLocale.tr('لا توجد تقييمات بعد', 'No reviews yet') : _avgRating >= 4.5 ? AppLocale.tr('تقييم ممتاز جداً', 'Outstanding rating') : (_avgRating >= 4.0 ? AppLocale.tr('تقييم رائع', 'Wonderful rating') : AppLocale.tr('تقييم جيد', 'Good rating')),
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      Text(
                        AppLocale.tr('بناءً على $_count تقييم من النزلاء', 'Based on $_count guest reviews'),
                        style: const TextStyle(color: Color(0xFFE2E8F0), fontSize: 11),
                      ),
                    ],
                  ),
                ),
                ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: Colors.white,
                    foregroundColor: const Color(0xFF003580),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                  ),
                  onPressed: _showAddReviewDialog,
                  child: Text(AppLocale.tr('أضف تقييمك', 'Add your review'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          const Divider(height: 1),
          // Reviews List
          Expanded(
            child: _isLoading && _reviews.isEmpty
                ? const Center(child: CircularProgressIndicator())
                : _reviews.isEmpty
                    ? Center(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            const Icon(Icons.rate_review_outlined, size: 54, color: Colors.grey),
                            const SizedBox(height: 10),
                            Text(AppLocale.tr('لا توجد تقييمات مكتوبة لهذا الفندق حتى الآن.', 'There are no written reviews for this hotel yet.'), style: TextStyle(color: Colors.grey)),
                            const SizedBox(height: 12),
                            ElevatedButton(
                              onPressed: _showAddReviewDialog,
                              child: Text(AppLocale.tr('كن أول من يكتب تقييماً', 'Be the first to write a review')),
                            ),
                          ],
                        ),
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.all(16),
                        itemCount: _reviews.length,
                        separatorBuilder: (ctx, idx) => const Divider(height: 16),
                        itemBuilder: (ctx, idx) {
                          final r = _reviews[idx];
                          final int stars = (r['rating'] is int) ? r['rating'] : 5;
                          return Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const CircleAvatar(
                                    radius: 16,
                                    backgroundColor: Color(0xFFE2E8F0),
                                    child: Icon(Icons.person, size: 18, color: Color(0xFF003580)),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          r['guest_name'] ?? AppLocale.tr('نزيل تم التحقق منه', 'Verified guest'),
                                          style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                        ),
                                        Text(
                                          r['time_ago'] ?? r['date'] ?? AppLocale.tr('مؤخراً', 'Recently'),
                                          style: const TextStyle(color: Colors.grey, fontSize: 11),
                                        ),
                                      ],
                                    ),
                                  ),
                                  Row(
                                    children: List.generate(
                                      stars,
                                      (_) => const Icon(Icons.star, size: 14, color: Color(0xFFFEBB02)),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text(
                                r['comment'] ?? '',
                                style: const TextStyle(fontSize: 13, color: Color(0xFF334155), height: 1.4),
                              ),
                              if (r['hotel_reply'] != null && r['hotel_reply'].toString().trim().isNotEmpty) ...[
                                const SizedBox(height: 8),
                                Container(
                                  width: double.infinity,
                                  padding: const EdgeInsets.all(10),
                                  decoration: BoxDecoration(
                                    color: const Color(0xFFEFF6FF),
                                    borderRadius: BorderRadius.circular(8),
                                    border: Border.all(color: const Color(0xFFBFDBFE)),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Icon(Icons.reply_all, size: 14, color: Color(0xFF003580)),
                                          SizedBox(width: 4),
                                          Text(
                                            AppLocale.tr('رد إدارة الفندق 🏨', 'Hotel reply 🏨'),
                                            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 11, color: Color(0xFF003580)),
                                          ),
                                        ],
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        r['hotel_reply'].toString(),
                                        style: const TextStyle(fontSize: 12, color: Color(0xFF1E3A8A)),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                              if (_canReply) Align(
                                alignment: Alignment.centerLeft,
                                child: TextButton.icon(
                                  style: TextButton.styleFrom(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                    visualDensity: VisualDensity.compact,
                                  ),
                                  onPressed: () => _showReplyDialog(r),
                                  icon: const Icon(Icons.reply, size: 14, color: Color(0xFF003580)),
                                  label: Text(
                                    (r['hotel_reply'] != null && r['hotel_reply'].toString().trim().isNotEmpty) ? AppLocale.tr('تعديل رد الفندق', 'Edit hotel reply') : AppLocale.tr('الرد كإدارة الفندق', 'Reply as hotel'),
                                    style: const TextStyle(fontSize: 11, color: Color(0xFF003580), fontWeight: FontWeight.bold),
                                  ),
                                ),
                              ),
                            ],
                          );
                        },
                      ),
          ),
        ],
      ),
    );
  }
}

// ============================================================================
// COMPLAINTS BOTTOM SHEET (مركز الشكاوى والمقترحات للنزلاء)
// ============================================================================
class ComplaintsBottomSheet extends StatefulWidget {
  final List<dynamic> hotels;
  final VoidCallback onOpenAuth;

  const ComplaintsBottomSheet({
    super.key,
    required this.hotels,
    required this.onOpenAuth,
  });

  @override
  State<ComplaintsBottomSheet> createState() => _ComplaintsBottomSheetState();
}

class _ComplaintsBottomSheetState extends State<ComplaintsBottomSheet> with SingleTickerProviderStateMixin {
  late TabController _tabController;
  int? _selectedHotelId;
  String _selectedCategory = 'service';
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _roomCtrl = TextEditingController();
  final _titleCtrl = TextEditingController();
  final _messageCtrl = TextEditingController();
  bool _isSubmitting = false;
  bool _isLoadingComplaints = true;
  List<dynamic> _myComplaints = [];

  final List<Map<String, String>> _categories = [
    {'key': 'service', 'label': AppLocale.tr('خدمة الغرف', 'Room service')},
    {'key': 'cleanliness', 'label': AppLocale.tr('النظافة', 'Cleanliness')},
    {'key': 'maintenance', 'label': AppLocale.tr('صيانة', 'Maintenance')},
    {'key': 'reception', 'label': AppLocale.tr('الاستقبال', 'Reception')},
    {'key': 'suggestion', 'label': AppLocale.tr('اقتراح تحسين', 'Suggestion')},
    {'key': 'other', 'label': AppLocale.tr('أخرى', 'Other')},
  ];

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    if (widget.hotels.isNotEmpty) {
      _selectedHotelId = widget.hotels[0]['id'];
    }
    if (MobileState.currentUser != null) {
      _nameCtrl.text = MobileState.currentUser!['name'] ?? '';
      _phoneCtrl.text = MobileState.currentUser!['phone'] ?? '';
    }
    _fetchMyComplaints();
  }

  @override
  void dispose() {
    _tabController.dispose();
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _roomCtrl.dispose();
    _titleCtrl.dispose();
    _messageCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchMyComplaints() async {
    setState(() => _isLoadingComplaints = true);
    try {
      final uri = Uri.parse('${MobileState.apiUrl}/my-complaints');

      final res = await http.get(
        uri,
        headers: {
          'Accept': 'application/json',
          if (MobileState.token != null) 'Authorization': 'Bearer ${MobileState.token}',
        },
      );

      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          setState(() {
            _myComplaints = body['data'] ?? [];
          });
        }
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoadingComplaints = false);
  }

  Future<void> _submitComplaint() async {
    if (_titleCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('يرجى إدخال موضوع أو عنوان الشكوى / المقترح.', 'Please enter a subject for the complaint / suggestion.'))),
      );
      return;
    }
    if (_messageCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('يرجى كتابة تفاصيل الشكوى أو المقترح.', 'Please write the details.'))),
      );
      return;
    }
    if (_selectedHotelId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('يرجى اختيار الفندق المعني.', 'Please choose the hotel.'))),
      );
      return;
    }

    setState(() => _isSubmitting = true);
    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/complaints'),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          if (MobileState.token != null) 'Authorization': 'Bearer ${MobileState.token}',
        },
        body: jsonEncode({
          'hotel_id': _selectedHotelId,
          'category': _selectedCategory,
          'title': _titleCtrl.text.trim(),
          'message': _messageCtrl.text.trim(),
          'guest_name': _nameCtrl.text.trim(),
          'phone': _phoneCtrl.text.trim(),
          'room_number': _roomCtrl.text.trim(),
        }),
      );

      final body = jsonDecode(res.body);
      if (res.statusCode == 200) {
        _titleCtrl.clear();
        _messageCtrl.clear();
        _roomCtrl.clear();
        _fetchMyComplaints();
        _tabController.animateTo(1);

        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              backgroundColor: Colors.green,
              content: Text(body['message'] ?? AppLocale.tr('تم إرسال الشكوى بنجاح وسيتم التواصل معك.', 'Your complaint was sent and the hotel will follow up.')),
            ),
          );
        }
      } else {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              backgroundColor: Colors.red,
              content: Text(body['message'] ?? AppLocale.tr('حدث خطأ أثناء الإرسال.', 'Something went wrong while sending.')),
            ),
          );
        }
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: Colors.red, content: Text(AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'))),
        );
      }
    }
    if (mounted) setState(() => _isSubmitting = false);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.88,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          // Drag handle
          Center(
            child: Container(
              margin: const EdgeInsets.only(top: 10, bottom: 6),
              width: 40,
              height: 4,
              decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2)),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(
                  children: [
                    Icon(Icons.support_agent, color: Color(0xFF003580), size: 24),
                    SizedBox(width: 8),
                    Text(
                      AppLocale.tr('مركز الشكاوى والمقترحات للنزلاء', 'Guest complaints and suggestions'),
                      style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                    ),
                  ],
                ),
                IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close)),
              ],
            ),
          ),
          TabBar(
            controller: _tabController,
            labelColor: const Color(0xFF003580),
            unselectedLabelColor: Colors.grey,
            indicatorColor: const Color(0xFF003580),
            indicatorWeight: 3,
            tabs: [
              Tab(icon: Icon(Icons.edit_note), text: AppLocale.tr('تقديم شكوى / مقترح', 'Submit')),
              Tab(icon: Icon(Icons.track_changes), text: AppLocale.tr('متابعة شكاويي', 'My complaints')),
            ],
          ),
          Expanded(
            child: TabBarView(
              controller: _tabController,
              children: [
                // Tab 1: Submit Form
                SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEBB02).withValues(alpha: 0.15),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFFEBB02)),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.info_outline, color: Color(0xFF003580), size: 20),
                            SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                AppLocale.tr('صوتك مسموع! يتم تحويل شكواك فورياً إلى إدارة الفندق وقسم الاستقبال لمعالجتها على وجه السرعة.', 'We are listening! Your complaint goes straight to the hotel management and reception.'),
                                style: TextStyle(fontSize: 11, color: Color(0xFF0F172A), fontWeight: FontWeight.w500),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 14),

                      // Select Hotel
                      Text(AppLocale.tr('الفندق المعني:', 'Hotel:'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                      const SizedBox(height: 6),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        decoration: BoxDecoration(
                          border: Border.all(color: Colors.grey.shade300),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: DropdownButtonHideUnderline(
                          child: DropdownButton<int>(
                            isExpanded: true,
                            value: _selectedHotelId,
                            items: widget.hotels.map((h) {
                              return DropdownMenuItem<int>(
                                value: h['id'],
                                child: Text('${h['name']} (${h['province'] ?? ''})'),
                              );
                            }).toList(),
                            onChanged: (val) => setState(() => _selectedHotelId = val),
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),

                      // Category Selector
                      Text(AppLocale.tr('نوع الشكوى / التصنيف:', 'Category:'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                      const SizedBox(height: 6),
                      Wrap(
                        spacing: 8,
                        children: _categories.map((c) {
                          final isSelected = _selectedCategory == c['key'];
                          return ChoiceChip(
                            label: Text(c['label']!, style: TextStyle(fontSize: 12, color: isSelected ? Colors.white : Colors.black87)),
                            selected: isSelected,
                            selectedColor: const Color(0xFF003580),
                            backgroundColor: const Color(0xFFF1F5F9),
                            onSelected: (_) => setState(() => _selectedCategory = c['key']!),
                          );
                        }).toList(),
                      ),
                      const SizedBox(height: 12),

                      // Guest info
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: _nameCtrl,
                              decoration: InputDecoration(
                                labelText: AppLocale.tr('اسم النزيل', 'Guest name'),
                                border: OutlineInputBorder(),
                                contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: TextField(
                              controller: _phoneCtrl,
                              keyboardType: TextInputType.phone,
                              decoration: InputDecoration(
                                labelText: AppLocale.tr('رقم الهاتف للتواصل', 'Contact phone'),
                                border: OutlineInputBorder(),
                                contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              ),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),

                      TextField(
                        controller: _roomCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('رقم الغرفة (اختياري)', 'Room number (optional)'),
                          hintText: AppLocale.tr('مثال: 204 أو جناح 10', 'e.g. 204 or suite 10'),
                          border: OutlineInputBorder(),
                          contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        ),
                      ),
                      const SizedBox(height: 12),

                      TextField(
                        controller: _titleCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('عنوان الشكوى أو المقترح *', 'Subject *'),
                          hintText: AppLocale.tr('مثال: ضعف التكييف، خدمة الغرف، اقتراح تحسين الإفطار', 'e.g. weak air conditioning, room service, breakfast ideas'),
                          border: OutlineInputBorder(),
                          contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        ),
                      ),
                      const SizedBox(height: 12),

                      TextField(
                        controller: _messageCtrl,
                        maxLines: 4,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('تفاصيل الشكوى أو المقترح بالكامل *', 'Full details *'),
                          hintText: AppLocale.tr('يرجى كتابة التفاصيل الدقيقة لنتمكن من مساعدتك بأفضل شكل...', 'Please write the details so we can help you properly...'),
                          border: OutlineInputBorder(),
                          contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        ),
                      ),
                      const SizedBox(height: 18),

                      SizedBox(
                        width: double.infinity,
                        height: 48,
                        child: ElevatedButton.icon(
                          style: ElevatedButton.styleFrom(
                            backgroundColor: const Color(0xFF003580),
                            foregroundColor: Colors.white,
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          ),
                          onPressed: _isSubmitting ? null : _submitComplaint,
                          icon: _isSubmitting
                              ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                              : const Icon(Icons.send_rounded),
                          label: Text(_isSubmitting ? AppLocale.tr('جارٍ الإرسال...', 'Sending...') : AppLocale.tr('إرسال الشكوى / المقترح للإدارة', 'Send to management'), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                      ),
                      const SizedBox(height: 20),
                    ],
                  ),
                ),

                // Tab 2: My Complaints List
                _isLoadingComplaints
                    ? const Center(child: CircularProgressIndicator())
                    : _myComplaints.isEmpty
                        ? Center(
                            child: Padding(
                              padding: const EdgeInsets.all(24),
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  const Icon(Icons.inbox_outlined, size: 56, color: Colors.grey),
                                  const SizedBox(height: 12),
                                  Text(AppLocale.tr('لا توجد شكاوى أو مقترحات مسجلة باسمك حالياً.', 'You have no complaints or suggestions yet.'), style: TextStyle(color: Colors.grey, fontSize: 14)),
                                  const SizedBox(height: 8),
                                  TextButton.icon(
                                    icon: const Icon(Icons.refresh),
                                    label: Text(AppLocale.tr('تحديث', 'Refresh')),
                                    onPressed: _fetchMyComplaints,
                                  ),
                                ],
                              ),
                            ),
                          )
                        : RefreshIndicator(
                            onRefresh: _fetchMyComplaints,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: _myComplaints.length,
                              separatorBuilder: (ctx, idx) => const SizedBox(height: 12),
                              itemBuilder: (ctx, idx) {
                                final item = _myComplaints[idx];
                                final status = item['status'] ?? 'new';
                                Color statusColor = Colors.blue;
                                String statusText = AppLocale.status(item['status'], item['status_label']);
                                if (status == 'closed') {
                                  statusColor = Colors.green;
                                } else if (status == 'in_progress') {
                                  statusColor = Colors.orange;
                                }

                                return Container(
                                  padding: const EdgeInsets.all(14),
                                  decoration: BoxDecoration(
                                    color: Colors.white,
                                    borderRadius: BorderRadius.circular(12),
                                    border: Border.all(color: Colors.grey.shade200),
                                    boxShadow: [
                                      BoxShadow(color: Colors.black.withValues(alpha: 0.03), blurRadius: 6, offset: const Offset(0, 2)),
                                    ],
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Expanded(
                                            child: Text(
                                              item['hotel_name'] ?? AppLocale.tr('فندق', 'Hotel'),
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF003580)),
                                            ),
                                          ),
                                          Container(
                                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                            decoration: BoxDecoration(
                                              color: statusColor.withValues(alpha: 0.12),
                                              borderRadius: BorderRadius.circular(6),
                                              border: Border.all(color: statusColor),
                                            ),
                                            child: Text(
                                              statusText,
                                              style: TextStyle(color: statusColor, fontSize: 11, fontWeight: FontWeight.bold),
                                            ),
                                          ),
                                        ],
                                      ),
                                      const SizedBox(height: 6),
                                      Text(
                                        item['title'] ?? '',
                                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14, color: Color(0xFF0F172A)),
                                      ),
                                      const SizedBox(height: 4),
                                      Text(
                                        item['message'] ?? '',
                                        style: const TextStyle(fontSize: 12, color: Color(0xFF475569)),
                                      ),
                                      if (item['response'] != null && item['response'].toString().trim().isNotEmpty) ...[
                                        const SizedBox(height: 10),
                                        Container(
                                          padding: const EdgeInsets.all(10),
                                          decoration: BoxDecoration(
                                            color: const Color(0xFFF0FDF4),
                                            borderRadius: BorderRadius.circular(8),
                                            border: Border.all(color: const Color(0xFF86EFAC)),
                                          ),
                                          child: Row(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              const Icon(Icons.mark_chat_read, color: Color(0xFF16A34A), size: 16),
                                              const SizedBox(width: 6),
                                              Expanded(
                                                child: Column(
                                                  crossAxisAlignment: CrossAxisAlignment.start,
                                                  children: [
                                                    Text(AppLocale.tr('رد إدارة الفندق الرسمي:', 'Official hotel reply:'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 11, color: Color(0xFF15803D))),
                                                    const SizedBox(height: 2),
                                                    Text(
                                                      item['response'],
                                                      style: const TextStyle(fontSize: 12, color: Color(0xFF166534)),
                                                    ),
                                                  ],
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                      const SizedBox(height: 8),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Text(
                                            item['time_ago'] ?? item['created_at'] ?? '',
                                            style: const TextStyle(color: Colors.grey, fontSize: 10),
                                          ),
                                          if (item['room_number'] != null)
                                            Text(AppLocale.tr('غرفة: ${item['room_number']}', 'Room: ${item['room_number']}'), style: const TextStyle(color: Colors.grey, fontSize: 10)),
                                        ],
                                      ),
                                    ],
                                  ),
                                );
                              },
                            ),
                          ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

// ============================================================================
// NOTIFICATIONS BOTTOM SHEET (مركز الإشعارات والتنبيهات)
// ============================================================================
class NotificationsBottomSheet extends StatefulWidget {
  final VoidCallback onOpenAuth;
  final VoidCallback onUpdated;

  const NotificationsBottomSheet({
    super.key,
    required this.onOpenAuth,
    required this.onUpdated,
  });

  @override
  State<NotificationsBottomSheet> createState() => _NotificationsBottomSheetState();
}

class _NotificationsBottomSheetState extends State<NotificationsBottomSheet> {
  bool _isLoading = true;
  List<dynamic> _notifications = [];
  int _unreadCount = 0;

  @override
  void initState() {
    super.initState();
    _fetchNotifications();
  }

  Future<void> _fetchNotifications() async {
    if (!MobileState.isLoggedIn) {
      if (mounted) {
        setState(() {
          _isLoading = false;
          _notifications = [
            {
              'id': 101,
              'title' : AppLocale.tr('أهلاً بك في بوابة الحجز الفندقي', 'Welcome to the hotel booking portal'),
              'message': AppLocale.tr('استكشف الفنادق والعروض، وأرسل طلب حجزك مباشرة من التطبيق.', 'Explore hotels and offers, and send your booking request from the app.'),
              'type': 'welcome',
              'icon': '🏨',
              'is_read': false,
              'time_ago': AppLocale.tr('الآن', 'Now'),
            },
          ];
          _unreadCount = 1;
        });
      }
      return;
    }

    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/notifications'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          setState(() {
            _notifications = body['data'] ?? [];
            _unreadCount = body['unread_count'] ?? 0;
          });
        }
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  Future<void> _markAllAsRead() async {
    if (!MobileState.isLoggedIn) {
      setState(() {
        for (var n in _notifications) {
          n['is_read'] = true;
        }
        _unreadCount = 0;
      });
      return;
    }

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/notifications/read-all'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        setState(() {
          for (var n in _notifications) {
            n['is_read'] = true;
          }
          _unreadCount = 0;
        });
        widget.onUpdated();
      }
    } catch (_) {}
  }

  Future<void> _markSingleRead(int id) async {
    if (!MobileState.isLoggedIn) return;
    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/notifications/$id/read'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        setState(() {
          final idx = _notifications.indexWhere((n) => n['id'] == id);
          if (idx != -1) {
            _notifications[idx]['is_read'] = true;
            if (_unreadCount > 0) _unreadCount--;
          }
        });
        widget.onUpdated();
      }
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.85,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          // Drag handle
          Center(
            child: Container(
              margin: const EdgeInsets.only(top: 10, bottom: 6),
              width: 40,
              height: 4,
              decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2)),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(
                  children: [
                    const Icon(Icons.notifications_active, color: Color(0xFF003580), size: 24),
                    const SizedBox(width: 8),
                    Text(
                      AppLocale.tr('الإشعارات والتنبيهات', 'Notifications'),
                      style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: Color(0xFF0F172A)),
                    ),
                    if (_unreadCount > 0) ...[
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(color: Colors.redAccent, borderRadius: BorderRadius.circular(10)),
                        child: Text(AppLocale.tr('$_unreadCount جديد', '$_unreadCount new'), style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold)),
                      ),
                    ],
                  ],
                ),
                Row(
                  children: [
                    if (_unreadCount > 0)
                      TextButton(
                        onPressed: _markAllAsRead,
                        child: Text(AppLocale.tr('تحديد الكل كمقروء', 'Mark all as read'), style: TextStyle(fontSize: 11)),
                      ),
                    IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close)),
                  ],
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (!MobileState.isLoggedIn)
            Container(
              margin: const EdgeInsets.all(12),
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFFEFF6FF),
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: const Color(0xFFBFDBFE)),
              ),
              child: Row(
                children: [
                  const Icon(Icons.info_outline, color: Color(0xFF003580), size: 20),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(AppLocale.tr('سجل الدخول لاستلام إشعارات حجوزاتك والرد على الشكاوى في الوقت الفعلي.', 'Sign in to receive booking notifications and complaint replies.'), style: TextStyle(fontSize: 11, color: Color(0xFF1E3A8A))),
                  ),
                  TextButton(
                    onPressed: () {
                      Navigator.pop(context);
                      widget.onOpenAuth();
                    },
                    child: Text(AppLocale.tr('دخول', 'Sign in'), style: TextStyle(fontWeight: FontWeight.bold)),
                  ),
                ],
              ),
            ),
          Expanded(
            child: _isLoading
                ? const Center(child: CircularProgressIndicator())
                : _notifications.isEmpty
                    ? Center(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            const Icon(Icons.notifications_none, size: 54, color: Colors.grey),
                            const SizedBox(height: 10),
                            Text(AppLocale.tr('لا توجد إشعارات جديدة حالياً.', 'No new notifications.'), style: TextStyle(color: Colors.grey, fontSize: 14)),
                          ],
                        ),
                      )
                    : RefreshIndicator(
                        onRefresh: _fetchNotifications,
                        child: ListView.separated(
                          padding: const EdgeInsets.all(14),
                          itemCount: _notifications.length,
                          separatorBuilder: (ctx, idx) => const Divider(height: 12),
                          itemBuilder: (ctx, idx) {
                            final n = _notifications[idx];
                            final isRead = (n['is_read'] == true || n['is_read'] == 1);
                            return InkWell(
                              borderRadius: BorderRadius.circular(10),
                              onTap: () {
                                if (!isRead && n['id'] != null) {
                                  _markSingleRead(n['id']);
                                }
                              },
                              child: Container(
                                padding: const EdgeInsets.all(10),
                                decoration: BoxDecoration(
                                  color: isRead ? Colors.transparent : const Color(0xFFF0F7FF),
                                  borderRadius: BorderRadius.circular(10),
                                  border: isRead ? null : Border.all(color: const Color(0xFFBAE6FD)),
                                ),
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Container(
                                      width: 38,
                                      height: 38,
                                      decoration: BoxDecoration(
                                        color: isRead ? Colors.grey.shade100 : const Color(0xFF003580).withValues(alpha: 0.1),
                                        shape: BoxShape.circle,
                                      ),
                                      child: Center(
                                        child: Text(
                                          n['icon'] ?? '🔔',
                                          style: const TextStyle(fontSize: 18),
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Row(
                                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                            children: [
                                              Expanded(
                                                child: Text(
                                                  n['title'] ?? '',
                                                  style: TextStyle(
                                                    fontWeight: isRead ? FontWeight.w600 : FontWeight.bold,
                                                    fontSize: 13,
                                                    color: isRead ? const Color(0xFF334155) : const Color(0xFF0F172A),
                                                  ),
                                                ),
                                              ),
                                              if (!isRead)
                                                Container(
                                                  width: 8,
                                                  height: 8,
                                                  decoration: const BoxDecoration(color: Color(0xFF003580), shape: BoxShape.circle),
                                                ),
                                            ],
                                          ),
                                          const SizedBox(height: 4),
                                          Text(
                                            n['message'] ?? '',
                                            style: TextStyle(
                                              fontSize: 12,
                                              color: isRead ? Colors.grey.shade600 : const Color(0xFF334155),
                                            ),
                                          ),
                                          const SizedBox(height: 6),
                                          Text(
                                            n['time_ago'] ?? n['created_at'] ?? '',
                                            style: const TextStyle(color: Colors.grey, fontSize: 10),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}
// ============================================================================
// ============================================================================
// GOOGLE MAPS & MESSAGING HELPERS
// ============================================================================
/// A room may be priced in one currency only; never show the other as zero.
String priceText(dynamic usd, dynamic syp, [int nights = 1]) {
  final u = (num.tryParse('$usd') ?? 0) * nights;
  final s = (num.tryParse('$syp') ?? 0) * nights;
  String n(num v) => v == v.roundToDouble() ? v.toStringAsFixed(0) : v.toStringAsFixed(2);
  final parts = [if (u > 0) '\$${n(u)}', if (s > 0) AppLocale.tr('${n(s)} ل.س', 'SYP ${n(s)}')];
  return parts.isEmpty ? AppLocale.tr('السعر عند الاستقبال', 'Price at reception') : parts.join(' / ');
}

Future<void> openGoogleMaps(BuildContext context, Map<String, dynamic> hotel) async {
  String? urlStr = hotel['google_maps_url']?.toString().trim();
  if (urlStr == null || urlStr.isEmpty) {
    final query = Uri.encodeComponent('${hotel['name'] ?? ''} ${hotel['province'] ?? ''} ${hotel['address'] ?? ''}');
    urlStr = 'https://www.google.com/maps/search/?api=1&query=$query';
  }

  try {
    final uri = Uri.parse(urlStr);
    final launched = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!launched) {
      await launchUrl(uri, mode: LaunchMode.platformDefault);
    }
  } catch (_) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('تعذر فتح تطبيق الخرائط. يرجى التحقق من الرابط أو اتصالك بالإنترنت.', 'Could not open the maps app. Check the link or your internet connection.'))),
      );
    }
  }
}

Future<void> openHotelMessageDialog(BuildContext context, Map<String, dynamic> hotel, VoidCallback onOpenAuth) async {
  if (!MobileState.isLoggedIn) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(AppLocale.tr('يرجى تسجيل الدخول أولاً للتواصل ومراسلة إدارة الفندق.', 'Sign in first to message the hotel.'))),
    );
    onOpenAuth();
    return;
  }

  int? contactUserId;
  try {
    final res = await http.get(
      Uri.parse('${MobileState.apiUrl}/hotels/${hotel['id']}/contact-user'),
      headers: {
        'Authorization': 'Bearer ${MobileState.token}',
        'Accept': 'application/json',
      },
    );
    if (res.statusCode == 200) {
      final body = jsonDecode(res.body);
      contactUserId = body['contact_user']?['id'];
    }
  } catch (_) {}

  if (contactUserId == null) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AppLocale.tr('تعذر تحديد حساب إدارة هذا الفندق حالياً.', 'Could not find this hotel\'s contact account.'))),
      );
    }
    return;
  }

  final msgCtrl = TextEditingController();
  if (!context.mounted) return;

  showDialog(
    context: context,
    builder: (ctx) => Directionality(
      textDirection: AppLocale.direction,
      child: AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Row(
          children: [
            const Icon(Icons.chat_bubble_outline, color: Color(0xFF003580)),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                AppLocale.tr('مراسلة إدارة ${hotel['name']}', 'Message ${hotel['name']}'),
                style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
              ),
            ),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(AppLocale.tr('اكتب رسالتك أو استفسارك وسيصل فوراً إلى إدارة واستقبال الفندق:', 'Write your message and it goes to the hotel management and reception:'), style: TextStyle(fontSize: 12, color: Colors.grey)),
            const SizedBox(height: 12),
            TextField(
              controller: msgCtrl,
              maxLines: 4,
              decoration: InputDecoration(
                hintText: AppLocale.tr('اكتب نص رسالتك هنا...', 'Type your message...'),
                border: OutlineInputBorder(),
                contentPadding: EdgeInsets.all(12),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(AppLocale.tr('إلغاء', 'Cancel'))),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white),
            onPressed: () async {
              final text = msgCtrl.text.trim();
              if (text.isEmpty) return;
              Navigator.pop(ctx);
              try {
                final sendRes = await http.post(
                  Uri.parse('${MobileState.apiUrl}/chat/send'),
                  headers: {
                    'Authorization': 'Bearer ${MobileState.token}',
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                  },
                  body: jsonEncode({
                    'receiver_id': contactUserId,
                    'body': text,
                  }),
                );
                if (sendRes.statusCode == 200 || sendRes.statusCode == 201) {
                  if (context.mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: Text(AppLocale.tr('تم إرسال رسالتك بنجاح!', 'Your message was sent!'))),
                    );
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => Directionality(
                          textDirection: AppLocale.direction,
                          child: ConversationChatScreen(
                            contact: {
                              'id': contactUserId,
                              'name': hotel['name'] ?? AppLocale.tr('إدارة الفندق', 'Hotel management'),
                              'role': 'hotel_manager',
                              'hotel_name': hotel['name'],
                            },
                          ),
                        ),
                      ),
                    );
                  }
                } else if (context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(AppLocale.tr('تعذر إرسال الرسالة.', 'Could not send the message.'))),
                  );
                }
              } catch (_) {
                if (context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'))),
                  );
                }
              }
            },
            child: Text(AppLocale.tr('إرسال الآن', 'Send')),
          ),
        ],
      ),
    ),
  );
}

// ============================================================================
// 4. MESSENGER SCREEN (قائمة المحادثات السابقة فقط مثل الماسنجر)
// ============================================================================
class MessengerScreen extends StatefulWidget {
  final VoidCallback onOpenAuth;
  const MessengerScreen({super.key, required this.onOpenAuth});

  @override
  State<MessengerScreen> createState() => _MessengerScreenState();
}

class _MessengerScreenState extends State<MessengerScreen> {
  List<dynamic> _conversations = [];
  bool _isLoading = false;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    if (MobileState.isLoggedIn) {
      _fetchConversations();
      _refreshTimer = Timer.periodic(const Duration(seconds: 8), (_) {
        if (mounted && MobileState.isLoggedIn) {
          _fetchConversations(silent: true);
        }
      });
    }
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  Future<void> _fetchConversations({bool silent = false}) async {
    if (!silent) setState(() => _isLoading = true);
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/chat/conversations'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          setState(() {
            _conversations = body['data'] ?? [];
          });
        }
      }
    } catch (_) {}
    if (!silent && mounted) setState(() => _isLoading = false);
  }

  @override
  Widget build(BuildContext context) {
    if (!MobileState.isLoggedIn) {
      return Scaffold(
        appBar: AppBar(
          title: Text(AppLocale.tr('الرسائل والمحادثات', 'Messages and conversations')),
          backgroundColor: const Color(0xFF003580),
          foregroundColor: Colors.white,
        ),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(Icons.forum_outlined, size: 68, color: Color(0xFF003580)),
                const SizedBox(height: 16),
                Text(AppLocale.tr('صندوق الرسائل والمحادثات المباشرة', 'Direct messages'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                Text(
                  AppLocale.tr('سجل الدخول للتواصل مع إدارات الفنادق ومتابعة استفساراتك وحجوزاتك السابقة مثل الماسنجر.', 'Sign in to contact hotels and follow your questions and bookings.'),
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Colors.grey, fontSize: 13),
                ),
                const SizedBox(height: 24),
                ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF003580),
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                  ),
                  onPressed: widget.onOpenAuth,
                  icon: const Icon(Icons.login),
                  label: Text(AppLocale.tr('تسجيل الدخول / إنشاء حساب', 'Sign in / Create account')),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(AppLocale.tr('💬 الرسائل والمحادثات', '💬 Messages')),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
        actions: [
          IconButton(
            onPressed: () => _fetchConversations(),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: _isLoading && _conversations.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : _conversations.isEmpty
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(28),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        const Icon(Icons.chat_bubble_outline, size: 64, color: Colors.grey),
                        const SizedBox(height: 14),
                        Text(AppLocale.tr('لا توجد محادثات سابقة حالياً', 'No conversations yet'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                        const SizedBox(height: 8),
                        Text(
                          AppLocale.tr('يظهر هنا فقط من قمت بمراسلتهم سابقاً أو من أرسلوا لك رسائل (مثل الماسنجر).\nيمكنك بدء محادثة جديدة عبر الضغط على "مراسلة الفندق" في بطاقة الفندق.', 'Only people you have messaged, or who messaged you, appear here.\nStart a new conversation with "Message hotel" on a hotel card.'),
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Colors.grey, fontSize: 12),
                        ),
                        const SizedBox(height: 20),
                        OutlinedButton.icon(
                          onPressed: () => _fetchConversations(),
                          icon: const Icon(Icons.refresh),
                          label: Text(AppLocale.tr('تحديث المحادثات', 'Refresh conversations')),
                        ),
                      ],
                    ),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: () => _fetchConversations(),
                  child: ListView.separated(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    itemCount: _conversations.length,
                    separatorBuilder: (ctx, i) => const Divider(height: 1),
                    itemBuilder: (ctx, i) {
                      final c = _conversations[i];
                      final unread = (c['unread_count'] is int) ? c['unread_count'] as int : 0;
                      return ListTile(
                        leading: Stack(
                          children: [
                            CircleAvatar(
                              radius: 24,
                              backgroundColor: const Color(0xFF003580),
                              child: Text(
                                (c['name'] ?? AppLocale.tr('ف', 'H'))[0],
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                              ),
                            ),
                            if (unread > 0)
                              Positioned(
                                right: 0,
                                top: 0,
                                child: Container(
                                  padding: const EdgeInsets.all(4),
                                  decoration: const BoxDecoration(color: Colors.red, shape: BoxShape.circle),
                                  child: Text(
                                    '$unread',
                                    style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
                                  ),
                                ),
                              ),
                          ],
                        ),
                        title: Row(
                          children: [
                            Expanded(
                              child: Text(
                                c['name'] ?? '',
                                style: TextStyle(
                                  fontWeight: unread > 0 ? FontWeight.bold : FontWeight.w600,
                                  fontSize: 15,
                                ),
                              ),
                            ),
                            if (c['last_message_at'] != null)
                              Text(
                                c['last_message_at'],
                                style: TextStyle(fontSize: 11, color: unread > 0 ? const Color(0xFF003580) : Colors.grey),
                              ),
                          ],
                        ),
                        subtitle: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            if (c['is_broadcast'] == true || c['allow_reply'] == false)
                              Container(
                                margin: const EdgeInsets.only(top: 2, bottom: 2),
                                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFFEF2F2),
                                  borderRadius: BorderRadius.circular(4),
                                  border: Border.all(color: Colors.red.shade300, width: 0.8),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(Icons.lock_outline, size: 11, color: Color(0xFFDC2626)),
                                    SizedBox(width: 4),
                                    Text(AppLocale.tr('تعميم رسمي • لا يمكن الرد', 'Official announcement • replies off'), style: TextStyle(fontSize: 10, color: Color(0xFFDC2626), fontWeight: FontWeight.bold)),
                                  ],
                                ),
                              )
                            else if (c['hotel_name'] != null)
                              Padding(
                                padding: const EdgeInsets.only(top: 2, bottom: 2),
                                child: Text(
                                  '🏨 ${c['hotel_name']}',
                                  style: const TextStyle(fontSize: 11, color: Color(0xFF003580), fontWeight: FontWeight.bold),
                                ),
                              ),
                            Text(
                              c['last_message'] ?? AppLocale.tr('لا توجد رسائل', 'No messages'),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontSize: 13,
                                color: unread > 0 ? Colors.black87 : Colors.grey.shade600,
                                fontWeight: unread > 0 ? FontWeight.bold : FontWeight.normal,
                              ),
                            ),
                          ],
                        ),
                        onTap: () async {
                          await Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => Directionality(
                                textDirection: AppLocale.direction,
                                child: ConversationChatScreen(contact: c),
                              ),
                            ),
                          );
                          _fetchConversations(silent: true);
                        },
                      );
                    },
                  ),
                ),
    );
  }
}

// ============================================================================
// CONVERSATION CHAT SCREEN (محادثة 1-on-1 فورية مع الفندق أو الحساب)
// ============================================================================
class ConversationChatScreen extends StatefulWidget {
  final Map<String, dynamic> contact;
  const ConversationChatScreen({super.key, required this.contact});

  @override
  State<ConversationChatScreen> createState() => _ConversationChatScreenState();
}

class _ConversationChatScreenState extends State<ConversationChatScreen> {
  final _msgCtrl = TextEditingController();
  final _scrollCtrl = ScrollController();
  List<dynamic> _messages = [];
  bool _isLoading = false;
  Timer? _pollTimer;

  bool get _isReplyForbidden {
    if (widget.contact['is_broadcast'] == true && widget.contact['allow_reply'] == false) {
      return true;
    }
    return false;
  }

  @override
  void initState() {
    super.initState();
    _fetchMessages();
    _pollTimer = Timer.periodic(const Duration(seconds: 4), (_) {
      if (mounted) _fetchMessages(silent: true);
    });
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _msgCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchMessages({bool silent = false}) async {
    if (!silent) setState(() => _isLoading = true);
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/chat/messages?contact_id=${widget.contact['id']}'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Accept': 'application/json',
        },
      );
      await MobileState.expireIfUnauthorized(res);
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) {
          final List<dynamic> messages = body['data'] ?? [];
          final hasNew = messages.length > _messages.length;
          setState(() => _messages = messages);
          if (hasNew) {
            WidgetsBinding.instance.addPostFrameCallback((_) {
              if (_scrollCtrl.hasClients) _scrollCtrl.jumpTo(_scrollCtrl.position.maxScrollExtent);
            });
          }
        }
      }
    } catch (_) {}
    if (!silent && mounted) setState(() => _isLoading = false);
  }

  Future<void> _sendMessage() async {
    if (_isReplyForbidden) return;
    final text = _msgCtrl.text.trim();
    if (text.isEmpty) return;
    _msgCtrl.clear();

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/chat/send'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({
          'receiver_id': widget.contact['id'],
          'body': text,
        }),
      );
      if (res.statusCode == 200 || res.statusCode == 201) {
        _fetchMessages(silent: true);
      } else {
        _sendFailed(text);
      }
    } catch (_) {
      _sendFailed(text);
    }
  }

  void _sendFailed(String text) {
    if (!mounted) return;
    _msgCtrl.text = text;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(AppLocale.tr('تعذر إرسال الرسالة، حاول مجدداً.', 'Could not send the message, try again.'))),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(widget.contact['name'] ?? AppLocale.tr('محادثة', 'Conversation'), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
            if (widget.contact['hotel_name'] != null)
              Text(AppLocale.tr('إدارة ${widget.contact['hotel_name']}', '${widget.contact['hotel_name']} management'), style: const TextStyle(fontSize: 11, color: Colors.white70))
            else if (widget.contact['role_label'] != null)
              Text(widget.contact['role_label'], style: const TextStyle(fontSize: 11, color: Colors.white70)),
          ],
        ),
        actions: [
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: () => _fetchMessages(),
          ),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            child: _isLoading && _messages.isEmpty
                ? const Center(child: CircularProgressIndicator())
                : _messages.isEmpty
                    ? Center(child: Text(AppLocale.tr('لا توجد رسائل بعد. ابدأ المحادثة الآن.', 'No messages yet. Start the conversation.')))
                    : ListView.builder(
                        controller: _scrollCtrl,
                        padding: const EdgeInsets.all(16),
                        itemCount: _messages.length,
                        itemBuilder: (ctx, i) {
                          final m = _messages[i];
                          final isMe = m['is_sender'] == true;
                          final isBroadcast = m['is_broadcast'] == true;
                          return Align(
                            alignment: isMe ? Alignment.centerLeft : Alignment.centerRight,
                            child: Container(
                              margin: const EdgeInsets.only(bottom: 8),
                              constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.82),
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              decoration: BoxDecoration(
                                color: isMe
                                    ? const Color(0xFF003580)
                                    : (isBroadcast ? const Color(0xFFFFFBEB) : Colors.white),
                                borderRadius: BorderRadius.circular(16),
                                border: isBroadcast
                                    ? Border.all(color: const Color(0xFFFDE68A), width: 1.2)
                                    : null,
                                boxShadow: [
                                  BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 4, offset: const Offset(0, 2)),
                                ],
                              ),
                              child: Column(
                                crossAxisAlignment: isMe ? CrossAxisAlignment.end : CrossAxisAlignment.start,
                                children: [
                                  if (isBroadcast) ...[
                                    Container(
                                      margin: const EdgeInsets.only(bottom: 6),
                                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                      decoration: BoxDecoration(
                                        color: isMe ? Colors.white.withValues(alpha: 0.15) : const Color(0xFFFEF3C7),
                                        borderRadius: BorderRadius.circular(6),
                                      ),
                                      child: Row(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          const Icon(Icons.campaign, size: 14, color: Color(0xFFD97706)),
                                          const SizedBox(width: 4),
                                          Text(
                                            (m['subject'] != null && m['subject'].toString().isNotEmpty)
                                                ? m['subject']
                                                : AppLocale.tr('تعميم رسمي من إدارة التطبيق', 'Official announcement from the app'),
                                            style: TextStyle(
                                              fontSize: 11,
                                              fontWeight: FontWeight.bold,
                                              color: isMe ? Colors.white : const Color(0xFF92400E),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ] else ...[
                                    Text(
                                      m['sender_name'] ?? '',
                                      style: TextStyle(
                                        fontSize: 10,
                                        fontWeight: FontWeight.bold,
                                        color: isMe ? Colors.white70 : const Color(0xFF003580),
                                      ),
                                    ),
                                    const SizedBox(height: 2),
                                  ],
                                  Text(
                                    m['body'] ?? '',
                                    style: TextStyle(
                                      color: isMe ? Colors.white : (isBroadcast ? const Color(0xFF78350F) : Colors.black87),
                                      fontSize: 13,
                                      height: 1.35,
                                    ),
                                  ),
                                  if (m['attachment_url'] != null && m['attachment_url'].toString().isNotEmpty) ...[
                                    const SizedBox(height: 8),
                                    if (m['is_image'] == true) ...[
                                      ClipRRect(
                                        borderRadius: BorderRadius.circular(10),
                                        child: InkWell(
                                          onTap: () async {
                                            final uri = Uri.parse(m['attachment_url']);
                                            if (await canLaunchUrl(uri)) {
                                              await launchUrl(uri, mode: LaunchMode.externalApplication);
                                            }
                                          },
                                          child: Image.network(
                                            m['attachment_url'],
                                            height: 160,
                                            width: double.infinity,
                                            fit: BoxFit.cover,
                                            errorBuilder: (ctx, err, stack) => Container(
                                              padding: const EdgeInsets.all(10),
                                              color: Colors.grey.shade200,
                                              child: Row(
                                                children: [
                                                  Icon(Icons.broken_image, size: 18),
                                                  SizedBox(width: 6),
                                                  Text(AppLocale.tr('صورة مرفقة (اضغط للعرض)', 'Image attachment (tap to view)'), style: TextStyle(fontSize: 11)),
                                                ],
                                              ),
                                            ),
                                          ),
                                        ),
                                      ),
                                    ] else ...[
                                      InkWell(
                                        borderRadius: BorderRadius.circular(8),
                                        onTap: () async {
                                          final uri = Uri.parse(m['attachment_url']);
                                          if (await canLaunchUrl(uri)) {
                                            await launchUrl(uri, mode: LaunchMode.externalApplication);
                                          }
                                        },
                                        child: Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                                          decoration: BoxDecoration(
                                            color: isMe ? Colors.white.withValues(alpha: 0.15) : const Color(0xFFF1F5F9),
                                            borderRadius: BorderRadius.circular(8),
                                            border: Border.all(color: isMe ? Colors.white24 : Colors.grey.shade300),
                                          ),
                                          child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              Icon(Icons.attachment, size: 18, color: isMe ? Colors.white : const Color(0xFF003580)),
                                              const SizedBox(width: 6),
                                              Flexible(
                                                child: Text(
                                                  AppLocale.tr('فتح وتحميل المرفق 📎', 'Open attachment 📎'),
                                                  style: TextStyle(
                                                    fontSize: 12,
                                                    fontWeight: FontWeight.bold,
                                                    color: isMe ? Colors.white : const Color(0xFF003580),
                                                    decoration: TextDecoration.underline,
                                                  ),
                                                  overflow: TextOverflow.ellipsis,
                                                ),
                                              ),
                                              const SizedBox(width: 4),
                                              Icon(Icons.open_in_new, size: 13, color: isMe ? Colors.white70 : Colors.grey),
                                            ],
                                          ),
                                        ),
                                      ),
                                    ],
                                  ],
                                  const SizedBox(height: 4),
                                  Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      if (m['allow_reply'] == false) ...[
                                        const Icon(Icons.lock_outline, size: 10, color: Colors.grey),
                                        const SizedBox(width: 3),
                                        Text(AppLocale.tr('بدون رد  • ', 'No reply  • '), style: TextStyle(fontSize: 9, color: Colors.grey)),
                                      ],
                                      Text(
                                        m['time'] ?? '',
                                        style: TextStyle(fontSize: 9, color: isMe ? Colors.white60 : Colors.grey),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
          ),
          _isReplyForbidden
              ? Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                  decoration: BoxDecoration(
                    color: const Color(0xFFFEF2F2),
                    border: Border(top: BorderSide(color: Colors.red.shade200, width: 1.5)),
                  ),
                  child: Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(
                          color: Colors.red.shade100,
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(Icons.lock_rounded, color: Color(0xFFDC2626), size: 18),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              AppLocale.tr('رسالة تعميمية من إدارة التطبيق', 'Announcement from the app administration'),
                              style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: Color(0xFF991B1B)),
                            ),
                            SizedBox(height: 2),
                            Text(
                              AppLocale.tr('خاصية الرد معطلة من قبل الإدارة لهذه الرسالة الرسمية.', 'Replies are turned off for this official message.'),
                              style: TextStyle(fontSize: 11, color: Color(0xFFB91C1C)),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                )
              : Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                  color: Colors.white,
                  child: Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _msgCtrl,
                          decoration: InputDecoration(
                            hintText: AppLocale.tr('اكتب رسالتك...', 'Type a message...'),
                            hintStyle: const TextStyle(fontSize: 12, color: Colors.grey),
                            filled: true,
                            fillColor: const Color(0xFFF1F5F9),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(24), borderSide: BorderSide.none),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                          ),
                          onSubmitted: (_) => _sendMessage(),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        onPressed: _sendMessage,
                        icon: const Icon(Icons.send),
                        style: IconButton.styleFrom(backgroundColor: const Color(0xFF003580)),
                      ),
                    ],
                  ),
                ),
        ],
      ),
    );
  }
}


// ============================================================================
// 5. OFFERS SCREEN
// ============================================================================
class OffersScreen extends StatefulWidget {
  const OffersScreen({super.key});

  @override
  State<OffersScreen> createState() => _OffersScreenState();
}

class _OffersScreenState extends State<OffersScreen> {
  bool _isLoading = true;
  List<dynamic> _offers = [];

  @override
  void initState() {
    super.initState();
    _fetchOffers();
  }

  Future<void> _fetchOffers() async {
    try {
      final res = await http.get(Uri.parse('${MobileState.apiUrl}/offers'));
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _offers = body['data'] ?? []);
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(AppLocale.tr('🏷️ العروض والباقات الترويجية', '🏷️ Offers and packages')),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : _offers.isEmpty
              ? Center(child: Text(AppLocale.tr('لا توجد عروض حالية.', 'No offers right now.')))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _offers.length,
                  itemBuilder: (ctx, i) {
                    final o = _offers[i];
                    return Card(
                      elevation: 2,
                      margin: const EdgeInsets.only(bottom: 12),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          if (o['image_url'] != null)
                            ClipRRect(
                              borderRadius: const BorderRadius.vertical(top: Radius.circular(16)),
                              child: AspectRatio(
                                aspectRatio: 16 / 8,
                                child: Image.network(o['image_url'], fit: BoxFit.cover, errorBuilder: (context, error, stackTrace) => Container(color: Colors.grey)),
                              ),
                            ),
                          Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Expanded(
                                      child: Text(o['title'] ?? '', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                                    ),
                                    if ((o['discount_percentage'] ?? 0) > 0)
                                      Container(
                                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                        decoration: BoxDecoration(color: Colors.red, borderRadius: BorderRadius.circular(8)),
                                        child: Text(AppLocale.tr('خصم ${o['discount_percentage']}%', '${o['discount_percentage']}% off'), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 11)),
                                      ),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text(o['hotel_name'] ?? '', style: const TextStyle(color: Color(0xFF003580), fontWeight: FontWeight.w600, fontSize: 12)),
                                const SizedBox(height: 6),
                                Text(o['description'] ?? '', style: const TextStyle(color: Colors.black87, fontSize: 12)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
    );
  }
}

// ============================================================================
// 6. MY BOOKINGS SCREEN
// ============================================================================
class MyBookingsScreen extends StatefulWidget {
  final VoidCallback onOpenAuth;
  const MyBookingsScreen({super.key, required this.onOpenAuth});

  @override
  State<MyBookingsScreen> createState() => _MyBookingsScreenState();
}

class _MyBookingsScreenState extends State<MyBookingsScreen> {
  bool _isLoading = false;
  List<dynamic> _bookings = [];

  @override
  void initState() {
    super.initState();
    if (MobileState.isLoggedIn) {
      _fetchBookings();
    }
  }

  Future<void> _cancelBooking(dynamic id) async {
    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: AppLocale.direction,
        child: AlertDialog(
          title: Text(AppLocale.tr('إلغاء الحجز', 'Cancel booking')),
          content: Text(AppLocale.tr('هل تريد إلغاء هذا الحجز؟', 'Do you want to cancel this booking?')),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(AppLocale.tr('تراجع', 'Back'))),
            TextButton(onPressed: () => Navigator.pop(ctx, true), child: Text(AppLocale.tr('نعم، ألغِ الحجز', 'Yes, cancel it'), style: TextStyle(color: Colors.red))),
          ],
        ),
      ),
    );
    if (sure != true) return;
    String message = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.');
    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/bookings/$id/cancel'),
        headers: {'Authorization': 'Bearer ${MobileState.token}', 'Accept': 'application/json'},
      );
      await MobileState.expireIfUnauthorized(res);
      message = jsonDecode(res.body)['message'] ?? AppLocale.tr('تعذر إلغاء الحجز.', 'Could not cancel the booking.');
    } catch (_) {}
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    _fetchBookings();
  }

  Color _statusColor(dynamic status) => switch (status) {
        'pending' => const Color(0xFF92400E),
        'cancelled' => const Color(0xFF991B1B),
        'checked_out' => const Color(0xFF475569),
        _ => const Color(0xFF166534),
      };

  Future<void> _fetchBookings() async {
    setState(() => _isLoading = true);
    try {
      final res = await http.get(
        Uri.parse('${MobileState.apiUrl}/my-bookings'),
        headers: {'Authorization': 'Bearer ${MobileState.token}', 'Accept': 'application/json'},
      );
      if (res.statusCode == 200) {
        final body = jsonDecode(res.body);
        if (mounted) setState(() => _bookings = body['data'] ?? []);
      }
    } catch (_) {}
    if (mounted) setState(() => _isLoading = false);
  }

  @override
  Widget build(BuildContext context) {
    if (!MobileState.isLoggedIn) {
      return Scaffold(
        appBar: AppBar(title: Text(AppLocale.tr('حجوزاتي وإقاماتي', 'My bookings and stays')), backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(Icons.hotel_class_outlined, size: 64, color: Color(0xFF003580)),
                const SizedBox(height: 16),
                Text(AppLocale.tr('إدارة ومتابعة حجوزاتك', 'Track your bookings'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                Text(AppLocale.tr('سجل الدخول لمشاهدة تفاصيل حجزك، الفواتير، ومواعيد الدخول والمغادرة.', 'Sign in to see your booking details, check-in and check-out dates.'), textAlign: TextAlign.center, style: TextStyle(color: Colors.grey)),
                const SizedBox(height: 20),
                ElevatedButton(
                  style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white),
                  onPressed: widget.onOpenAuth,
                  child: Text(AppLocale.tr('تسجيل الدخول', 'Sign in')),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(AppLocale.tr('حجوزاتي وإقاماتي', 'My bookings and stays')),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
        actions: [
          IconButton(onPressed: _fetchBookings, icon: const Icon(Icons.refresh)),
        ],
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : _bookings.isEmpty
              ? Center(child: Text(AppLocale.tr('لا توجد لديك حجوزات مسجلة حالياً.', 'You have no bookings yet.')))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _bookings.length,
                  itemBuilder: (ctx, i) {
                    final b = _bookings[i];
                    return Card(
                      elevation: 2,
                      margin: const EdgeInsets.only(bottom: 12),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(b['hotel_name'] ?? '', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                  decoration: BoxDecoration(color: _statusColor(b['status']).withValues(alpha: 0.12), borderRadius: BorderRadius.circular(6)),
                                  child: Text(AppLocale.status(b['status'], b['status_label']), style: TextStyle(color: _statusColor(b['status']), fontSize: 11, fontWeight: FontWeight.bold)),
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(AppLocale.tr('غرفة: ${b['room_number']} (${b['room_type']})', 'Room: ${b['room_number']} (${b['room_type']})'), style: const TextStyle(color: Colors.grey, fontSize: 12)),
                            const SizedBox(height: 8),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(AppLocale.tr('من: ${b['check_in']} إلى ${b['check_out']}', 'From ${b['check_in']} to ${b['check_out']}'), style: const TextStyle(fontSize: 12)),
                                Text(b['total_price_formatted'] ?? '', style: const TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF003580))),
                              ],
                            ),
                            if (b['can_cancel'] == true)
                              Align(
                                alignment: Alignment.centerLeft,
                                child: TextButton(
                                  onPressed: () => _cancelBooking(b['id']),
                                  child: Text(AppLocale.tr('إلغاء الحجز', 'Cancel booking'), style: TextStyle(color: Colors.red)),
                                ),
                              ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
    );
  }
}

// ============================================================================
// 7. PROFILE SCREEN & EDIT PROFILE SCREEN
// ============================================================================
class ProfileScreen extends StatelessWidget {
  final VoidCallback onOpenAuth;
  final VoidCallback onLoginChanged;
  const ProfileScreen({super.key, required this.onOpenAuth, required this.onLoginChanged});

  @override
  Widget build(BuildContext context) {
    final user = MobileState.currentUser;

    return Scaffold(
      appBar: AppBar(
        title: Text(AppLocale.tr('الملف الشخصي', 'Profile')),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
        actions: [
          if (MobileState.isLoggedIn)
            IconButton(
              icon: const Icon(Icons.refresh),
              tooltip: AppLocale.tr('تحديث البيانات', 'Refresh data'),
              onPressed: () async {
                await MobileState.refreshProfile();
                onLoginChanged();
              },
            ),
        ],
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: !MobileState.isLoggedIn
            ? Center(
                child: Column(
                  children: [
                    const SizedBox(height: 40),
                    const Icon(Icons.account_circle, size: 80, color: Color(0xFF003580)),
                    const SizedBox(height: 16),
                    Text(AppLocale.tr('حسابك في بوابة الفنادق', 'Your account'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 8),
                    Text(AppLocale.tr('سجل الدخول لإدارة بياناتك، الحجوزات، والرسائل.', 'Sign in to manage your details, bookings and messages.'), style: TextStyle(color: Colors.grey)),
                    const SizedBox(height: 20),
                    ElevatedButton(
                      style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white),
                      onPressed: onOpenAuth,
                      child: Text(AppLocale.tr('تسجيل الدخول / إنشاء حساب', 'Sign in / Create account')),
                    ),
                  ],
                ),
              )
            : Column(
                children: [
                  CircleAvatar(
                    radius: 40,
                    backgroundColor: const Color(0xFF003580),
                    child: Text(
                      (user?['name'] != null && user!['name'].toString().isNotEmpty)
                          ? user['name'].toString().substring(0, 1)
                          : 'U',
                      style: const TextStyle(color: Colors.white, fontSize: 32, fontWeight: FontWeight.bold),
                    ),
                  ),
                  const SizedBox(height: 12),
                  Text(user?['name'] ?? '', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  Text(user?['email'] ?? '', style: const TextStyle(color: Colors.grey, fontSize: 13)),
                  const SizedBox(height: 16),

                  // زر تعديل الملف الشخصي
                  ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF003580),
                      foregroundColor: Colors.white,
                      minimumSize: const Size.fromHeight(46),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      elevation: 2,
                    ),
                    onPressed: () async {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => Directionality(
                            textDirection: AppLocale.direction,
                            child: EditProfileScreen(
                              onSaved: onLoginChanged,
                            ),
                          ),
                        ),
                      );
                      onLoginChanged();
                    },
                    icon: const Icon(Icons.edit, size: 18),
                    label: Text(AppLocale.tr('تعديل الملف الشخصي ✏️', 'Edit profile ✏️'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                  ),

                  const SizedBox(height: 20),

                  // بطاقة البيانات الشخصية
                  Card(
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                    child: Column(
                      children: [
                        ListTile(
                          leading: const Icon(Icons.person, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('الاسم الكامل للعرض', 'Display name'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(user?['name'] ?? '—', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.badge_outlined, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('الاسم الأول والأب والكنية', 'First, father\'s and last name'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(
                            '${user?['first_name'] ?? ''} ${user?['father_name'] ?? ''} ${user?['last_name'] ?? ''}'.trim().isNotEmpty
                                ? '${user?['first_name'] ?? ''} ${user?['father_name'] ?? ''} ${user?['last_name'] ?? ''}'.trim()
                                : '—',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.phone, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('رقم الهاتف / الجوال', 'Phone number'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(user?['phone'] ?? '—', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.flag_outlined, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('الجنسية', 'Nationality'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(AppLocale.data(user?['nationality'] ?? 'سوري'), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.cake_outlined, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('تاريخ الميلاد', 'Date of birth'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(user?['birth_date'] ?? '—', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.home_outlined, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('عنوان الإقامة / السكن', 'Home address'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(user?['address'] ?? '—', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14)),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.credit_card, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('الوثيقة الثبوتية والرقم الوطني', 'ID document and national number'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(
                            AppLocale.tr('${(user?['id_type'] == 'passport' ? 'جواز سفر' : (user?['id_type'] == 'residence' ? 'إقامة' : (user?['id_type'] == 'driver_license' ? 'رخصة قيادة' : 'الهوية الوطنية')))}: ${user?['id_number'] ?? user?['national_id'] ?? '—'}', '${(user?['id_type'] == 'passport' ? 'Passport' : (user?['id_type'] == 'residence' ? 'Residence permit' : (user?['id_type'] == 'driver_license' ? "Driver's licence" : 'National ID')))}: ${user?['id_number'] ?? user?['national_id'] ?? '—'}'),
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.verified_user_outlined, color: Color(0xFF003580)),
                          title: Text(AppLocale.tr('نوع الحساب وحالة التفعيل', 'Account type and verification'), style: TextStyle(fontSize: 12, color: Colors.grey)),
                          subtitle: Text(
                            AppLocale.tr('${AppLocale.role(user?['role'])}  •  ${user?['is_verified'] == true ? 'حساب مؤكد ومفعل ✓' : 'بانتظار التفعيل'}', '${AppLocale.role(user?['role'])}  •  ${user?['is_verified'] == true ? 'Verified account ✓' : 'Awaiting verification'}'),
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                        ),
                      ],
                    ),
                  ),

                  const SizedBox(height: 24),
                  ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: Colors.red.shade700,
                      foregroundColor: Colors.white,
                      minimumSize: const Size.fromHeight(48),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    onPressed: () async {
                      await MobileState.logout();
                      onLoginChanged();
                    },
                    icon: const Icon(Icons.logout),
                    label: Text(AppLocale.tr('تسجيل الخروج', 'Sign out')),
                  ),
                  const SizedBox(height: 8),
                  TextButton(
                    style: TextButton.styleFrom(foregroundColor: Colors.red.shade700),
                    onPressed: () async {
                      if (await _confirmAccountDeletion(context, user?['email']?.toString() ?? '')) {
                        onLoginChanged();
                      }
                    },
                    child: Text(AppLocale.tr('حذف الحساب', 'Delete account')),
                  ),
                  TextButton(
                    onPressed: () => launchUrl(Uri.parse('${MobileState.siteUrl}/privacy'), mode: LaunchMode.externalApplication),
                    child: Text(AppLocale.tr('سياسة الخصوصية', 'Privacy policy')),
                  ),
                  if (kIsWeb) const _FullSiteLink(),
                  const SizedBox(height: 20),
                ],
              ),
      ),
    );
  }
}

/// Web build only: staff and anyone who prefers it can go back to the full website.
class _FullSiteLink extends StatelessWidget {
  const _FullSiteLink();

  @override
  Widget build(BuildContext context) {
    return TextButton(
      onPressed: () => launchUrl(Uri.parse('${MobileState.siteUrl}/?web=1'), webOnlyWindowName: '_self'),
      child: Text(AppLocale.tr('فتح الموقع الكامل (لإدارة الفنادق)', 'Open the full website (hotel staff)')),
    );
  }
}

/// Google Play requires account deletion inside the app. Returns true once the account is gone.
Future<bool> _confirmAccountDeletion(BuildContext context, String email) async {
  final typed = TextEditingController();
  String? error;
  bool busy = false;

  final deleted = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => Directionality(
      textDirection: AppLocale.direction,
      child: StatefulBuilder(
        builder: (dialogContext, setDialog) => AlertDialog(
          title: Text(AppLocale.tr('حذف الحساب نهائياً', 'Delete account permanently')),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(AppLocale.tr('يُحذف حسابك ورسائلك وتقييماتك، وتُلغى حجوزاتك القادمة. تبقى سجلات الإقامة والفواتير لدى الفندق. لا يمكن التراجع.', 'Your account, messages and reviews are deleted and upcoming bookings are cancelled. The hotel keeps its stay and invoice records. This cannot be undone.')),
                const SizedBox(height: 12),
                Text(AppLocale.tr('للتأكيد اكتب بريدك:', 'To confirm, type your email:')),
                Text(email, textDirection: TextDirection.ltr, style: const TextStyle(fontWeight: FontWeight.bold)),
                const SizedBox(height: 8),
                TextField(
                  controller: typed,
                  keyboardType: TextInputType.emailAddress,
                  textDirection: TextDirection.ltr,
                  autocorrect: false,
                  decoration: InputDecoration(border: const OutlineInputBorder(), errorText: error),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: busy ? null : () => Navigator.pop(dialogContext, false),
              child: Text(AppLocale.tr('تراجع', 'Keep my account')),
            ),
            TextButton(
              style: TextButton.styleFrom(foregroundColor: Colors.red.shade700),
              onPressed: busy
                  ? null
                  : () async {
                      setDialog(() {
                        busy = true;
                        error = null;
                      });
                      String? failure;
                      try {
                        final res = await http.post(
                          Uri.parse('${MobileState.apiUrl}/account/delete'),
                          headers: {
                            'Authorization': 'Bearer ${MobileState.token}',
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                          },
                          body: jsonEncode({'confirm_email': typed.text.trim()}),
                        );
                        if (res.statusCode != 200) {
                          failure = jsonDecode(res.body)['message']?.toString();
                          failure ??= AppLocale.tr('تعذر حذف الحساب.', 'Could not delete the account.');
                        }
                      } catch (_) {
                        failure = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.');
                      }
                      if (!dialogContext.mounted) return;
                      if (failure == null) {
                        Navigator.pop(dialogContext, true);
                      } else {
                        setDialog(() {
                          busy = false;
                          error = failure;
                        });
                      }
                    },
              child: Text(AppLocale.tr('احذف حسابي', 'Delete my account')),
            ),
          ],
        ),
      ),
    ),
  );

  if (deleted != true) return false;
  await MobileState.clearSession();
  if (context.mounted) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(AppLocale.tr('تم حذف حسابك.', 'Your account has been deleted.'))),
    );
  }
  return true;
}

// ============================================================================
// EDIT PROFILE SCREEN (تعديل الملف الشخصي بنفس حقول وترتيب الموقع)
// ============================================================================
class EditProfileScreen extends StatefulWidget {
  final VoidCallback onSaved;
  const EditProfileScreen({super.key, required this.onSaved});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _formKey = GlobalKey<FormState>();
  final _firstNameCtrl = TextEditingController();
  final _fatherNameCtrl = TextEditingController();
  final _lastNameCtrl = TextEditingController();
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _nationalityCtrl = TextEditingController(text: 'سوري');
  final _birthDateCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _idNumberCtrl = TextEditingController();
  String _idType = 'national_id';

  bool _isLoading = false;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    final u = MobileState.currentUser;
    if (u != null) {
      _firstNameCtrl.text = u['first_name'] ?? '';
      _fatherNameCtrl.text = u['father_name'] ?? '';
      _lastNameCtrl.text = u['last_name'] ?? '';
      _nameCtrl.text = u['name'] ?? '';
      _phoneCtrl.text = u['phone'] ?? '';
      _nationalityCtrl.text = u['nationality'] ?? 'سوري';
      _birthDateCtrl.text = u['birth_date'] ?? '';
      _addressCtrl.text = u['address'] ?? '';
      _idNumberCtrl.text = u['id_number'] ?? u['national_id'] ?? '';
      if (u['id_type'] != null && u['id_type'].toString().isNotEmpty) {
        _idType = u['id_type'];
      }
    }
  }

  @override
  void dispose() {
    _firstNameCtrl.dispose();
    _fatherNameCtrl.dispose();
    _lastNameCtrl.dispose();
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _nationalityCtrl.dispose();
    _birthDateCtrl.dispose();
    _addressCtrl.dispose();
    _idNumberCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickBirthDate() async {
    final now = DateTime.now();
    DateTime initial = DateTime(1995, 1, 1);
    if (_birthDateCtrl.text.isNotEmpty) {
      try {
        initial = DateTime.parse(_birthDateCtrl.text);
      } catch (_) {}
    }
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(1930),
      lastDate: now,
      helpText: AppLocale.tr('اختر تاريخ الميلاد', 'Choose date of birth'),
      cancelText: AppLocale.tr('إلغاء', 'Cancel'),
      confirmText: AppLocale.tr('تأكيد', 'Confirm'),
    );
    if (picked != null) {
      setState(() {
        _birthDateCtrl.text =
            '${picked.year}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}';
      });
    }
  }

  Future<void> _saveProfile() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/profile'),
        headers: {
          'Authorization': 'Bearer ${MobileState.token}',
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({
          'first_name': _firstNameCtrl.text.trim(),
          'father_name': _fatherNameCtrl.text.trim(),
          'last_name': _lastNameCtrl.text.trim(),
          'name': _nameCtrl.text.trim(),
          'phone': _phoneCtrl.text.trim(),
          'nationality': _nationalityCtrl.text.trim(),
          'birth_date': _birthDateCtrl.text.trim().isNotEmpty ? _birthDateCtrl.text.trim() : null,
          'address': _addressCtrl.text.trim().isNotEmpty ? _addressCtrl.text.trim() : null,
          'id_type': _idType,
          'id_number': _idNumberCtrl.text.trim().isNotEmpty ? _idNumberCtrl.text.trim() : null,
          'national_id': _idNumberCtrl.text.trim().isNotEmpty ? _idNumberCtrl.text.trim() : null,
        }),
      );

      final body = jsonDecode(res.body);
      if (res.statusCode == 200 && body['status'] == 'success') {
        if (body['user'] != null) {
          await MobileState.saveSession(MobileState.token!, body['user']);
        }
        widget.onSaved();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              backgroundColor: Colors.green,
              content: Text(body['message'] ?? AppLocale.tr('تم حفظ وتحديث الملف الشخصي بنجاح', 'Profile saved')),
            ),
          );
          Navigator.pop(context);
        }
      } else {
        setState(() {
          _errorMessage = body['message'] ?? AppLocale.tr('تعذر حفظ البيانات، يرجى التحقق من المدخلات.', 'Could not save, please check your entries.');
        });
      }
    } catch (_) {
      setState(() {
        _errorMessage = AppLocale.tr('حدث خطأ في الاتصال بالسيرفر.', 'Could not connect to the server.');
      });
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(AppLocale.tr('تعديل الملف الشخصي', 'Edit profile')),
        backgroundColor: const Color(0xFF003580),
        foregroundColor: Colors.white,
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(18),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (_errorMessage != null) ...[
                Container(
                  padding: const EdgeInsets.all(12),
                  margin: const EdgeInsets.only(bottom: 16),
                  decoration: BoxDecoration(
                    color: Colors.red.shade50,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: Colors.red.shade200),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.error_outline, color: Colors.red),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(_errorMessage!, style: const TextStyle(color: Colors.red, fontSize: 13)),
                      ),
                    ],
                  ),
                ),
              ],

              // القسم الأول: البيانات الشخصية وبيانات الاتصال
              Card(
                elevation: 1,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Icon(Icons.person, color: Color(0xFF003580), size: 20),
                          SizedBox(width: 8),
                          Text(AppLocale.tr('1. البيانات الشخصية وبيانات الاتصال', '1. Personal and contact details'), style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: Color(0xFF003580))),
                        ],
                      ),
                      const Divider(height: 24),

                      // الاسم الأول
                      TextFormField(
                        controller: _firstNameCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('الاسم الأول *', 'First name *'),
                          prefixIcon: Icon(Icons.person_outline),
                          border: OutlineInputBorder(),
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty) ? AppLocale.tr('الاسم الأول مطلوب', 'First name is required') : null,
                      ),
                      const SizedBox(height: 12),

                      // اسم الأب
                      TextFormField(
                        controller: _fatherNameCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('اسم الأب *', 'Father\'s name *'),
                          prefixIcon: Icon(Icons.person_outline),
                          border: OutlineInputBorder(),
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty) ? AppLocale.tr('اسم الأب مطلوب', 'Father\'s name is required') : null,
                      ),
                      const SizedBox(height: 12),

                      // النسبة / الكنية
                      TextFormField(
                        controller: _lastNameCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('النسبة / الكنية *', 'Last name *'),
                          prefixIcon: Icon(Icons.person_outline),
                          border: OutlineInputBorder(),
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty) ? AppLocale.tr('النسبة / الكنية مطلوبة', 'Last name is required') : null,
                      ),
                      const SizedBox(height: 12),

                      // الاسم الكامل للعرض
                      TextFormField(
                        controller: _nameCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('الاسم الكامل للعرض', 'Display name'),
                          hintText: AppLocale.tr('يتم تكوينه تلقائياً إذا ترك فارغاً', 'Generated automatically if left empty'),
                          prefixIcon: Icon(Icons.badge_outlined),
                          border: OutlineInputBorder(),
                        ),
                      ),
                      const SizedBox(height: 12),

                      // رقم الهاتف / الجوال
                      TextFormField(
                        controller: _phoneCtrl,
                        keyboardType: TextInputType.phone,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('رقم الهاتف / الجوال *', 'Phone number *'),
                          prefixIcon: Icon(Icons.phone),
                          border: OutlineInputBorder(),
                        ),
                        validator: (v) => (v == null || v.trim().isEmpty) ? AppLocale.tr('رقم الهاتف مطلوب', 'Phone number is required') : null,
                      ),
                      const SizedBox(height: 12),

                      // الجنسية
                      TextFormField(
                        controller: _nationalityCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('الجنسية', 'Nationality'),
                          prefixIcon: Icon(Icons.flag_outlined),
                          border: OutlineInputBorder(),
                        ),
                      ),
                      const SizedBox(height: 12),

                      // تاريخ الميلاد
                      TextFormField(
                        controller: _birthDateCtrl,
                        readOnly: true,
                        onTap: _pickBirthDate,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('تاريخ الميلاد', 'Date of birth'),
                          hintText: 'YYYY-MM-DD',
                          prefixIcon: const Icon(Icons.cake_outlined),
                          suffixIcon: IconButton(
                            icon: const Icon(Icons.calendar_month),
                            onPressed: _pickBirthDate,
                          ),
                          border: const OutlineInputBorder(),
                        ),
                      ),
                      const SizedBox(height: 12),

                      // عنوان السكن
                      TextFormField(
                        controller: _addressCtrl,
                        maxLines: 2,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('عنوان السكن / الإقامة الدائم', 'Permanent home address'),
                          prefixIcon: Icon(Icons.home_outlined),
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ],
                  ),
                ),
              ),

              const SizedBox(height: 16),

              // القسم الثاني: الوثائق الثبوتية
              Card(
                elevation: 1,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Icon(Icons.assignment_ind, color: Color(0xFF003580), size: 20),
                          SizedBox(width: 8),
                          Text(AppLocale.tr('2. الوثائق الثبوتية', '2. ID documents'), style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: Color(0xFF003580))),
                        ],
                      ),
                      const Divider(height: 24),

                      // نوع الوثيقة
                      DropdownButtonFormField<String>(
                        value: _idType,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('نوع الوثيقة', 'Document type'),
                          prefixIcon: Icon(Icons.credit_card),
                          border: OutlineInputBorder(),
                        ),
                        items: [
                          DropdownMenuItem(value: 'national_id', child: Text(AppLocale.tr('الهوية الوطنية / البطاقة الشخصية', 'National ID card'))),
                          DropdownMenuItem(value: 'passport', child: Text(AppLocale.tr('جواز السفر', 'Passport'))),
                          DropdownMenuItem(value: 'residence', child: Text(AppLocale.tr('بطاقة إقامة', 'Residence card'))),
                          DropdownMenuItem(value: 'driver_license', child: Text(AppLocale.tr('رخصة قيادة', 'Driver\'s licence'))),
                        ],
                        onChanged: (val) {
                          if (val != null) setState(() => _idType = val);
                        },
                      ),
                      const SizedBox(height: 12),

                      // رقم الوثيقة
                      TextFormField(
                        controller: _idNumberCtrl,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('رقم الوثيقة / الجواز / الرقم الوطني', 'Document / passport / national number'),
                          prefixIcon: Icon(Icons.numbers),
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ],
                  ),
                ),
              ),

              const SizedBox(height: 24),

              ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF003580),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                onPressed: _isLoading ? null : _saveProfile,
                icon: _isLoading
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                    : const Icon(Icons.save),
                label: Text(AppLocale.tr('حفظ التعديلات', 'Save changes'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
              ),
              const SizedBox(height: 20),
            ],
          ),
        ),
      ),
    );
  }
}

// ============================================================================
// 8. AUTH BOTTOM SHEET (Login, Register with Email/Gmail & Code Verification)
// ============================================================================
class AuthBottomSheet extends StatefulWidget {
  final VoidCallback onSuccess;
  const AuthBottomSheet({super.key, required this.onSuccess});

  @override
  State<AuthBottomSheet> createState() => _AuthBottomSheetState();
}

class _AuthBottomSheetState extends State<AuthBottomSheet> {
  bool _isRegister = false;
  bool _isVerifyingCode = false;
  String _pendingEmail = '';

  final _emailCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _passConfirmCtrl = TextEditingController();
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _codeCtrl = TextEditingController();
  bool _loading = false;
  String? _err;

  Future<void> _submitLogin() async {
    setState(() {
      _loading = true;
      _err = null;
    });

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/auth/login'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({
          'email': _emailCtrl.text.trim(),
          'password': _passCtrl.text,
          'client_type': 'mobile',
        }),
      );

      final body = jsonDecode(res.body);

      if (res.statusCode == 200 && body['status'] == 'success') {
        await MobileState.saveSession(body['token'], body['user']);
        widget.onSuccess();
      } else if (body['status'] == 'unverified') {
        setState(() {
          _isVerifyingCode = true;
          _pendingEmail = body['email'] ?? _emailCtrl.text.trim();
        });
      } else {
        setState(() => _err = body['message'] ?? AppLocale.tr('فشل تسجيل الدخول.', 'Sign in failed.'));
      }
    } catch (_) {
      setState(() => _err = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submitRegister() async {
    final name = _nameCtrl.text.trim();
    final email = _emailCtrl.text.trim();
    final phone = _phoneCtrl.text.trim();
    final pass = _passCtrl.text;
    final passConfirm = _passConfirmCtrl.text;

    if (name.isEmpty || email.isEmpty || pass.isEmpty || passConfirm.isEmpty) {
      setState(() => _err = AppLocale.tr('يرجى ملء جميع الحقول المطلوبة (*).', 'Please fill in all required (*) fields.'));
      return;
    }

    if (pass.length < 8) {
      setState(() => _err = AppLocale.tr('يجب ألا تقل كلمة المرور عن 8 أحرف.', 'The password must be at least 8 characters.'));
      return;
    }

    if (pass != passConfirm) {
      setState(() => _err = AppLocale.tr('تأكيد كلمة المرور غير متطابق.', 'The password confirmation does not match.'));
      return;
    }

    setState(() {
      _loading = true;
      _err = null;
    });

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/auth/register'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({
          'name': name,
          'email': email,
          'phone': phone,
          'password': pass,
          'password_confirmation': passConfirm,
        }),
      );

      Map<String, dynamic>? body;
      try {
        body = jsonDecode(res.body);
      } catch (_) {}

      if (res.statusCode == 200 && body != null && body['status'] == 'success') {
        setState(() {
          _isVerifyingCode = true;
          _pendingEmail = body?['email'] ?? email;
        });
      } else {
        String msg = body?['message'] ?? AppLocale.tr('فشل إنشاء الحساب.', 'Could not create the account.');
        if (body?['errors'] != null && body!['errors'] is Map && (body['errors'] as Map).isNotEmpty) {
          final firstErr = (body['errors'] as Map).values.first;
          if (firstErr is List && firstErr.isNotEmpty) {
            msg = firstErr.first.toString();
          }
        }
        setState(() => _err = msg);
      }
    } catch (_) {
      setState(() => _err = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submitVerifyCode() async {
    setState(() {
      _loading = true;
      _err = null;
    });

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/auth/verify-code'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({
          'email': _pendingEmail,
          'code': _codeCtrl.text.trim(),
        }),
      );

      final body = jsonDecode(res.body);

      if (res.statusCode == 200 && body['status'] == 'success') {
        await MobileState.saveSession(body['token'], body['user']);
        widget.onSuccess();
      } else {
        setState(() => _err = body['message'] ?? AppLocale.tr('رمز التحقق غير صحيح.', 'Incorrect verification code.'));
      }
    } catch (_) {
      setState(() => _err = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _resendCode() async {
    if (_pendingEmail.isEmpty) return;
    setState(() {
      _loading = true;
      _err = null;
    });
    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/auth/resend-code'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({'email': _pendingEmail}),
      );
      final body = jsonDecode(res.body);
      if (res.statusCode == 200 && body['status'] == 'success') {
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(AppLocale.tr('تم إرسال كود تفعيل جديد من info@ahmadinsights.online بنجاح.', 'A new activation code was sent from info@ahmadinsights.online.'))),
        );
      } else {
        setState(() => _err = body['message'] ?? AppLocale.tr('فشل إعادة الإرسال.', 'Could not resend.'));
      }
    } catch (_) {
      setState(() => _err = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _openForgotPasswordDialog() {
    final resetEmailCtrl = TextEditingController(text: _emailCtrl.text.trim());
    final resetCodeCtrl = TextEditingController();
    final newPassCtrl = TextEditingController();
    final newPassConfirmCtrl = TextEditingController();

    int step = 1;
    bool dialogLoading = false;
    String? dialogErr;
    String? dialogSuccess;

    showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (context, setDialogState) {
          Future<void> sendResetEmail() async {
            final email = resetEmailCtrl.text.trim();
            if (email.isEmpty) {
              setDialogState(() => dialogErr = AppLocale.tr('يرجى إدخال البريد الإلكتروني.', 'Please enter your email.'));
              return;
            }
            setDialogState(() {
              dialogLoading = true;
              dialogErr = null;
              dialogSuccess = null;
            });

            try {
              final res = await http.post(
                Uri.parse('${MobileState.apiUrl}/auth/forgot-password'),
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: jsonEncode({'email': email}),
              );
              Map<String, dynamic>? data;
              try { data = jsonDecode(res.body); } catch (_) {}

              if (res.statusCode == 200 && data != null && data['status'] == 'success') {
                setDialogState(() {
                  step = 2;
                  dialogLoading = false;
                  dialogSuccess = AppLocale.tr('تم إرسال كود الاستعادة المكون من 6 أرقام من (info@ahmadinsights.online) إلى بريدك.', 'A 6-digit reset code was sent from (info@ahmadinsights.online) to your email.');
                });
              } else {
                setDialogState(() {
                  dialogLoading = false;
                  dialogErr = data?['message'] ?? AppLocale.tr('هذا البريد غير مسجل كحساب نزيل لدينا.', 'This email is not registered as a guest account.');
                });
              }
            } catch (_) {
              setDialogState(() {
                dialogLoading = false;
                dialogErr = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.');
              });
            }
          }

          Future<void> submitNewPassword() async {
            final email = resetEmailCtrl.text.trim();
            final code = resetCodeCtrl.text.trim();
            final pass = newPassCtrl.text;
            final passConfirm = newPassConfirmCtrl.text;

            if (code.isEmpty || pass.isEmpty || passConfirm.isEmpty) {
              setDialogState(() => dialogErr = AppLocale.tr('يرجى إكمال جميع الحقول المطلوبة.', 'Please complete all required fields.'));
              return;
            }
            if (pass.length < 8) {
              setDialogState(() => dialogErr = AppLocale.tr('يجب ألا تقل كلمة المرور عن 8 أحرف.', 'The password must be at least 8 characters.'));
              return;
            }
            if (pass != passConfirm) {
              setDialogState(() => dialogErr = AppLocale.tr('تأكيد كلمة المرور غير متطابق.', 'The password confirmation does not match.'));
              return;
            }

            setDialogState(() {
              dialogLoading = true;
              dialogErr = null;
            });

            try {
              final res = await http.post(
                Uri.parse('${MobileState.apiUrl}/auth/reset-password'),
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: jsonEncode({
                  'email': email,
                  'code': code,
                  'password': pass,
                  'password_confirmation': passConfirm,
                }),
              );

              Map<String, dynamic>? data;
              try { data = jsonDecode(res.body); } catch (_) {}

              if (res.statusCode == 200 && data != null && data['status'] == 'success') {
                if (ctx.mounted) Navigator.pop(ctx);
                if (mounted) {
                  _emailCtrl.text = email;
                  _passCtrl.text = pass;
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(AppLocale.tr('تم تعيين كلمة المرور الجديدة بنجاح! يمكنك الآن تسجيل الدخول.', 'Your new password is set. You can sign in now.'))),
                  );
                }
              } else {
                setDialogState(() {
                  dialogLoading = false;
                  dialogErr = data?['message'] ?? AppLocale.tr('كود الاستعادة غير صحيح أو منتهي الصلاحية.', 'The reset code is wrong or expired.');
                });
              }
            } catch (_) {
              setDialogState(() {
                dialogLoading = false;
                dialogErr = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.');
              });
            }
          }

          return Directionality(
            textDirection: AppLocale.direction,
            child: AlertDialog(
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
              title: Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(color: const Color(0xFFEFF6FF), borderRadius: BorderRadius.circular(10)),
                    child: const Icon(Icons.lock_reset, color: Color(0xFF003580), size: 24),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(AppLocale.tr('استعادة كلمة المرور', 'Reset password'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                  ),
                ],
              ),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (dialogErr != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 12),
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(color: Colors.red.shade50, borderRadius: BorderRadius.circular(8)),
                        child: Text(dialogErr!, style: TextStyle(color: Colors.red.shade700, fontSize: 12), textAlign: TextAlign.center),
                      ),
                    if (dialogSuccess != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 12),
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(color: Colors.green.shade50, borderRadius: BorderRadius.circular(8)),
                        child: Text(dialogSuccess!, style: TextStyle(color: Colors.green.shade800, fontSize: 12), textAlign: TextAlign.center),
                      ),

                    if (step == 1) ...[
                      Text(
                        AppLocale.tr('خاص بالزبائن المسجلين: أدخل بريدك الإلكتروني وسنرسل لك كود الاستعادة المكون من 6 أرقام من (info@ahmadinsights.online):', 'For registered guests: enter your email and we will send a 6-digit reset code from (info@ahmadinsights.online):'),
                        style: TextStyle(fontSize: 12, color: Color(0xFF64748B), height: 1.4),
                      ),
                      const SizedBox(height: 14),
                      TextField(
                        controller: resetEmailCtrl,
                        keyboardType: TextInputType.emailAddress,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('البريد الإلكتروني المسجل *', 'Registered email *'),
                          prefixIcon: const Icon(Icons.email_outlined),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                      ),
                    ] else ...[
                      Text(
                        AppLocale.tr('أدخل كود الاستعادة المكون من 6 أرقام المرسل إلى بريدك، ثم أدخل كلمة المرور الجديدة:', 'Enter the 6-digit code sent to your email, then your new password:'),
                        style: TextStyle(fontSize: 12, color: Color(0xFF64748B), height: 1.4),
                      ),
                      const SizedBox(height: 14),
                      TextField(
                        controller: resetCodeCtrl,
                        keyboardType: TextInputType.number,
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontWeight: FontWeight.bold, letterSpacing: 4),
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('كود الاستعادة (6 أرقام) *', 'Reset code (6 digits) *'),
                          prefixIcon: const Icon(Icons.vpn_key_outlined),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: newPassCtrl,
                        obscureText: true,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('كلمة المرور الجديدة *', 'New password *'),
                          prefixIcon: const Icon(Icons.lock_outline),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: newPassConfirmCtrl,
                        obscureText: true,
                        decoration: InputDecoration(
                          labelText: AppLocale.tr('تأكيد كلمة المرور الجديدة *', 'Confirm new password *'),
                          prefixIcon: const Icon(Icons.lock_reset),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(ctx),
                  child: Text(AppLocale.tr('إلغاء', 'Cancel')),
                ),
                ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF003580),
                    foregroundColor: Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  ),
                  onPressed: dialogLoading ? null : (step == 1 ? sendResetEmail : submitNewPassword),
                  child: dialogLoading
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                      : Text(step == 1 ? AppLocale.tr('إرسال كود الاستعادة', 'Send reset code') : AppLocale.tr('حفظ كلمة المرور', 'Save password')),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _signInWithGoogleNative() async {
    setState(() {
      _loading = true;
      _err = null;
    });

    try {
      try {
        await GoogleSignIn.instance.initialize(
          clientId: '467934742059-hnkanpf5954jqgtu18aubhqpj780et00.apps.googleusercontent.com',
          serverClientId: '467934742059-hnkanpf5954jqgtu18aubhqpj780et00.apps.googleusercontent.com',
        );
      } catch (_) {}

      try {
        await GoogleSignIn.instance.signOut();
      } catch (_) {}

      final account = await GoogleSignIn.instance.authenticate(
        scopeHint: ['email', 'profile'],
      );

      final email = account.email;
      final name = account.displayName ?? email.split('@')[0];
      final googleId = account.id;
      String? idToken;
      try {
        idToken = account.authentication.idToken;
      } catch (_) {}

      await _executeGoogleLogin(email, name, googleId: googleId, idToken: idToken);
    } on GoogleSignInException catch (e) {
      if (e.code == GoogleSignInExceptionCode.canceled) {
        if (mounted) setState(() => _loading = false);
        return;
      }
      _showGoogleError();
    } catch (_) {
      _showGoogleError();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _showGoogleError() {
    if (mounted) {
      setState(() => _err = AppLocale.tr('تعذر تسجيل الدخول بحساب Google. يمكنك الدخول بالبريد الإلكتروني وكلمة المرور.', 'Google sign-in failed. You can sign in with email and password.'));
    }
  }

  Future<void> _executeGoogleLogin(String email, String name, {String? googleId, String? idToken}) async {
    setState(() {
      _loading = true;
      _err = null;
    });

    try {
      final res = await http.post(
        Uri.parse('${MobileState.apiUrl}/auth/google-login'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({
          'email': email,
          'name': name.isNotEmpty ? name : email.split('@')[0],
          'google_id': (googleId != null && googleId.isNotEmpty) ? googleId : 'google_${email.hashCode}',
          if (idToken != null && idToken.isNotEmpty) 'id_token': idToken,
        }),
      );

      Map<String, dynamic>? body;
      try {
        body = jsonDecode(res.body);
      } catch (_) {}

      if (res.statusCode == 200 && body != null && body['status'] == 'success') {
        await MobileState.saveSession(body['token'], body['user']);
        await MobileNotificationService.checkNewNotifications();
        widget.onSuccess();
      } else {
        setState(() => _err = body?['message'] ?? AppLocale.tr('تعذر تسجيل الدخول بحساب Google.', 'Google sign-in failed.'));
      }
    } catch (_) {
      setState(() => _err = AppLocale.tr('تعذر الاتصال بالخادم.', 'Could not reach the server.'));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom + 24,
        top: 24,
        left: 20,
        right: 20,
      ),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: Container(width: 40, height: 4, decoration: BoxDecoration(color: Colors.grey.shade300, borderRadius: BorderRadius.circular(2))),
            ),
            const SizedBox(height: 16),

            // Step 1: Verification Code
            if (_isVerifyingCode) ...[
              Text(AppLocale.tr('رمز تأكيد وتفعيل الحساب 🔑', 'Account verification code 🔑'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold), textAlign: TextAlign.center),
              const SizedBox(height: 8),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFEFF6FF),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFBFDBFE)),
                ),
                child: Text(
                  AppLocale.tr('تم إرسال كود التفعيل المكون من 6 أرقام من البريد الرسمي (info@ahmadinsights.online) إلى بريدك:\n$_pendingEmail\nيرجى مراجعة صندوق الوارد لإدخال الكود أدناه.', 'A 6-digit activation code was sent from (info@ahmadinsights.online) to:\n$_pendingEmail\nCheck your inbox and enter the code below.'),
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 12, color: Color(0xFF003580), fontWeight: FontWeight.w600, height: 1.5),
                ),
              ),
              const SizedBox(height: 16),
              if (_err != null) Text(_err!, style: const TextStyle(color: Colors.red, fontSize: 12), textAlign: TextAlign.center),
              const SizedBox(height: 10),
              TextField(
                controller: _codeCtrl,
                keyboardType: TextInputType.number,
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 22, fontWeight: FontWeight.bold, letterSpacing: 8),
                decoration: InputDecoration(
                  hintText: '------',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                ),
              ),
              const SizedBox(height: 16),
              ElevatedButton(
                style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white, padding: const EdgeInsets.symmetric(vertical: 14)),
                onPressed: _loading ? null : _submitVerifyCode,
                child: _loading ? const CircularProgressIndicator(color: Colors.white) : Text(AppLocale.tr('تأكيد الدخول والتفعيل', 'Verify and sign in'), style: TextStyle(fontWeight: FontWeight.bold)),
              ),
              const SizedBox(height: 8),
              TextButton.icon(
                onPressed: _loading ? null : _resendCode,
                icon: const Icon(Icons.refresh, size: 16),
                label: Text(AppLocale.tr('إعادة إرسال رمز التفعيل إلى بريدك', 'Resend the code to your email')),
              ),
            ]
            // Step 2: Login or Register Form
            else ...[
              Text(
                _isRegister ? AppLocale.tr('إنشاء حساب نزيل جديد', 'Create a guest account') : AppLocale.tr('تسجيل الدخول إلى حسابك', 'Sign in to your account'),
                style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              if (_err != null) Text(_err!, style: const TextStyle(color: Colors.red, fontSize: 12), textAlign: TextAlign.center),

              if (_isRegister) ...[
                TextField(
                  controller: _nameCtrl,
                  decoration: InputDecoration(labelText: AppLocale.tr('الاسم الكامل *', 'Full name *'), prefixIcon: Icon(Icons.person_outline)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _emailCtrl,
                  keyboardType: TextInputType.emailAddress,
                  decoration: InputDecoration(labelText: AppLocale.tr('البريد الإلكتروني *', 'Email *'), prefixIcon: Icon(Icons.email_outlined)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _phoneCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(labelText: AppLocale.tr('رقم الهاتف / الجوال', 'Phone number'), prefixIcon: Icon(Icons.phone_outlined)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _passCtrl,
                  obscureText: true,
                  decoration: InputDecoration(labelText: AppLocale.tr('كلمة المرور *', 'Password *'), prefixIcon: Icon(Icons.lock_outline)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _passConfirmCtrl,
                  obscureText: true,
                  decoration: InputDecoration(labelText: AppLocale.tr('تأكيد كلمة المرور *', 'Confirm password *'), prefixIcon: Icon(Icons.lock_reset)),
                ),
              ] else ...[
                TextField(
                  controller: _emailCtrl,
                  keyboardType: TextInputType.emailAddress,
                  decoration: InputDecoration(labelText: AppLocale.tr('البريد الإلكتروني *', 'Email *'), prefixIcon: Icon(Icons.email_outlined)),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _passCtrl,
                  obscureText: true,
                  decoration: InputDecoration(labelText: AppLocale.tr('كلمة المرور *', 'Password *'), prefixIcon: Icon(Icons.lock_outline)),
                ),
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton(
                    onPressed: _openForgotPasswordDialog,
                    child: Text(AppLocale.tr('نسيت كلمة المرور؟', 'Forgot your password?'), style: TextStyle(fontSize: 12, color: Color(0xFF003580), fontWeight: FontWeight.bold)),
                  ),
                ),
              ],
              const SizedBox(height: 16),

              ElevatedButton(
                style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF003580), foregroundColor: Colors.white, padding: const EdgeInsets.symmetric(vertical: 14)),
                onPressed: _loading ? null : (_isRegister ? _submitRegister : _submitLogin),
                child: _loading ? const CircularProgressIndicator(color: Colors.white) : Text(_isRegister ? AppLocale.tr('إكمال التسجيل واستلام كود التفعيل 📨', 'Register and get the activation code 📨') : AppLocale.tr('تسجيل الدخول', 'Sign in'), style: const TextStyle(fontWeight: FontWeight.bold)),
              ),
              const SizedBox(height: 12),

              // Google Login Option (the web build would need Google's own button, so it uses email only)
              if (!kIsWeb) OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  side: BorderSide(color: Colors.grey.shade300),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                onPressed: _loading ? null : _signInWithGoogleNative,
                icon: const Text('G', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18, color: Colors.red)),
                label: Text(AppLocale.tr('المتابعة بحساب Google الرسمي', 'Continue with Google')),
              ),
              const SizedBox(height: 12),

              TextButton(
                onPressed: () {
                  setState(() {
                    _isRegister = !_isRegister;
                    _err = null;
                  });
                },
                child: Text(_isRegister ? AppLocale.tr('لديك حساب بالفعل؟ سجل الدخول', 'Already have an account? Sign in') : AppLocale.tr('ليس لديك حساب؟ سجل حساباً جديداً', 'No account? Create one')),
              ),
              if (kIsWeb) const _FullSiteLink(),
            ],
          ],
        ),
      ),
    );
  }
}
