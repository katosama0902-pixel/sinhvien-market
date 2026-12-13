<?php

namespace App\Models;

use Core\Model;

/**
 * Locations for radius search and meeting points. A person's location is the dorm
 * building of their active bed allocation (verified by the dorm office), never a
 * position they type in.
 */
class CampusLocation extends Model
{
    private const ACTIVE_BUILDING = "SELECT f.building_id FROM residence_bed_allocations a
             JOIN residence_beds bd ON bd.id = a.bed_id
             JOIN residence_rooms r ON r.id = bd.room_id
             JOIN residence_floors f ON f.id = r.floor_id
             WHERE a.user_id = %s AND a.status = 'active' AND CURDATE() BETWEEN a.start_date AND a.end_date
             ORDER BY a.start_date DESC LIMIT 1";

    /** @return array{lat:float, lng:float, label:string}|null */
    public function userLocation(int $userId): ?array
    {
        $row = $this->queryOne(
            'SELECT b.name, b.latitude, b.longitude FROM residence_buildings b WHERE b.id = (' . sprintf(self::ACTIVE_BUILDING, '?') . ')',
            [$userId]
        );
        if ($row === null || $row['latitude'] === null || $row['longitude'] === null) {
            return null;
        }
        return ['lat' => (float)$row['latitude'], 'lng' => (float)$row['longitude'], 'label' => (string)$row['name']];
    }

    /**
     * Active listings whose seller currently lives in a building with coordinates.
     * @return list<array<string,mixed>>
     */
    public function listingsWithSellerLocation(): array
    {
        return $this->query(
            "SELECT p.id, p.title, p.type, p.price, p.condition, p.image, p.created_at, p.user_id,
                    c.name AS category_name, u.name AS seller_name, u.is_student_verified AS seller_verified,
                    b.id AS building_id, b.name AS building_name, b.latitude AS lat, b.longitude AS lng
             FROM products p
             JOIN users u ON u.id = p.user_id
             LEFT JOIN categories c ON c.id = p.category_id
             JOIN residence_buildings b ON b.id = (" . sprintf(self::ACTIVE_BUILDING, 'p.user_id') . ")
             WHERE p.status = 'active' AND b.latitude IS NOT NULL AND b.longitude IS NOT NULL"
        );
    }

    /** @return list<array{id:int, name:string, kind:string, lat:float, lng:float, openTime:?string, closeTime:?string, hasCamera:bool, hasGuard:bool, note:?string, active:bool}> */
    public function meetingPoints(bool $activeOnly = true): array
    {
        $rows = $this->query(
            'SELECT * FROM campus_meeting_points' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name'
        );
        return array_map(fn (array $r): array => [
            'id' => (int)$r['id'], 'name' => (string)$r['name'], 'kind' => (string)$r['kind'],
            'lat' => (float)$r['latitude'], 'lng' => (float)$r['longitude'],
            'openTime' => $r['open_time'], 'closeTime' => $r['close_time'],
            'hasCamera' => (bool)$r['has_camera'], 'hasGuard' => (bool)$r['has_guard'],
            'note' => $r['note'], 'active' => (bool)$r['active'],
        ], $rows);
    }

    public function saveMeetingPoint(?int $id, array $p): int
    {
        $values = [$p['name'], $p['kind'], $p['lat'], $p['lng'], $p['openTime'], $p['closeTime'],
            (int)$p['hasCamera'], (int)$p['hasGuard'], $p['note'], (int)$p['active']];
        if ($id) {
            $this->execute(
                'UPDATE campus_meeting_points SET name = ?, kind = ?, latitude = ?, longitude = ?, open_time = ?, close_time = ?,
                        has_camera = ?, has_guard = ?, note = ?, active = ? WHERE id = ?',
                [...$values, $id]
            );
            return $id;
        }
        return $this->insert(
            'INSERT INTO campus_meeting_points (name, kind, latitude, longitude, open_time, close_time, has_camera, has_guard, note, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            $values
        );
    }

    public function meetingPointExists(int $id): bool
    {
        return $this->queryOne('SELECT id FROM campus_meeting_points WHERE id = ?', [$id]) !== null;
    }

    /** @return list<array{id:int, code:string, name:string, lat:?float, lng:?float}> */
    public function buildings(): array
    {
        return array_map(fn (array $r): array => [
            'id' => (int)$r['id'], 'code' => (string)$r['code'], 'name' => (string)$r['name'],
            'lat' => $r['latitude'] === null ? null : (float)$r['latitude'],
            'lng' => $r['longitude'] === null ? null : (float)$r['longitude'],
        ], $this->query("SELECT id, code, name, latitude, longitude FROM residence_buildings WHERE status = 'active' ORDER BY code"));
    }

    public function setBuildingLocation(int $buildingId, ?float $lat, ?float $lng): bool
    {
        return $this->execute('UPDATE residence_buildings SET latitude = ?, longitude = ? WHERE id = ?', [$lat, $lng, $buildingId]) >= 0
            && $this->queryOne('SELECT id FROM residence_buildings WHERE id = ?', [$buildingId]) !== null;
    }
}
