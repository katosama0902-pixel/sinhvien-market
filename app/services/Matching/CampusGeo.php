<?php

namespace App\Services\Matching;

/**
 * Distances on campus and safe meeting-point suggestions. Pure: no DB, no network.
 *
 * Sellers are located by the dorm building they verifiably live in (bed allocation),
 * buyers by their own building or, if they allow it, their device position. Distances
 * are shown rounded so exact positions are never revealed.
 */
final class CampusGeo
{
    public const EARTH_KM = 6371.0;
    /** Walking speed used for the "~N phút đi bộ" hint (≈ 4.8 km/h). */
    public const WALK_KM_PER_MIN = 0.08;
    public const RADII = [1, 2, 5];
    /** A point with a guard / camera is preferred as much as being this much closer. */
    public const GUARD_BONUS_KM = 0.15;
    public const CAMERA_BONUS_KM = 0.10;
    /** Penalty weight for a point much closer to one side than the other. */
    public const FAIRNESS_WEIGHT = 0.5;
    public const MAX_SUGGESTIONS = 3;

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * self::EARTH_KM * asin(min(1.0, sqrt($a)));
    }

    /** Rounded for display: 0.1 km steps, never below 0.1 (avoids pinpointing). */
    public static function displayKm(float $km): float
    {
        return max(0.1, round($km, 1));
    }

    public static function walkMinutes(float $km): int
    {
        return max(1, (int)ceil($km / self::WALK_KM_PER_MIN));
    }

    public static function validCoordinate(mixed $lat, mixed $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng)
            && (float)$lat >= -90 && (float)$lat <= 90 && (float)$lng >= -180 && (float)$lng <= 180;
    }

    /** null open/close = always open. Handles windows that cross midnight. */
    public static function isOpen(?string $open, ?string $close, string $nowTime): bool
    {
        if ($open === null || $close === null || $open === '' || $close === '') {
            return true;
        }
        $o = substr($open, 0, 5);
        $c = substr($close, 0, 5);
        $n = substr($nowTime, 0, 5);
        return $o <= $c ? ($n >= $o && $n < $c) : ($n >= $o || $n < $c);
    }

    /**
     * Items within the radius, nearest first, each with distanceKm (exact, for sorting) and
     * displayKm (rounded, for showing).
     * @param list<array{lat:float, lng:float}&array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    public static function within(float $lat, float $lng, array $items, float $radiusKm): array
    {
        $out = [];
        foreach ($items as $item) {
            $d = self::distanceKm($lat, $lng, (float)$item['lat'], (float)$item['lng']);
            if ($d <= $radiusKm) {
                $out[] = $item + ['distanceKm' => $d, 'displayKm' => self::displayKm($d)];
            }
        }
        usort($out, fn ($a, $b) => $a['distanceKm'] <=> $b['distanceKm']);
        return $out;
    }

    /**
     * Map markers for the listings found by within(): one per dorm building (a public place),
     * with how many listings it holds and its rounded distance. Sellers themselves are never
     * placed on the map.
     * @param list<array<string,mixed>> $found rows of within() carrying building_id, building_name, lat, lng
     * @return list<array{id:int, name:string, lat:float, lng:float, itemCount:int, distanceKm:float, walkMinutes:int}>
     */
    public static function buildingMarkers(array $found): array
    {
        $out = [];
        foreach ($found as $row) {
            $id = (int)$row['building_id'];
            if (!isset($out[$id])) {
                $out[$id] = [
                    'id' => $id, 'name' => (string)$row['building_name'],
                    'lat' => round((float)$row['lat'], 6), 'lng' => round((float)$row['lng'], 6),
                    'itemCount' => 0, 'distanceKm' => self::displayKm((float)$row['distanceKm']),
                    'walkMinutes' => self::walkMinutes((float)$row['distanceKm']),
                ];
            }
            $out[$id]['itemCount']++;
        }
        $out = array_values($out);
        usort($out, fn ($a, $b) => $a['distanceKm'] <=> $b['distanceKm']);
        return $out;
    }

    /**
     * Safe meeting points for two people (or one, when the other side has no location).
     * Score (lower is better) = farther side's distance + fairness penalty − safety bonus.
     * Closed points are kept last and marked, so a late-evening search still shows options.
     *
     * @param array{lat:float, lng:float} $a buyer
     * @param array{lat:float, lng:float}|null $b seller
     * @param list<array{id:int, name:string, kind:string, lat:float, lng:float, openTime:?string,
     *              closeTime:?string, hasCamera:bool, hasGuard:bool, note:?string}> $points
     * @return list<array<string,mixed>>
     */
    public static function suggest(array $a, ?array $b, array $points, string $nowTime, int $limit = self::MAX_SUGGESTIONS): array
    {
        $scored = [];
        foreach ($points as $p) {
            $da = self::distanceKm($a['lat'], $a['lng'], $p['lat'], $p['lng']);
            $db = $b === null ? null : self::distanceKm($b['lat'], $b['lng'], $p['lat'], $p['lng']);
            $score = $db === null ? $da : max($da, $db) + self::FAIRNESS_WEIGHT * abs($da - $db);
            $score -= ($p['hasGuard'] ? self::GUARD_BONUS_KM : 0) + ($p['hasCamera'] ? self::CAMERA_BONUS_KM : 0);
            $open = self::isOpen($p['openTime'] ?? null, $p['closeTime'] ?? null, $nowTime);
            $scored[] = ['point' => $p, 'da' => $da, 'db' => $db, 'score' => $score, 'open' => $open];
        }
        usort($scored, fn ($x, $y) => [$x['open'] ? 0 : 1, $x['score']] <=> [$y['open'] ? 0 : 1, $y['score']]);
        $out = [];
        foreach (array_slice($scored, 0, $limit) as $s) {
            $p = $s['point'];
            $reasons = [];
            if ($p['hasGuard']) {
                $reasons[] = 'có bảo vệ';
            }
            if ($p['hasCamera']) {
                $reasons[] = 'có camera';
            }
            if ($s['db'] !== null && abs($s['da'] - $s['db']) <= 0.2) {
                $reasons[] = 'khoảng cách cân bằng cho hai bên';
            }
            $out[] = [
                'id' => $p['id'], 'name' => $p['name'], 'kind' => $p['kind'], 'note' => $p['note'] ?? null,
                // Meeting points are public campus places: their position is shown on the map.
                'lat' => round((float)$p['lat'], 6), 'lng' => round((float)$p['lng'], 6),
                'hasCamera' => (bool)$p['hasCamera'], 'hasGuard' => (bool)$p['hasGuard'],
                'openNow' => $s['open'],
                'openHours' => ($p['openTime'] ?? null) && ($p['closeTime'] ?? null)
                    ? substr((string)$p['openTime'], 0, 5) . '–' . substr((string)$p['closeTime'], 0, 5) : 'Cả ngày',
                'buyerKm' => self::displayKm($s['da']), 'buyerWalkMin' => self::walkMinutes($s['da']),
                'sellerKm' => $s['db'] === null ? null : self::displayKm($s['db']),
                'sellerWalkMin' => $s['db'] === null ? null : self::walkMinutes($s['db']),
                'reasons' => $reasons,
            ];
        }
        return $out;
    }
}
