import 'package:intl/intl.dart';

final NumberFormat _vnd = NumberFormat.decimalPattern('vi_VN');

/// 150000 → "150.000đ"
String vnd(int? value) => value == null ? '' : '${_vnd.format(value)}đ';

String conditionLabel(String condition) => switch (condition) {
      'new' => 'Mới 100%',
      'like_new' => 'Như mới',
      'used' => 'Đã sử dụng',
      'worn' => 'Cũ',
      _ => condition,
    };

String typeLabel(String type) => switch (type) {
      'sale' => 'Mua bán',
      'exchange' => 'Trao đổi',
      'auction' => 'Đấu giá',
      _ => type,
    };

String orderStatusLabel(String status) => switch (status) {
      'pending' => 'Chờ xác nhận',
      'shipping' => 'Đang giao',
      'delivered' => 'Đã giao',
      'completed' => 'Hoàn thành',
      'cancelled' => 'Đã hủy',
      _ => status,
    };

String paymentLabel(String method) => switch (method) {
      'cod' => 'Tiền mặt khi gặp',
      'banking' => 'Chuyển khoản',
      'momo' => 'Ví MoMo',
      'zalopay' => 'ZaloPay',
      _ => method,
    };

/// API times are campus-local "YYYY-MM-DD HH:MM:SS".
DateTime? parseApiTime(String value) => DateTime.tryParse(value.replaceFirst(' ', 'T'));

String timeAgo(String value, {DateTime? now}) {
  final time = parseApiTime(value);
  if (time == null) return '';
  final diff = (now ?? DateTime.now()).difference(time);
  if (diff.inMinutes < 1) return 'vừa xong';
  if (diff.inMinutes < 60) return '${diff.inMinutes} phút trước';
  if (diff.inHours < 24) return '${diff.inHours} giờ trước';
  if (diff.inDays < 30) return '${diff.inDays} ngày trước';
  return DateFormat('dd/MM/yyyy').format(time);
}

/// "~0.3 km" with a decimal comma would confuse a mixed UI; the API already rounds to 0.1 km.
String km(double value) => '~${value.toStringAsFixed(1)} km';
