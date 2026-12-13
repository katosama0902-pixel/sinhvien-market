import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../api/services.dart';
import '../state/session.dart';
import '../ui/format.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';

/// "Gần tôi" trên bản đồ OpenStreetMap (same `/api/marketplace/nearby` as the web map):
/// - sellers are shown per KTX building only, never their own position;
/// - public meeting points with walking directions;
/// - long-press the map to search around another spot (the app sends that spot only
///   for this search; it is not stored).
class NearbyScreen extends StatefulWidget {
  const NearbyScreen({super.key});

  @override
  State<NearbyScreen> createState() => _NearbyScreenState();
}

class _NearbyScreenState extends State<NearbyScreen> {
  static const _radii = [1, 2, 5];
  static const _osmTiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

  final _map = MapController();
  NearbyResult? _result;
  Object? _error;
  bool _loading = false;
  bool _mapReady = false;
  int _radius = 1;
  LatLng? _pickedOrigin;
  int? _buildingId;

  @override
  void initState() {
    super.initState();
    Session.instance.addListener(_onSession);
    if (Session.instance.signedIn) _load();
  }

  @override
  void dispose() {
    Session.instance.removeListener(_onSession);
    super.dispose();
  }

  void _onSession() {
    if (!mounted) return;
    if (Session.instance.signedIn && _result == null) {
      _load();
    } else {
      setState(() {});
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final r = await Api.nearby(_radius, lat: _pickedOrigin?.latitude, lng: _pickedOrigin?.longitude);
      if (!mounted) return;
      setState(() {
        _result = r;
        if (!r.buildings.any((b) => b.id == _buildingId)) _buildingId = null;
      });
      _fit();
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Frame the origin and every marker (or the radius when nothing is around).
  void _fit() {
    final r = _result;
    if (r == null || !_mapReady) return;
    final origin = LatLng(r.originLat, r.originLng);
    final points = <LatLng>[
      origin,
      ...r.buildings.map((b) => LatLng(b.lat, b.lng)),
      ...r.mapPoints.map((p) => LatLng(p.lat, p.lng)),
    ];
    if (points.length == 1) {
      const distance = Distance();
      points
        ..add(distance.offset(origin, r.radiusKm * 1000.0, 0))
        ..add(distance.offset(origin, r.radiusKm * 1000.0, 180));
    }
    _map.fitCamera(CameraFit.bounds(
      bounds: LatLngBounds.fromPoints(points),
      padding: const EdgeInsets.all(48),
      maxZoom: 17,
    ));
  }

  void _showBuilding(NearbyBuilding b) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(b.name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text('${b.itemCount} món đang bán · ${km(b.distanceKm)} · ~${b.walkMinutes} phút đi bộ',
              style: const TextStyle(color: Colors.black54)),
          const SizedBox(height: 4),
          const Text('Người bán chỉ hiện theo tòa, không hiện vị trí cá nhân.', style: TextStyle(fontSize: 12, color: Colors.black45)),
          const SizedBox(height: 16),
          FilledButton.icon(
            key: ValueKey('nearby-building-${b.id}-filter'),
            onPressed: () {
              Navigator.of(sheetContext).pop();
              setState(() => _buildingId = b.id);
            },
            icon: const Icon(Icons.filter_alt_outlined),
            label: Text('Xem ${b.itemCount} món ở đây'),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: () => openExternal(context, walkingDirections(b.lat, b.lng)),
            icon: const Icon(Icons.directions_walk),
            label: const Text('Chỉ đường đi bộ'),
          ),
        ]),
      ),
    );
  }

  void _showPoint(MeetingPoint p) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (_) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(p.name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          const SizedBox(height: 6),
          Wrap(spacing: 6, runSpacing: 6, children: [
            Chip(
              label: Text(p.openNow ? 'Đang mở · ${p.openHours}' : 'Đang đóng · ${p.openHours}'),
              backgroundColor: p.openNow ? const Color(0xFFDCFCE7) : const Color(0xFFF1F5F9),
            ),
            if (p.hasCamera) const Chip(avatar: Icon(Icons.videocam_outlined, size: 16), label: Text('Có camera')),
            if (p.hasGuard) const Chip(avatar: Icon(Icons.security, size: 16), label: Text('Có bảo vệ')),
            if (p.buyerKm != null) Chip(label: Text('Cách bạn ${km(p.buyerKm!)}')),
          ]),
          if (p.note != null && p.note!.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(p.note!, style: const TextStyle(color: Colors.black54)),
          ],
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: () => openExternal(context, walkingDirections(p.lat, p.lng)),
            icon: const Icon(Icons.directions_walk),
            label: const Text('Chỉ đường đi bộ'),
          ),
        ]),
      ),
    );
  }

  // The user's position is drawn first, so a building marker at the same spot stays readable.
  List<Marker> _markers(NearbyResult r) => [
        Marker(
          point: LatLng(r.originLat, r.originLng),
          width: 22,
          height: 22,
          child: Container(
            decoration: BoxDecoration(
              color: Brand.primary,
              shape: BoxShape.circle,
              border: Border.all(color: Colors.white, width: 3),
              boxShadow: const [BoxShadow(color: Colors.black38, blurRadius: 4)],
            ),
          ),
        ),
        for (final p in r.mapPoints)
          Marker(
            point: LatLng(p.lat, p.lng),
            width: 34,
            height: 34,
            child: GestureDetector(
              key: ValueKey('map-point-${p.id}'),
              onTap: () => _showPoint(p),
              child: Container(
                decoration: BoxDecoration(
                  color: p.openNow ? Brand.safe : Colors.grey,
                  shape: BoxShape.circle,
                  border: Border.all(color: Colors.white, width: 2),
                  boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 3)],
                ),
                child: const Icon(Icons.handshake_outlined, color: Colors.white, size: 18),
              ),
            ),
          ),
        for (final b in r.buildings)
          Marker(
            point: LatLng(b.lat, b.lng),
            width: 46,
            height: 46,
            child: GestureDetector(
              key: ValueKey('map-building-${b.id}'),
              onTap: () => _showBuilding(b),
              child: Container(
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: b.id == _buildingId ? Brand.buy : Brand.building,
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: Colors.white, width: 2),
                  boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 3)],
                ),
                child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                  const Icon(Icons.apartment, color: Colors.white, size: 16),
                  Text('${b.itemCount}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 12)),
                ]),
              ),
            ),
          ),
      ];

  @override
  Widget build(BuildContext context) {
    if (!Session.instance.signedIn) {
      return Scaffold(
        appBar: AppBar(title: const Text('Gần tôi')),
        body: const LoginRequired(text: 'Đăng nhập để xem đồ đang bán quanh tòa KTX của bạn.'),
      );
    }
    final r = _result;
    final items = r == null ? const <NearbyItem>[] : r.items.where((i) => _buildingId == null || i.buildingId == _buildingId).toList();
    final selected = r?.buildings.where((b) => b.id == _buildingId).firstOrNull;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Gần tôi'),
        actions: [
          if (_pickedOrigin != null)
            TextButton.icon(
              style: TextButton.styleFrom(foregroundColor: Colors.white),
              onPressed: () {
                setState(() => _pickedOrigin = null);
                _load();
              },
              icon: const Icon(Icons.home_work_outlined),
              label: const Text('Về tòa của tôi'),
            ),
        ],
      ),
      body: Column(children: [
        Container(
          color: Colors.white,
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          child: Row(children: [
            Expanded(
              child: Text(
                r == null ? 'Đang xác định vị trí…' : 'Quanh: ${r.originLabel}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
            ),
            SegmentedButton<int>(
              showSelectedIcon: false,
              style: const ButtonStyle(visualDensity: VisualDensity.compact),
              segments: [for (final k in _radii) ButtonSegment(value: k, label: Text('$k km'))],
              selected: {_radius},
              onSelectionChanged: (s) {
                setState(() => _radius = s.first);
                _load();
              },
            ),
          ]),
        ),
        SizedBox(
          height: 300,
          child: Stack(children: [
            FlutterMap(
              mapController: _map,
              options: MapOptions(
                initialCenter: const LatLng(10.8700, 106.8030), // ĐHQG-HCM area until the API answers
                initialZoom: 15,
                interactionOptions: const InteractionOptions(flags: InteractiveFlag.all & ~InteractiveFlag.rotate),
                onMapReady: () {
                  _mapReady = true;
                  _fit();
                },
                onLongPress: (_, point) {
                  setState(() => _pickedOrigin = point);
                  _load();
                },
              ),
              children: [
                TileLayer(urlTemplate: _osmTiles, userAgentPackageName: 'vn.sinhvienmarket.sinhvien_market'),
                if (r != null)
                  CircleLayer(circles: [
                    CircleMarker(
                      point: LatLng(r.originLat, r.originLng),
                      radius: r.radiusKm * 1000.0,
                      useRadiusInMeter: true,
                      color: Brand.primary.withValues(alpha: .06),
                      borderColor: Brand.primary.withValues(alpha: .5),
                      borderStrokeWidth: 1.5,
                    ),
                  ]),
                if (r != null) MarkerLayer(markers: _markers(r)),
              ],
            ),
            // OSM licence: the attribution must stay visible on the map.
            Positioned(
              right: 0,
              bottom: 0,
              child: GestureDetector(
                onTap: () => openExternal(context, Uri.parse('https://www.openstreetmap.org/copyright')),
                child: Container(
                  color: Colors.white70,
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  child: const Text('© OpenStreetMap contributors', style: TextStyle(fontSize: 10)),
                ),
              ),
            ),
            if (_loading) const Positioned(top: 8, right: 8, child: SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))),
          ]),
        ),
        Container(
          width: double.infinity,
          color: const Color(0xFFEEF2FF),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          child: const Text(
            'Ô tím: tòa KTX có đồ (số món) · Chấm xanh: điểm hẹn công cộng · Nhấn giữ bản đồ để tìm quanh chỗ khác.',
            style: TextStyle(fontSize: 11, color: Colors.black54),
          ),
        ),
        if (selected != null)
          Container(
            color: Colors.white,
            padding: const EdgeInsets.fromLTRB(12, 4, 4, 4),
            child: Row(children: [
              Expanded(child: Text('${selected.name}: ${items.length} món', style: const TextStyle(fontWeight: FontWeight.w600))),
              TextButton.icon(
                onPressed: () => setState(() => _buildingId = null),
                icon: const Icon(Icons.close, size: 16),
                label: Text('Xem tất cả ${r!.items.length} món'),
              ),
            ]),
          ),
        Expanded(
          child: _error != null
              ? ErrorState(_error!, onRetry: _load)
              : r == null
                  ? const Center(child: CircularProgressIndicator())
                  : items.isEmpty
                      ? EmptyState(
                          icon: Icons.location_off_outlined,
                          text: 'Không có món nào trong bán kính ${r.radiusKm} km.${r.radiusKm < 5 ? ' Thử tăng bán kính.' : ''}',
                        )
                      : ListView.separated(
                          padding: const EdgeInsets.only(top: 8, bottom: 16),
                          itemCount: items.length,
                          separatorBuilder: (_, _) => const SizedBox(height: 1),
                          itemBuilder: (context, i) => _NearbyTile(items[i]),
                        ),
        ),
      ]),
    );
  }
}

class _NearbyTile extends StatelessWidget {
  const _NearbyTile(this.item);

  final NearbyItem item;

  @override
  Widget build(BuildContext context) => Material(
        color: Colors.white,
        child: ListTile(
          key: ValueKey('nearby-item-${item.id}'),
          onTap: () => Navigator.of(context).pushNamed('/product/${item.id}'),
          leading: ClipRRect(borderRadius: BorderRadius.circular(6), child: SizedBox(width: 56, height: 56, child: NetImage(item.imageUrl))),
          title: Text(item.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14)),
          subtitle: Text('${item.buildingName} · ${km(item.distanceKm)} · ~${item.walkMinutes} phút đi bộ',
              style: const TextStyle(fontSize: 12)),
          trailing: Text(
            item.type == 'exchange' || item.price == null ? 'Trao đổi' : vnd(item.price),
            style: TextStyle(color: item.type == 'exchange' ? Brand.safe : Brand.price, fontWeight: FontWeight.w700),
          ),
        ),
      );
}
