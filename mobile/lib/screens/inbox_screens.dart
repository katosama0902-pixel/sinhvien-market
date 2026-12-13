import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../api/services.dart';
import '../state/session.dart';
import '../ui/format.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Thông báo của tài khoản (order updates, moderation results, chat…).
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<AppNotification>? _items;
  Object? _error;

  @override
  void initState() {
    super.initState();
    Session.instance.addListener(_onSession);
    _load();
  }

  @override
  void dispose() {
    Session.instance.removeListener(_onSession);
    super.dispose();
  }

  void _onSession() {
    if (mounted) _load();
  }

  Future<void> _load() async {
    if (!Session.instance.signedIn) {
      if (mounted) setState(() => _items = null);
      return;
    }
    try {
      final items = await Api.notifications();
      if (!mounted) return;
      setState(() {
        _items = items;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  /// Website links inside notifications, opened natively when the app has the screen.
  void _open(AppNotification n) {
    if (!n.isRead) {
      Api.markNotificationRead(n.id).then((_) => _load()).catchError((_) {});
    }
    final href = n.href;
    final product = RegExp(r'^/products/(\d+)').firstMatch(href);
    if (product != null) {
      Navigator.of(context).pushNamed('/product/${product.group(1)}');
    } else if (href.startsWith('/transactions')) {
      Navigator.of(context).pushNamed('/orders');
    } else if (href.startsWith('/chat')) {
      Navigator.of(context).pushNamed('/chats');
    } else if (href.startsWith('/residence')) {
      Navigator.of(context).pushNamed('/notices');
    } else if (href.startsWith('/')) {
      openWeb(context, href);
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: const Text('Thông báo')),
      body: !Session.instance.signedIn
          ? const LoginRequired(text: 'Đăng nhập để nhận thông báo đơn hàng, tin nhắn và kết quả duyệt tin.')
          : items == null
              ? (_error != null ? ErrorState(_error!, onRetry: _load) : const Center(child: CircularProgressIndicator()))
              : RefreshIndicator(
                  onRefresh: _load,
                  child: items.isEmpty
                      ? ListView(children: const [SizedBox(height: 80), EmptyState(icon: Icons.notifications_none, text: 'Chưa có thông báo')])
                      : ListView.separated(
                          itemCount: items.length,
                          separatorBuilder: (_, _) => const Divider(height: 1),
                          itemBuilder: (context, i) {
                            final n = items[i];
                            return Material(
                              color: n.isRead ? Colors.white : const Color(0xFFFFF4EE),
                              child: ListTile(
                                leading: Icon(n.isRead ? Icons.notifications_none : Icons.notifications_active, color: Brand.price),
                                title: Text(n.title, style: TextStyle(fontWeight: n.isRead ? FontWeight.w500 : FontWeight.w700)),
                                subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  if (n.body.isNotEmpty) Text(n.body, maxLines: 3, overflow: TextOverflow.ellipsis),
                                  Text(timeAgo(n.createdAt), style: const TextStyle(fontSize: 11, color: Colors.black45)),
                                ]),
                                onTap: () => _open(n),
                              ),
                            );
                          },
                        ),
                ),
    );
  }
}

/// Thông báo & sự kiện của Ban quản lý KTX.
class NoticesScreen extends StatefulWidget {
  const NoticesScreen({super.key});

  @override
  State<NoticesScreen> createState() => _NoticesScreenState();
}

class _NoticesScreenState extends State<NoticesScreen> {
  List<Notice>? _items;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final items = await Api.notices();
      if (!mounted) return;
      setState(() {
        _items = items;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: const Text('Bảng tin KTX')),
      body: !Session.instance.signedIn
          ? const LoginRequired(text: 'Đăng nhập bằng tài khoản sinh viên KTX để xem bảng tin.')
          : items == null
              ? (_error != null ? ErrorState(_error!, onRetry: _load) : const Center(child: CircularProgressIndicator()))
              : items.isEmpty
                  ? const EmptyState(icon: Icons.campaign_outlined, text: 'Ban quản lý chưa đăng thông báo nào.')
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: const EdgeInsets.all(8),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 8),
                        itemBuilder: (context, i) => _NoticeCard(items[i]),
                      ),
                    ),
    );
  }
}

class _NoticeCard extends StatelessWidget {
  const _NoticeCard(this.notice);

  final Notice notice;

  @override
  Widget build(BuildContext context) {
    final n = notice;
    final (label, color) = switch (n.type) {
      'event' => ('Sự kiện', Brand.buy),
      'rule' => ('Nội quy', Brand.building),
      _ => ('Thông báo', Brand.primary),
    };
    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        if (n.bannerUrl != null) AspectRatio(aspectRatio: 2.4, child: NetImage(n.bannerUrl)),
        Padding(
          padding: const EdgeInsets.all(12),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                decoration: BoxDecoration(color: color.withValues(alpha: .12), borderRadius: BorderRadius.circular(4)),
                child: Text(label, style: TextStyle(color: color, fontSize: 11, fontWeight: FontWeight.w700)),
              ),
              if (n.isFeatured) ...[
                const SizedBox(width: 6),
                const Icon(Icons.star, size: 16, color: Brand.buy),
              ],
              const Spacer(),
              Text(timeAgo(n.createdAt), style: const TextStyle(fontSize: 11, color: Colors.black45)),
            ]),
            const SizedBox(height: 6),
            Text(n.title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            if (n.eventAt != null || n.location.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(
                [if (n.eventAt != null) DateFormat("HH:mm 'ngày' dd/MM/yyyy").format(n.eventAt!), if (n.location.isNotEmpty) n.location].join(' · '),
                style: const TextStyle(color: Brand.buy, fontSize: 12),
              ),
            ],
            const SizedBox(height: 6),
            Text(n.body, style: const TextStyle(height: 1.4)),
          ]),
        ),
      ]),
    );
  }
}
