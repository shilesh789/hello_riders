<?php
declare(strict_types=1);

const OFFLINE_AFTER_SECONDS = 15;
const MOVING_KMH = 2;

final class RideError extends RuntimeException
{
}

function distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
    return 12742 * asin(min(1, sqrt($a)));
}

function active_membership(int $userId): ?array
{
    return db()->execute_query(
        'SELECT m.*, r.name AS ride_name, r.code, r.leader_id,
                TIMESTAMPDIFF(SECOND, r.started_at, NOW()) AS elapsed
         FROM ride_members m
         JOIN rides r ON r.id = m.ride_id
         WHERE m.user_id = ? AND m.left_at IS NULL AND r.ended_at IS NULL',
        [$userId]
    )->fetch_assoc();
}

function require_membership(int $userId): array
{
    return active_membership($userId) ?? throw new RideError('You are not in a ride.');
}

function enter_ride(int $userId, callable $findRide): void
{
    db()->begin_transaction();
    try {
        db()->execute_query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId])->fetch_assoc();
        if (active_membership($userId)) {
            throw new RideError('You are already in a ride.');
        }
        db()->execute_query(
            'INSERT INTO ride_members (ride_id, user_id) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE left_at = NULL, paused = 0, sos_at = NULL, located_at = NULL,
                lat = NULL, lng = NULL, anchor_lat = NULL, anchor_lng = NULL, speed_kmh = 0',
            [$findRide(), $userId]
        );
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function create_ride(int $userId, string $name): void
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 60) {
        throw new RideError('Enter a ride name of up to 60 characters.');
    }
    enter_ride($userId, function () use ($userId, $name): int {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (db()->execute_query('SELECT id FROM rides WHERE code = ?', [$code])->fetch_assoc());
        db()->execute_query(
            'INSERT INTO rides (name, code, leader_id) VALUES (?, ?, ?)',
            [$name, $code, $userId]
        );
        return (int) db()->insert_id;
    });
}

function join_ride(int $userId, string $code): void
{
    enter_ride($userId, function () use ($code): int {
        $ride = db()->execute_query(
            'SELECT id FROM rides WHERE code = ? AND ended_at IS NULL',
            [strtoupper(trim($code))]
        )->fetch_assoc();
        return $ride ? (int) $ride['id'] : throw new RideError('No active ride has that code.');
    });
}

function leave_ride(int $userId): void
{
    $member = require_membership($userId);
    if ((int) $member['leader_id'] === $userId) {
        db()->execute_query('UPDATE rides SET ended_at = NOW() WHERE id = ?', [$member['ride_id']]);
        return;
    }
    db()->execute_query(
        'UPDATE ride_members SET left_at = NOW() WHERE ride_id = ? AND user_id = ?',
        [$member['ride_id'], $userId]
    );
}

function update_location(int $userId, array $input): void
{
    $member = require_membership($userId);
    if ($member['paused']) {
        return;
    }
    foreach (['lat' => [-90, 90], 'lng' => [-180, 180], 'speed' => [0, 400], 'accuracy' => [0, 1e7]] as $key => [$min, $max]) {
        $value = $input[$key] ?? null;
        if ((!is_int($value) && !is_float($value)) || $value < $min || $value > $max) {
            throw new RideError("Invalid $key.");
        }
    }
    $lat = (float) $input['lat'];
    $lng = (float) $input['lng'];
    $anchorLat = $member['anchor_lat'];
    $anchorLng = $member['anchor_lng'];
    $added = 0.0;
    if ($anchorLat === null) {
        [$anchorLat, $anchorLng] = [$lat, $lng];
    } else {
        $moved = distance_km((float) $anchorLat, (float) $anchorLng, $lat, $lng);
        if ($moved * 1000 >= max(10, min($input['accuracy'], 100))) {
            $added = $moved;
            [$anchorLat, $anchorLng] = [$lat, $lng];
        }
    }
    db()->execute_query(
        'UPDATE ride_members
         SET lat = ?, lng = ?, anchor_lat = ?, anchor_lng = ?, speed_kmh = ?,
             max_speed_kmh = GREATEST(max_speed_kmh, ?), distance_km = distance_km + ?, located_at = NOW()
         WHERE ride_id = ? AND user_id = ? AND paused = 0',
        [$lat, $lng, $anchorLat, $anchorLng, $input['speed'], $input['speed'], $added, $member['ride_id'], $userId]
    );
}

function set_paused(int $userId, bool $paused): void
{
    $member = require_membership($userId);
    db()->execute_query(
        'UPDATE ride_members
         SET paused = ?, lat = NULL, lng = NULL, anchor_lat = NULL, anchor_lng = NULL,
             speed_kmh = 0, located_at = NULL
         WHERE ride_id = ? AND user_id = ?',
        [(int) $paused, $member['ride_id'], $userId]
    );
}

function set_sos(int $userId, bool $active): void
{
    $member = require_membership($userId);
    if ($active && $member['paused']) {
        set_paused($userId, false);
    }
    db()->execute_query(
        'UPDATE ride_members SET sos_at = IF(?, NOW(), NULL) WHERE ride_id = ? AND user_id = ?',
        [(int) $active, $member['ride_id'], $userId]
    );
}

function member_status(array $member): string
{
    return match (true) {
        (bool) $member['paused'] => 'paused',
        $member['located_at'] === null => 'waiting',
        $member['age'] > OFFLINE_AFTER_SECONDS => 'offline',
        $member['speed_kmh'] < MOVING_KMH => 'stopped',
        default => 'moving',
    };
}

function ride_state(int $userId): array
{
    $ride = active_membership($userId);
    if (!$ride) {
        return ['ride' => null, 'members' => []];
    }
    $rows = db()->execute_query(
        'SELECT m.*, u.name, TIMESTAMPDIFF(SECOND, m.located_at, NOW()) AS age
         FROM ride_members m
         JOIN users u ON u.id = m.user_id
         WHERE m.ride_id = ? AND m.left_at IS NULL
         ORDER BY m.user_id = ? DESC, m.joined_at, m.user_id',
        [$ride['ride_id'], $userId]
    )->fetch_all(MYSQLI_ASSOC);

    return [
        'ride' => [
            'name' => $ride['ride_name'],
            'code' => $ride['code'],
            'isLeader' => (int) $ride['leader_id'] === $userId,
            'elapsed' => (int) $ride['elapsed'],
        ],
        'members' => array_map(fn (array $m): array => [
            'id' => (int) $m['user_id'],
            'name' => $m['name'],
            'isMe' => (int) $m['user_id'] === $userId,
            'isLeader' => (int) $m['user_id'] === (int) $ride['leader_id'],
            'lat' => $m['lat'] === null ? null : (float) $m['lat'],
            'lng' => $m['lng'] === null ? null : (float) $m['lng'],
            'speed' => (float) $m['speed_kmh'],
            'maxSpeed' => (float) $m['max_speed_kmh'],
            'distance' => (float) $m['distance_km'],
            'status' => member_status($m),
            'sos' => $m['sos_at'] !== null,
        ], $rows),
    ];
}
