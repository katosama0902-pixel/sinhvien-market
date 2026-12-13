import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../config.dart';

/// Error from the API envelope `{success:false, error:{code, message}}` or the network.
class ApiException implements Exception {
  ApiException(this.status, this.code, this.message);

  final int status;
  final String code;
  final String message;

  bool get isUnauthorized => status == 401;

  @override
  String toString() => message;
}

/// HTTP client with the same session rules as the browser:
/// - the PHP session cookie is kept (and saved, so the user stays signed in);
/// - every write sends the CSRF token in `X-CSRF-Token`, fetched from `/api/auth/csrf`;
/// - an expired CSRF token is refreshed once automatically.
class ApiClient {
  ApiClient._();

  static final ApiClient instance = ApiClient._();
  static const _cookieKey = 'svm.cookies';
  static const _timeout = Duration(seconds: 30);

  final http.Client _http = http.Client();
  final Map<String, String> _cookies = {};
  String? _csrf;

  Future<void> restore() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(_cookieKey);
    if (saved == null) return;
    try {
      _cookies.addAll(Map<String, String>.from(jsonDecode(saved) as Map));
    } catch (_) {
      await prefs.remove(_cookieKey);
    }
  }

  Future<void> clearSession() async {
    _cookies.clear();
    _csrf = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_cookieKey);
  }

  /// A new CSRF token comes with every sign-in.
  void useCsrf(String? token) {
    if (token != null && token.isNotEmpty) _csrf = token;
  }

  Uri uri(String path, [Map<String, String>? query]) {
    final base = Uri.parse('${AppConfig.baseUrl}/api$path');
    return (query == null || query.isEmpty) ? base : base.replace(queryParameters: {...base.queryParameters, ...query});
  }

  Map<String, String> _headers({bool json = false}) => {
        'Accept': 'application/json',
        if (json) 'Content-Type': 'application/json; charset=utf-8',
        if (_cookies.isNotEmpty) 'Cookie': _cookies.entries.map((e) => '${e.key}=${e.value}').join('; '),
        'X-CSRF-Token': ?_csrf,
      };

  Future<void> _storeCookies(http.BaseResponse response) async {
    final raw = response.headers['set-cookie'];
    if (raw == null || raw.isEmpty) return;
    // package:http joins several Set-Cookie headers with ","; split only before "name=".
    for (final part in raw.split(RegExp(r',(?=\s*[A-Za-z0-9_\-.]+=)'))) {
      final pair = part.split(';').first.trim();
      final eq = pair.indexOf('=');
      if (eq <= 0) continue;
      final name = pair.substring(0, eq);
      final value = pair.substring(eq + 1);
      final lower = part.toLowerCase();
      final expired = value.isEmpty ||
          value == 'deleted' ||
          lower.contains('max-age=0') ||
          RegExp(r'expires=[^;]*\b19[0-9]{2}\b').hasMatch(lower);
      if (expired) {
        _cookies.remove(name);
      } else {
        _cookies[name] = value;
      }
    }
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_cookieKey, jsonEncode(_cookies));
  }

  Future<String> _csrfToken() async {
    if (_csrf != null) return _csrf!;
    final env = await get('/auth/csrf');
    _csrf = (env['data'] as Map)['token'] as String;
    return _csrf!;
  }

  /// GET → the whole envelope (`data`, `meta`, `message`).
  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query}) =>
      _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path, [Object? body]) => _send('POST', path, body: body ?? const {}, write: true);

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Object? body,
    bool write = false,
    bool retried = false,
  }) async {
    if (write) await _csrfToken();
    final request = http.Request(method, uri(path, query))..headers.addAll(_headers(json: body != null));
    if (body != null) request.body = jsonEncode(body);
    final response = await _run(() async => http.Response.fromStream(await _http.send(request)));
    await _storeCookies(response);
    try {
      return _decode(response);
    } on ApiException catch (e) {
      if (write && !retried && e.code == 'INVALID_CSRF') {
        _csrf = null;
        return _send(method, path, query: query, body: body, write: write, retried: true);
      }
      rethrow;
    }
  }

  /// multipart/form-data upload (listing photo). The server checks the real image type.
  Future<Map<String, dynamic>> multipart(
    String path,
    Map<String, String> fields, {
    String? fileField,
    String? filePath,
  }) async {
    await _csrfToken();
    final request = http.MultipartRequest('POST', uri(path))
      ..headers.addAll(_headers())
      ..fields.addAll(fields);
    if (fileField != null && filePath != null) {
      request.files.add(await http.MultipartFile.fromPath(fileField, filePath));
    }
    final response = await _run(() async => http.Response.fromStream(await _http.send(request)));
    await _storeCookies(response);
    return _decode(response);
  }

  Future<http.Response> _run(Future<http.Response> Function() call) async {
    try {
      return await call().timeout(_timeout);
    } on TimeoutException {
      throw ApiException(0, 'TIMEOUT', 'Máy chủ phản hồi quá lâu. Vui lòng thử lại.');
    } on SocketException {
      throw ApiException(0, 'OFFLINE',
          'Không kết nối được tới ${AppConfig.baseUrl}. Kiểm tra mạng hoặc địa chỉ máy chủ (Tôi → Cài đặt máy chủ).');
    } on http.ClientException {
      throw ApiException(0, 'OFFLINE', 'Không kết nối được tới máy chủ. Vui lòng thử lại.');
    }
  }

  Map<String, dynamic> _decode(http.Response response) {
    Map<String, dynamic>? json;
    try {
      final decoded = jsonDecode(utf8.decode(response.bodyBytes));
      if (decoded is Map<String, dynamic>) json = decoded;
    } catch (_) {
      json = null;
    }
    final ok = response.statusCode >= 200 && response.statusCode < 300;
    if (ok && json != null && json['success'] != false) return json;
    final error = json?['error'];
    if (error is Map) {
      throw ApiException(response.statusCode, '${error['code']}', '${error['message']}');
    }
    final message = json?['message'];
    throw ApiException(
      response.statusCode,
      'HTTP_${response.statusCode}',
      message is String && message.isNotEmpty
          ? message
          : response.statusCode == 401
              ? 'Bạn cần đăng nhập để tiếp tục.'
              : 'Máy chủ trả lỗi (HTTP ${response.statusCode}).',
    );
  }
}
