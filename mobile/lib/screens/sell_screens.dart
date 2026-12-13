import 'dart:typed_data';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../api/services.dart';
import '../state/session.dart';
import '../ui/format.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// Đăng bán nhanh từ điện thoại (chụp ảnh → điền tin). Tin mới đi qua đúng quy trình kiểm
/// duyệt của web (AI + Admin); đấu giá giảm dần thì đăng trên web vì cần nhiều thông số.
class SellScreen extends StatefulWidget {
  const SellScreen({super.key});

  @override
  State<SellScreen> createState() => _SellScreenState();
}

class _SellScreenState extends State<SellScreen> {
  final _title = TextEditingController();
  final _description = TextEditingController();
  final _price = TextEditingController();
  List<Category> _categories = const [];
  int? _categoryId;
  String _type = 'sale';
  String _condition = 'used';
  XFile? _photo;
  Uint8List? _photoBytes;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    Api.categories().then((c) {
      if (mounted) setState(() => _categories = c);
    }).catchError((_) {});
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    _price.dispose();
    super.dispose();
  }

  Future<void> _pick(ImageSource source) async {
    try {
      // ≤1600 px JPEG keeps the upload well under the server's 3 MB limit.
      final file = await ImagePicker().pickImage(source: source, maxWidth: 1600, maxHeight: 1600, imageQuality: 85);
      if (file == null) return;
      final bytes = await file.readAsBytes();
      if (!mounted) return;
      setState(() {
        _photo = file;
        _photoBytes = bytes;
      });
    } catch (_) {
      if (mounted) showSnack(context, 'Không mở được máy ảnh/thư viện ảnh.');
    }
  }

  String? _validate() {
    final title = _title.text.trim();
    final description = _description.text.trim();
    if (_photo == null) return 'Thêm 1 ảnh thật của món đồ.';
    if (title.length < 5 || title.length > 200) return 'Tiêu đề từ 5 đến 200 ký tự.';
    if (description.length < 10) return 'Mô tả ít nhất 10 ký tự (tình trạng, năm mua, lý do bán…).';
    if (_categoryId == null) return 'Chọn danh mục.';
    if (_type == 'sale') {
      final price = int.tryParse(_price.text.replaceAll(RegExp(r'[^0-9]'), ''));
      if (price == null || price < 1000 || price > 1000000000) return 'Giá từ 1.000đ đến 1.000.000.000đ.';
    }
    return null;
  }

  Future<void> _submit() async {
    final problem = _validate();
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final message = await Api.createListing(
        title: _title.text.trim(),
        description: _description.text.trim(),
        categoryId: _categoryId!,
        type: _type,
        condition: _condition,
        price: _type == 'sale' ? int.parse(_price.text.replaceAll(RegExp(r'[^0-9]'), '')) : null,
        imagePath: _photo!.path,
      );
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Đã gửi tin đăng'),
          content: Text('$message\nKết quả duyệt sẽ có trong mục Thông báo.'),
          actions: [FilledButton(onPressed: () => Navigator.of(c).pop(), child: const Text('OK'))],
        ),
      );
      if (!mounted) return;
      setState(() {
        _title.clear();
        _description.clear();
        _price.clear();
        _photo = null;
        _photoBytes = null;
      });
      Navigator.of(context).pushNamed('/my-listings');
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!Session.instance.signedIn) {
      return Scaffold(
        appBar: AppBar(title: const Text('Đăng bán')),
        body: const LoginRequired(text: 'Đăng nhập để đăng bán đồ của bạn.'),
      );
    }
    return Scaffold(
      appBar: AppBar(title: const Text('Đăng bán')),
      body: ListView(padding: const EdgeInsets.all(12), children: [
        Container(
          height: 170,
          decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(10), border: Border.all(color: Colors.black12)),
          clipBehavior: Clip.antiAlias,
          child: _photo == null
              ? Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
                  TextButton.icon(onPressed: () => _pick(ImageSource.camera), icon: const Icon(Icons.photo_camera_outlined), label: const Text('Chụp ảnh')),
                  TextButton.icon(onPressed: () => _pick(ImageSource.gallery), icon: const Icon(Icons.photo_library_outlined), label: const Text('Chọn ảnh')),
                ])
              : Stack(fit: StackFit.expand, children: [
                  if (_photoBytes != null) Image.memory(_photoBytes!, fit: BoxFit.cover),
                  Positioned(
                    right: 6,
                    top: 6,
                    child: IconButton.filledTonal(onPressed: () => setState(() {
                        _photo = null;
                        _photoBytes = null;
                      }), icon: const Icon(Icons.close)),
                  ),
                ]),
        ),
        const SizedBox(height: 4),
        const Text('Ảnh thật của món đồ. Ảnh trùng tin người khác hoặc hàng cấm sẽ bị giữ lại để Admin duyệt.',
            style: TextStyle(fontSize: 12, color: Colors.black54)),
        const SizedBox(height: 12),
        TextField(controller: _title, maxLength: 200, decoration: const InputDecoration(labelText: 'Tiêu đề', hintText: 'VD: Nồi cơm điện 1.2L còn tốt')),
        TextField(
          controller: _description,
          minLines: 3,
          maxLines: 8,
          maxLength: 5000,
          decoration: const InputDecoration(labelText: 'Mô tả', hintText: 'Tình trạng, thời gian dùng, phụ kiện kèm theo…'),
        ),
        DropdownButtonFormField<int>(
          initialValue: _categoryId,
          decoration: const InputDecoration(labelText: 'Danh mục'),
          items: [for (final c in _categories) DropdownMenuItem(value: c.id, child: Text(c.name))],
          onChanged: (v) => setState(() => _categoryId = v),
        ),
        const SizedBox(height: 12),
        SegmentedButton<String>(
          segments: const [
            ButtonSegment(value: 'sale', label: Text('Bán'), icon: Icon(Icons.sell_outlined)),
            ButtonSegment(value: 'exchange', label: Text('Trao đổi'), icon: Icon(Icons.swap_horiz)),
          ],
          selected: {_type},
          onSelectionChanged: (s) => setState(() => _type = s.first),
        ),
        const SizedBox(height: 12),
        if (_type == 'sale')
          TextField(
            controller: _price,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: 'Giá bán (đ)', hintText: 'VD: 150000'),
          ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          initialValue: _condition,
          decoration: const InputDecoration(labelText: 'Tình trạng'),
          items: [for (final c in const ['new', 'like_new', 'used', 'worn']) DropdownMenuItem(value: c, child: Text(conditionLabel(c)))],
          onChanged: (v) => setState(() => _condition = v ?? 'used'),
        ),
        if (_error != null) ...[
          const SizedBox(height: 12),
          Text(_error!, style: const TextStyle(color: Colors.red)),
        ],
        const SizedBox(height: 16),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: Brand.price, minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : _submit,
          child: _busy
              ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
              : const Text('Đăng tin'),
        ),
        const SizedBox(height: 8),
        TextButton(onPressed: () => openWeb(context, '/products/create'), child: const Text('Đăng đấu giá giảm dần trên web')),
      ]),
    );
  }
}

/// Tin đăng của tôi, with the moderation status.
class MyListingsScreen extends StatefulWidget {
  const MyListingsScreen({super.key});

  @override
  State<MyListingsScreen> createState() => _MyListingsScreenState();
}

class _MyListingsScreenState extends State<MyListingsScreen> {
  List<Product>? _items;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final items = await Api.myListings();
      if (!mounted) return;
      setState(() {
        _items = items;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  static (String, Color) _status(String s) => switch (s) {
        'active' => ('Đang bán', Brand.safe),
        'pending' => ('Chờ duyệt', Brand.buy),
        'rejected' => ('Bị từ chối', Colors.red),
        'sold' => ('Đã bán', Colors.black45),
        'hidden' => ('Đã ẩn', Colors.black45),
        _ => (s, Colors.black45),
      };

  @override
  Widget build(BuildContext context) {
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: const Text('Tin đăng của tôi')),
      body: items == null
          ? (_error != null ? ErrorState(_error!, onRetry: _load) : const Center(child: CircularProgressIndicator()))
          : items.isEmpty
              ? const EmptyState(icon: Icons.inventory_2_outlined, text: 'Bạn chưa đăng tin nào.')
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView.separated(
                    itemCount: items.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (context, i) {
                      final p = items[i];
                      final (label, color) = _status(p.status);
                      return Material(
                        color: Colors.white,
                        child: ListTile(
                          leading: ClipRRect(borderRadius: BorderRadius.circular(6), child: SizedBox(width: 52, height: 52, child: NetImage(p.imageUrl))),
                          title: Text(p.title, maxLines: 2, overflow: TextOverflow.ellipsis),
                          subtitle: PriceText(p, size: 13),
                          trailing: Text(label, style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: 12)),
                          onTap: p.status == 'active' ? () => Navigator.of(context).pushNamed('/product/${p.id}') : null,
                        ),
                      );
                    },
                  ),
                ),
    );
  }
}
