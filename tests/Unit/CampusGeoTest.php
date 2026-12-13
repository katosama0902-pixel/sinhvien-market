<?php

namespace Tests\Unit;

use App\Services\Matching\CampusGeo;
use PHPUnit\Framework\TestCase;

final class CampusGeoTest extends TestCase
{
    private function point(int $id, float $lat, float $lng, array $extra = []): array
    {
        return $extra + ['id' => $id, 'name' => "P{$id}", 'kind' => 'other', 'lat' => $lat, 'lng' => $lng,
            'openTime' => null, 'closeTime' => null, 'hasCamera' => false, 'hasGuard' => false, 'note' => null];
    }

    public function test_haversine_matches_known_distance(): void
    {
        // 0.01° of latitude ≈ 1.112 km anywhere on Earth.
        self::assertEqualsWithDelta(1.112, CampusGeo::distanceKm(10.85, 106.78, 10.86, 106.78), 0.002);
        self::assertSame(0.0, CampusGeo::distanceKm(10.85, 106.78, 10.85, 106.78));
    }

    public function test_display_distance_is_rounded_and_never_zero(): void
    {
        self::assertSame(0.1, CampusGeo::displayKm(0.02));
        self::assertSame(1.3, CampusGeo::displayKm(1.26));
        self::assertSame(4, CampusGeo::walkMinutes(0.3));
    }

    public function test_within_filters_by_radius_and_sorts_nearest_first(): void
    {
        $items = [
            ['id' => 'far', 'lat' => 10.88, 'lng' => 106.78],   // ~3.3 km
            ['id' => 'near', 'lat' => 10.851, 'lng' => 106.78], // ~0.1 km
            ['id' => 'mid', 'lat' => 10.86, 'lng' => 106.78],   // ~1.1 km
        ];

        self::assertSame(['near'], array_column(CampusGeo::within(10.85, 106.78, $items, 1), 'id'));
        self::assertSame(['near', 'mid'], array_column(CampusGeo::within(10.85, 106.78, $items, 2), 'id'));
    }

    public function test_opening_hours_including_overnight_and_all_day(): void
    {
        self::assertTrue(CampusGeo::isOpen('07:00:00', '21:00:00', '12:30'));
        self::assertFalse(CampusGeo::isOpen('07:00:00', '21:00:00', '21:00'));
        self::assertTrue(CampusGeo::isOpen('22:00:00', '06:00:00', '23:30'));
        self::assertFalse(CampusGeo::isOpen('22:00:00', '06:00:00', '12:00'));
        self::assertTrue(CampusGeo::isOpen(null, null, '03:00'));
    }

    public function test_suggestion_is_fair_to_both_sides(): void
    {
        $buyer = ['lat' => 10.850, 'lng' => 106.780];
        $seller = ['lat' => 10.860, 'lng' => 106.780];
        $points = [
            $this->point(1, 10.8505, 106.780), // next to the buyer, ~1 km for the seller
            $this->point(2, 10.855, 106.780),  // halfway
        ];

        $best = CampusGeo::suggest($buyer, $seller, $points, '12:00')[0];

        self::assertSame(2, $best['id']);
        self::assertContains('khoảng cách cân bằng cho hai bên', $best['reasons']);
        self::assertSame(0.6, $best['buyerKm']);
        self::assertSame(0.6, $best['sellerKm']);
    }

    public function test_guarded_point_beats_slightly_closer_unguarded_one_and_closed_points_go_last(): void
    {
        $me = ['lat' => 10.850, 'lng' => 106.780];
        $points = [
            $this->point(1, 10.8505, 106.780),                                   // closest, no safety
            $this->point(2, 10.8515, 106.780, ['hasGuard' => true, 'hasCamera' => true]), // +0.11 km, guarded
            $this->point(3, 10.8501, 106.780, ['openTime' => '07:00:00', 'closeTime' => '21:00:00', 'hasGuard' => true]),
        ];

        $ids = array_column(CampusGeo::suggest($me, null, $points, '23:00'), 'id');

        self::assertSame([2, 1, 3], $ids, 'guarded first, closed one last even though nearest');
        self::assertFalse(CampusGeo::suggest($me, null, $points, '23:00')[2]['openNow']);
        self::assertNull(CampusGeo::suggest($me, null, $points, '23:00')[0]['sellerKm']);
    }

    public function test_suggestions_carry_the_public_position_of_the_meeting_point(): void
    {
        $best = CampusGeo::suggest(['lat' => 10.85, 'lng' => 106.78], null, [$this->point(7, 10.8512345678, 106.7801234567)], '12:00')[0];

        self::assertSame(10.851235, $best['lat']);
        self::assertSame(106.780123, $best['lng']);
    }

    public function test_building_markers_group_listings_and_never_carry_seller_data(): void
    {
        $row = fn (int $id, int $building, string $name, float $lat, float $km): array => [
            'id' => $id, 'user_id' => 100 + $id, 'seller_name' => "Người bán {$id}", 'building_id' => $building,
            'building_name' => $name, 'lat' => $lat, 'lng' => 106.78, 'distanceKm' => $km,
        ];
        $found = [$row(1, 2, 'Tòa B', 10.849, 0.31), $row(2, 1, 'Tòa A', 10.851, 0.0), $row(3, 2, 'Tòa B', 10.849, 0.31)];

        $markers = CampusGeo::buildingMarkers($found);

        self::assertSame(['Tòa A', 'Tòa B'], array_column($markers, 'name'), 'nearest building first');
        self::assertSame([1, 2], array_column($markers, 'itemCount'));
        self::assertSame(0.1, $markers[0]['distanceKm'], 'rounded, never 0');
        self::assertSame(['id', 'name', 'lat', 'lng', 'itemCount', 'distanceKm', 'walkMinutes'], array_keys($markers[1]));
        self::assertSame([], CampusGeo::buildingMarkers([]));
    }
}
