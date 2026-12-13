import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../api/services.dart';
import '../ui/widgets.dart';

/// Tìm kiếm theo từ khóa + lọc danh mục/kiểu tin (same `/api/marketplace/products` as the web list).
class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key, this.category});

  final Category? category;

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final _query = TextEditingController();
  final _scroll = ScrollController();
  final List<Product> _items = [];
  List<Category> _categories = const [];
  int? _categoryId;
  String? _type;
  int _page = 1;
  int _total = 0;
  bool _hasMore = false;
  bool _loading = false;
  Object? _error;
  int _generation = 0; // ignore answers of an older search

  @override
  void initState() {
    super.initState();
    _categoryId = widget.category?.id;
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 500) _search(more: true);
    });
    Api.categories().then((c) {
      if (mounted) setState(() => _categories = c);
    }).catchError((_) {});
    _search();
  }

  @override
  void dispose() {
    _query.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _search({bool more = false}) async {
    if (more && (_loading || !_hasMore)) return;
    final generation = more ? _generation : ++_generation;
    setState(() {
      _loading = true;
      if (!more) _error = null;
    });
    try {
      final page = await Api.products(q: _query.text, categoryId: _categoryId, type: _type, page: more ? _page + 1 : 1);
      if (!mounted || generation != _generation) return;
      setState(() {
        if (!more) _items.clear();
        _page = more ? _page + 1 : 1;
        _items.addAll(page.items);
        _total = page.total;
        _hasMore = page.hasMore;
      });
    } catch (e) {
      if (mounted && generation == _generation && !more) setState(() => _error = e);
    } finally {
      if (mounted && generation == _generation) setState(() => _loading = false);
    }
  }

  void _setType(String? type) {
    setState(() => _type = type);
    _search();
  }

  Widget _chip(String label, bool selected, VoidCallback onTap) => Padding(
        padding: const EdgeInsets.only(right: 6),
        child: ChoiceChip(label: Text(label), selected: selected, onSelected: (_) => onTap()),
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: TextField(
          key: const ValueKey('search-input'),
          controller: _query,
          autofocus: widget.category == null,
          textInputAction: TextInputAction.search,
          onSubmitted: (_) => _search(),
          style: const TextStyle(fontSize: 15),
          decoration: InputDecoration(
            hintText: 'Bạn cần tìm gì?',
            isDense: true,
            border: OutlineInputBorder(borderRadius: BorderRadius.circular(6), borderSide: BorderSide.none),
            suffixIcon: IconButton(icon: const Icon(Icons.search), onPressed: _search),
          ),
        ),
        actions: const [SizedBox(width: 12)],
      ),
      body: Column(children: [
        Container(
          color: Colors.white,
          height: 48,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
            children: [
              _chip('Tất cả', _type == null, () => _setType(null)),
              _chip('Mua bán', _type == 'sale', () => _setType('sale')),
              _chip('Đấu giá', _type == 'auction', () => _setType('auction')),
              _chip('Trao đổi', _type == 'exchange', () => _setType('exchange')),
              const VerticalDivider(),
              for (final c in _categories)
                _chip(c.name, _categoryId == c.id, () {
                  setState(() => _categoryId = _categoryId == c.id ? null : c.id);
                  _search();
                }),
            ],
          ),
        ),
        Expanded(
          child: _error != null
              ? ErrorState(_error!, onRetry: _search)
              : _items.isEmpty && !_loading
                  ? const EmptyState(icon: Icons.search_off, text: 'Không có sản phẩm phù hợp. Thử từ khóa khác hoặc bỏ bớt bộ lọc.')
                  : CustomScrollView(controller: _scroll, slivers: [
                      SliverToBoxAdapter(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
                          child: Text(_loading && _items.isEmpty ? 'Đang tìm…' : '$_total sản phẩm',
                              style: const TextStyle(color: Colors.black54)),
                        ),
                      ),
                      SliverPadding(
                        padding: const EdgeInsets.symmetric(horizontal: 8),
                        sliver: SliverGrid(
                          gridDelegate: productGridDelegate,
                          delegate: SliverChildBuilderDelegate((context, i) => ProductCard(_items[i]), childCount: _items.length),
                        ),
                      ),
                      SliverToBoxAdapter(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Center(
                            child: _loading ? const CircularProgressIndicator(strokeWidth: 2) : const SizedBox.shrink(),
                          ),
                        ),
                      ),
                    ]),
        ),
      ]),
    );
  }
}
