<?php

namespace App\Controllers;

use App\Models\AccessControl;
use App\Models\CampusLocation;
use App\Models\Product;
use App\Services\Matching\CampusGeo;
use Core\ApiController;

/**
 * Giao dịch theo bán kính & điểm hẹn an toàn.
 *
 *   GET  /api/marketplace/meeting-points                      public list of safe meeting points
 *   GET  /api/marketplace/nearby?radiusKm=1|2|5[&lat&lng]     listings whose seller lives within the radius
 *   POST /api/marketplace/meeting-suggestions {productId[,lat,lng]}   fair, safe points for buyer + seller
 *   GET  /api/admin/campus/locations                           buildings + all points (building.manage)
 *   POST /api/admin/campus/meeting-points, PUT .../{id}         create / edit a point
 *   PUT  /api/admin/campus/buildings/{id}/location              set a building's coordinates
 *
 * Positions: a seller is located by the dorm building of their active bed allocation; a buyer
 * by their own building, or by the device position they choose to send (used for this request
 * only, never stored). Responses carry building names and rounded distances, never coordinates
 * of people: the map of "Gần tôi" shows dorm buildings (with how many listings each holds) and
 * meeting points, which are public campus places, to signed-in users only.
 */
class CampusLocationApiController extends ApiController
{
    private const KINDS = ['library', 'canteen', 'gate', 'hall', 'other'];

    public function meetingPoints(): void
    {
        $now = self::localTime();
        $this->success(array_map(fn (array $p): array => $this->pointDto($p, $now), (new CampusLocation())->meetingPoints()));
    }

    public function nearby(): void
    {
        $user = $this->requireApiAuth();
        $radius = (int)($_GET['radiusKm'] ?? 2);
        if (!in_array($radius, CampusGeo::RADII, true)) {
            $this->validationError('Bán kính chỉ nhận 1, 2 hoặc 5 km.');
        }
        $locations = new CampusLocation();
        $origin = $this->origin($_GET, $locations, (int)$user['id']);

        $items = array_map(fn (array $r): array => $r + ['lat' => (float)$r['lat'], 'lng' => (float)$r['lng']],
            array_values(array_filter($locations->listingsWithSellerLocation(), fn (array $r) => (int)$r['user_id'] !== (int)$user['id'])));
        $found = CampusGeo::within($origin['lat'], $origin['lng'], $items, $radius);
        $now = self::localTime();
        $from = ['lat' => $origin['lat'], 'lng' => $origin['lng']];
        $points = $locations->meetingPoints();
        $this->success([
            // The map is centred on the origin: the user's own building, or the device position
            // they just sent (echoed back to them only, rounded to ~10 m).
            'origin' => ['source' => $origin['source'], 'label' => $origin['label'],
                'lat' => round($origin['lat'], 4), 'lng' => round($origin['lng'], 4)],
            'radiusKm' => $radius,
            'buildings' => CampusGeo::buildingMarkers($found),
            'items' => array_map(fn (array $r): array => [
                'id' => (int)$r['id'], 'title' => (string)$r['title'], 'type' => (string)$r['type'],
                'price' => $r['price'] === null ? null : (int)$r['price'], 'condition' => (string)$r['condition'],
                'categoryName' => (string)($r['category_name'] ?? ''), 'sellerId' => (int)$r['user_id'],
                'sellerName' => (string)$r['seller_name'], 'sellerVerified' => (bool)$r['seller_verified'],
                'imageUrl' => !empty($r['image']) ? '/products/image?id=' . (int)$r['id'] : null,
                'createdAt' => $r['created_at'], 'buildingId' => (int)$r['building_id'], 'buildingName' => (string)$r['building_name'],
                'distanceKm' => $r['displayKm'], 'walkMinutes' => CampusGeo::walkMinutes($r['distanceKm']),
            ], $found),
            'meetingPoints' => CampusGeo::suggest($from, null, $points, $now),
            // Every active point inside the radius, for the map (best first, closed ones last).
            'mapPoints' => array_values(array_filter(
                CampusGeo::suggest($from, null, $points, $now, count($points)),
                fn (array $p): bool => $p['buyerKm'] <= $radius
            )),
        ]);
    }

    public function suggestions(): void
    {
        $user = $this->requireApiAuth();
        $this->requireCsrf();
        $data = $this->requestData();
        $productId = filter_var($data['productId'] ?? null, FILTER_VALIDATE_INT);
        $product = $productId ? (new Product())->findById((int)$productId) : null;
        if (!$product || $product['status'] !== 'active') {
            $this->notFound('Không tìm thấy tin đăng đang bán.');
        }
        $locations = new CampusLocation();
        $buyer = $this->origin($data, $locations, (int)$user['id'], false);
        $seller = (int)$product['user_id'] === (int)$user['id'] ? null : $locations->userLocation((int)$product['user_id']);
        if ($buyer === null && $seller === null) {
            $this->error('NO_LOCATION', 'Chưa xác định được vị trí của bạn và người bán. Bật "vị trí hiện tại" để được gợi ý.', 409);
        }
        $a = $buyer ?? $seller;
        $b = $buyer !== null ? $seller : null;
        $suggestions = CampusGeo::suggest(['lat' => $a['lat'], 'lng' => $a['lng']], $b === null ? null : ['lat' => $b['lat'], 'lng' => $b['lng']],
            $locations->meetingPoints(), self::localTime());
        if ($buyer === null) {
            // Only the seller's side is known: present its distances as the seller's.
            $suggestions = array_map(fn (array $s): array => array_merge($s, [
                'sellerKm' => $s['buyerKm'], 'sellerWalkMin' => $s['buyerWalkMin'], 'buyerKm' => null, 'buyerWalkMin' => null,
            ]), $suggestions);
        }
        $this->success([
            'buyerLabel' => $buyer['label'] ?? null,
            'sellerLabel' => $seller['label'] ?? null,
            'suggestions' => $suggestions,
        ]);
    }

    public function adminLocations(): void
    {
        $this->requireManager();
        $locations = new CampusLocation();
        $now = self::localTime();
        $this->success([
            'buildings' => $locations->buildings(),
            'meetingPoints' => array_map(fn (array $p): array => $this->pointDto($p, $now) + ['lat' => $p['lat'], 'lng' => $p['lng'], 'active' => $p['active']],
                $locations->meetingPoints(false)),
        ]);
    }

    public function saveMeetingPoint(): void
    {
        $this->requireManager();
        $this->requireCsrf();
        $id = (int)($_GET['id'] ?? 0);
        $locations = new CampusLocation();
        if ($id && !$locations->meetingPointExists($id)) {
            $this->notFound('Không tìm thấy điểm hẹn.');
        }
        $d = $this->requestData();
        $name = trim((string)($d['name'] ?? ''));
        $kind = (string)($d['kind'] ?? 'other');
        $open = $this->time($d['openTime'] ?? null);
        $close = $this->time($d['closeTime'] ?? null);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $this->validationError('Tên điểm hẹn từ 3 đến 120 ký tự.');
        }
        if (!in_array($kind, self::KINDS, true)) {
            $this->validationError('Loại điểm hẹn không hợp lệ.');
        }
        if (!CampusGeo::validCoordinate($d['lat'] ?? null, $d['lng'] ?? null)) {
            $this->validationError('Tọa độ không hợp lệ.');
        }
        if (($open === null) !== ($close === null) || $open === false || $close === false) {
            $this->validationError('Giờ mở/đóng cửa phải dạng HH:MM và nhập đủ cả hai (để trống cả hai nếu mở cả ngày).');
        }
        $saved = $locations->saveMeetingPoint($id ?: null, [
            'name' => $name, 'kind' => $kind, 'lat' => (float)$d['lat'], 'lng' => (float)$d['lng'],
            'openTime' => $open, 'closeTime' => $close,
            'hasCamera' => !empty($d['hasCamera']), 'hasGuard' => !empty($d['hasGuard']),
            'note' => mb_substr(trim((string)($d['note'] ?? '')), 0, 255) ?: null,
            'active' => !array_key_exists('active', $d) || !empty($d['active']),
        ]);
        if ($id) {
            $this->success(['id' => $saved], 'Đã cập nhật điểm hẹn.');
        }
        $this->created(['id' => $saved], 'Đã thêm điểm hẹn.');
    }

    public function setBuildingLocation(): void
    {
        $this->requireManager();
        $this->requireCsrf();
        $id = (int)($_GET['id'] ?? 0);
        $d = $this->requestData();
        $clear = ($d['lat'] ?? null) === null && ($d['lng'] ?? null) === null;
        if (!$clear && !CampusGeo::validCoordinate($d['lat'] ?? null, $d['lng'] ?? null)) {
            $this->validationError('Tọa độ không hợp lệ.');
        }
        if (!$id || !(new CampusLocation())->setBuildingLocation($id, $clear ? null : (float)$d['lat'], $clear ? null : (float)$d['lng'])) {
            $this->notFound('Không tìm thấy tòa nhà.');
        }
        $this->success(['id' => $id], 'Đã cập nhật tọa độ tòa nhà.');
    }

    /**
     * Device position when both lat & lng are sent and valid, else the user's dorm building.
     * @return array{lat:float, lng:float, label:string, source:string}|null
     */
    private function origin(array $input, CampusLocation $locations, int $userId, bool $required = true): ?array
    {
        $lat = $input['lat'] ?? null;
        $lng = $input['lng'] ?? null;
        if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
            if (!CampusGeo::validCoordinate($lat, $lng)) {
                $this->validationError('Vị trí hiện tại không hợp lệ.');
            }
            return ['lat' => (float)$lat, 'lng' => (float)$lng, 'label' => 'Vị trí hiện tại', 'source' => 'device'];
        }
        $home = $locations->userLocation($userId);
        if ($home !== null) {
            return $home + ['source' => 'building'];
        }
        if ($required) {
            $this->error('NO_LOCATION', 'Bạn chưa có chỗ ở KTX đã xác nhận. Bật "vị trí hiện tại" để tìm đồ quanh bạn.', 409);
        }
        return null;
    }

    /** Opening hours are campus-local; the app does not set a default timezone. */
    private static function localTime(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))->format('H:i');
    }

    private function pointDto(array $p, string $now): array
    {
        return [
            'id' => $p['id'], 'name' => $p['name'], 'kind' => $p['kind'], 'note' => $p['note'],
            'hasCamera' => $p['hasCamera'], 'hasGuard' => $p['hasGuard'],
            'openTime' => $p['openTime'] === null ? null : substr((string)$p['openTime'], 0, 5),
            'closeTime' => $p['closeTime'] === null ? null : substr((string)$p['closeTime'], 0, 5),
            'openNow' => CampusGeo::isOpen($p['openTime'], $p['closeTime'], $now),
        ];
    }

    /** @return string|null|false null = empty, false = invalid */
    private function time(mixed $value): string|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value . ':00' : false;
    }

    private function requireManager(): array
    {
        $user = $this->requireApiAuth();
        if (!(new AccessControl())->hasPermission((int)$user['id'], 'building.manage')) {
            $this->forbidden();
        }
        return $user;
    }
}
