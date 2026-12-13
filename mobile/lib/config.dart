import 'package:shared_preferences/shared_preferences.dart';

/// Where the app talks to: the address of the SinhVienMarket **website** (Next.js).
/// The website forwards `/api/*` and product images to the PHP API, so the app uses
/// exactly the same accounts, listings, chats and orders as the web version.
///
/// - Android emulator + web running on this PC: `http://10.0.2.2:3000` (default).
/// - Real phone on the same Wi-Fi: `http://<LAN IP of the PC>:3000`.
/// - Deployed site: its `https://` address.
///
/// Build-time default: `flutter build apk --dart-define=SVM_BASE_URL=https://...`.
/// Users can change it in "Tôi → Cài đặt máy chủ".
class AppConfig {
  AppConfig._();

  static const String defaultBaseUrl =
      String.fromEnvironment('SVM_BASE_URL', defaultValue: 'http://10.0.2.2:3000');
  static const String _key = 'svm.baseUrl';

  static String baseUrl = defaultBaseUrl;

  static Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    baseUrl = normalize(prefs.getString(_key) ?? defaultBaseUrl);
  }

  static Future<void> save(String url) async {
    baseUrl = normalize(url);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_key, baseUrl);
  }

  /// `http(s)://host[:port]` without a trailing slash; anything else is refused.
  static String normalize(String url) {
    var value = url.trim();
    while (value.endsWith('/')) {
      value = value.substring(0, value.length - 1);
    }
    return value;
  }

  static bool isValid(String url) {
    final uri = Uri.tryParse(normalize(url));
    return uri != null && (uri.scheme == 'http' || uri.scheme == 'https') && uri.host.isNotEmpty && uri.path.isEmpty;
  }

  /// Absolute URL for a path returned by the API (`/products/image?id=3`).
  static String absolute(String? path) {
    if (path == null || path.isEmpty) return '';
    if (path.startsWith('http://') || path.startsWith('https://')) return path;
    return '$baseUrl${path.startsWith('/') ? '' : '/'}$path';
  }
}
