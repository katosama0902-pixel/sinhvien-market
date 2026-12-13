import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../api/services.dart';
import '../state/session.dart';
import '../ui/format.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Đơn mua / đơn bán theo tab trạng thái (Shopee-style). Transitions are checked again
/// by the server (seller: pending→shipping→delivered, buyer: completes or cancels pending).
class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key, this.selling = false});

  final bool selling;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  static const _tabs = [
    ('pending', 'Chờ xác nhận'),
    ('shipping', 'Đang giao'),
    ('delivered', 'Đã giao'),
    ('completed', 'Hoàn thành'),
    ('cancelled', 'Đã hủy'),
  ];

  late bool _selling = widget.selling;
  List<Order>? _orders;
  Object? _error;
  final Set<int> _busy = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final orders = await Api.orders();
      if (!mounted) return;
      setState(() {
        _orders = orders;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _update(Order o, String status, String confirm) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        content: Text(confirm),
        actions: [
          TextButton(onPressed: () => Navigator.of(c).pop(false), child: const Text('Không')),
          FilledButton(onPressed: () => Navigator.of(c).pop(true), child: const Text('Đồng ý')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _busy.add(o.id));
    try {
      final message = await Api.updateOrder(o.id, status);
      if (mounted) showSnack(context, message);
      await _load();
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _busy.remove(o.id));
    }
  }

  List<Widget> _actions(Order o) {
    final paidOrProof = o.paymentStatus == 'paid' || o.hasPaymentProof;
    final out = <Widget>[];
    if (_selling) {
      if (o.orderStatus == 'pending') {
        final canShip = o.paymentMethod == 'cod' || o.paymentStatus == 'paid';
        out.add(FilledButton(
          onPressed: canShip ? () => _update(o, 'shipping', 'Xác nhận đơn và bắt đầu giao cho ${o.buyerName}?') : null,
          child: Text(canShip ? 'Giao hàng' : 'Chờ thanh toán'),
        ));
      }
      if (o.orderStatus == 'shipping') {
        out.add(FilledButton(onPressed: () => _update(o, 'delivered', 'Bạn đã giao món này cho người mua?'), child: const Text('Đã giao')));
      }
      if ((o.orderStatus == 'pending' || o.orderStatus == 'shipping') && !paidOrProof) {
        out.add(OutlinedButton(onPressed: () => _update(o, 'cancelled', 'Hủy đơn #${o.id}? Món đồ sẽ được mở bán lại.'), child: const Text('Hủy đơn')));
      }
    } else {
      if (o.orderStatus == 'pending' && o.paymentMethod != 'cod' && !paidOrProof) {
        out.add(FilledButton(onPressed: () => openWeb(context, '/transactions'), child: const Text('Thanh toán trên web')));
      }
      if (o.orderStatus == 'shipping' || o.orderStatus == 'delivered') {
        out.add(FilledButton(
          style: FilledButton.styleFrom(backgroundColor: Brand.price),
          onPressed: () => _update(o, 'completed', 'Bạn đã nhận hàng và kiểm tra đúng mô tả?'),
          child: const Text('Đã nhận hàng'),
        ));
      }
      if (o.orderStatus == 'pending' && !paidOrProof) {
        out.add(OutlinedButton(onPressed: () => _update(o, 'cancelled', 'Hủy đơn #${o.id}?'), child: const Text('Hủy đơn')));
      }
    }
    return out;
  }

  @override
  Widget build(BuildContext context) {
    if (!Session.instance.signedIn) {
      return Scaffold(appBar: AppBar(title: const Text('Đơn hàng')), body: const LoginRequired());
    }
    final mine = (_orders ?? const <Order>[]).where((o) => o.role == (_selling ? 'seller' : 'buyer')).toList();
    return DefaultTabController(
      length: _tabs.length,
      child: Scaffold(
        appBar: AppBar(
          title: Text(_selling ? 'Đơn bán' : 'Đơn mua'),
          actions: [
            TextButton(
              style: TextButton.styleFrom(foregroundColor: Colors.white),
              onPressed: () => setState(() => _selling = !_selling),
              child: Text(_selling ? 'Xem đơn mua' : 'Xem đơn bán'),
            ),
          ],
          bottom: TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            labelColor: Colors.white,
            unselectedLabelColor: Colors.white70,
            indicatorColor: Colors.white,
            tabs: [
              for (final (status, label) in _tabs)
                Tab(text: '$label (${mine.where((o) => o.orderStatus == status).length})'),
            ],
          ),
        ),
        body: _orders == null
            ? (_error != null ? ErrorState(_error!, onRetry: _load) : const Center(child: CircularProgressIndicator()))
            : TabBarView(children: [
                for (final (status, _) in _tabs)
                  RefreshIndicator(
                    onRefresh: _load,
                    child: Builder(builder: (context) {
                      final list = mine.where((o) => o.orderStatus == status).toList();
                      if (list.isEmpty) {
                        return ListView(children: const [
                          SizedBox(height: 80),
                          EmptyState(icon: Icons.receipt_long_outlined, text: 'Chưa có đơn hàng'),
                        ]);
                      }
                      return ListView.separated(
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        itemCount: list.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 8),
                        itemBuilder: (context, i) => _OrderCard(
                          order: list[i],
                          selling: _selling,
                          busy: _busy.contains(list[i].id),
                          actions: _actions(list[i]),
                        ),
                      );
                    }),
                  ),
              ]),
      ),
    );
  }
}

class _OrderCard extends StatelessWidget {
  const _OrderCard({required this.order, required this.selling, required this.busy, required this.actions});

  final Order order;
  final bool selling;
  final bool busy;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final o = order;
    return Container(
      key: ValueKey('order-${o.id}'),
      color: Colors.white,
      padding: const EdgeInsets.all(12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Icon(selling ? Icons.person_outline : Icons.storefront_outlined, size: 18, color: Colors.black54),
          const SizedBox(width: 6),
          Expanded(child: Text(selling ? 'Người mua: ${o.buyerName}' : o.sellerName, style: const TextStyle(fontWeight: FontWeight.w600))),
          Text(orderStatusLabel(o.orderStatus).toUpperCase(), style: const TextStyle(color: Brand.price, fontSize: 12, fontWeight: FontWeight.w700)),
        ]),
        const Divider(),
        InkWell(
          onTap: () => Navigator.of(context).pushNamed('/product/${o.productId}'),
          child: Row(children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: SizedBox(width: 64, height: 64, child: NetImage('/products/image?id=${o.productId}')),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(o.productTitle, maxLines: 2, overflow: TextOverflow.ellipsis),
                const SizedBox(height: 4),
                Text('${paymentLabel(o.paymentMethod)} · ${o.paymentStatus == 'paid' ? 'đã thanh toán' : (o.hasPaymentProof ? 'đã gửi biên lai' : 'chưa thanh toán')}',
                    style: const TextStyle(fontSize: 12, color: Colors.black54)),
              ]),
            ),
          ]),
        ),
        const SizedBox(height: 8),
        Row(children: [
          Text('Đơn #${o.id} · ${timeAgo(o.createdAt)}', style: const TextStyle(fontSize: 12, color: Colors.black45)),
          const Spacer(),
          const Text('Thành tiền: ', style: TextStyle(fontSize: 13)),
          Text(vnd(o.amount), style: const TextStyle(color: Brand.price, fontWeight: FontWeight.w700)),
        ]),
        if (actions.isNotEmpty) ...[
          const SizedBox(height: 8),
          busy
              ? const Align(alignment: Alignment.centerRight, child: CircularProgressIndicator(strokeWidth: 2))
              : Align(alignment: Alignment.centerRight, child: Wrap(spacing: 8, runSpacing: 4, children: actions)),
        ],
      ]),
    );
  }
}
