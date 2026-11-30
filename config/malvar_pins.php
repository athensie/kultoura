<?php
/*
 * Map pin fixes (Admin > Settings > Listing Addresses > Fix map pins).
 *
 * 1. Verified locations: places whose exact spot is mapped on OpenStreetMap (checked by name, inside
 *    Malvar). Each correction is applied once; if an admin moves that pin again later it is not undone.
 * 2. Directions links: on the public pages "Directions" for a destination uses its google_maps value
 *    ("lat,lng"), while the map marker uses latitude/longitude. Some links were empty or left at the map
 *    picker's default centre, so the link is set to the listing's pin.
 */
require_once __DIR__ . '/malvar_locations.php';

/** [key, table, id column, name column, name LIKE pattern, latitude, longitude, source] */
function kt_verified_pins(): array
{
    return [
        ['lima-park-hotel', 'destination', 'destination_id', 'destination_name', 'Lima Park Hotel%', 14.0132773, 121.1694543, 'OpenStreetMap: Lima Park Hotel, España Street, Santiago'],
        ['iglesia-ni-cristo', 'destination', 'destination_id', 'destination_name', 'Iglesia ni Cristo%', 14.0235652, 121.1620394, 'OpenStreetMap: Iglesia ni Cristo, President Jose P. Laurel Highway'],
        ['total-san-pioquinto', 'destination', 'destination_id', 'destination_name', 'Total Gas Station%', 14.0576443, 121.1541935, 'OpenStreetMap: Total fuel station, President Jose P. Laurel Highway, San Pioquinto'],
        ['progressive-bank', 'destination', 'destination_id', 'destination_name', 'Progressive Bank%', 14.0406285, 121.1596100, 'OpenStreetMap: Progressive Bank, President Jose P. Laurel Highway'],
        ['immaculate-conception', 'destination', 'destination_id', 'destination_name', 'Immaculate Conception Parish Church%', 14.0474585, 121.1581124, 'OpenStreetMap: Immaculate Conception Parish Church'],
        ['jollibee-malvar', 'restaurants', 'restaurant_id', 'restaurant_name', 'Jollibee%', 14.0085317, 121.1652422, 'OpenStreetMap: Jollibee, President Jose P. Laurel Highway, Santiago'],
    ];
}

function kt_pin_distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
    return 2 * 6371000 * asin(min(1, sqrt($a)));
}

/** "14.01,121.16" → [14.01, 121.16], or null. */
function kt_parse_pin(?string $value): ?array
{
    $parts = array_map('trim', explode(',', (string) $value));
    if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) return null;
    return [(float) $parts[0], (float) $parts[1]];
}

function kt_pin_fix_ensure_log(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS kt_pin_corrections_applied (
        correction_key VARCHAR(80) NOT NULL, table_name VARCHAR(40) NOT NULL, row_id INT NOT NULL,
        old_latitude DECIMAL(10,7) NULL, old_longitude DECIMAL(10,7) NULL, applied_at DATETIME NOT NULL,
        PRIMARY KEY (correction_key, table_name, row_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/**
 * What "Fix map pins" would change, without changing anything:
 * ['moves' => [[label, name, metres], ...], 'links' => [names...]]
 */
function kt_pin_fix_plan(mysqli $conn): array
{
    kt_pin_fix_ensure_log($conn);
    $plan = ['moves' => [], 'links' => []];
    foreach (kt_verified_pins() as [$key, $table, $idColumn, $nameColumn, $pattern, $lat, $lng, $source]) {
        $stmt = $conn->prepare("SELECT t.{$idColumn} id, t.{$nameColumn} name, t.latitude, t.longitude FROM `{$table}` t
            LEFT JOIN kt_pin_corrections_applied a ON a.correction_key = ? AND a.table_name = ? AND a.row_id = t.{$idColumn}
            WHERE t.status = 'active' AND t.{$nameColumn} LIKE ? AND a.row_id IS NULL");
        if (!$stmt) continue;
        $stmt->bind_param('sss', $key, $table, $pattern);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $off = is_numeric($row['latitude']) && (float) $row['latitude'] != 0.0
                ? kt_pin_distance_m((float) $row['latitude'], (float) $row['longitude'], $lat, $lng) : null;
            if ($off !== null && $off < 25) continue;   // already on the spot
            $plan['moves'][] = ['key' => $key, 'table' => $table, 'id_column' => $idColumn, 'id' => (int) $row['id'], 'name' => (string) $row['name'],
                'lat' => $lat, 'lng' => $lng, 'off_m' => $off === null ? null : (int) round($off), 'source' => $source];
        }
        $stmt->close();
    }
    $rows = $conn->query("SELECT destination_id id, destination_name name, google_maps, latitude, longitude FROM destination WHERE status = 'active'");
    foreach ($rows ? $rows->fetch_all(MYSQLI_ASSOC) : [] as $row) {
        $hasPin = is_numeric($row['latitude']) && (float) $row['latitude'] != 0.0 && kt_malvar_coordinates_in_bounds($row['latitude'], $row['longitude']);
        if (!$hasPin) continue;
        $link = kt_parse_pin($row['google_maps']);
        if ($link === null || kt_pin_distance_m($link[0], $link[1], (float) $row['latitude'], (float) $row['longitude']) > 25) {
            $plan['links'][] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'had_link' => $link !== null,
                'link' => sprintf('%.7f,%.7f', (float) $row['latitude'], (float) $row['longitude'])];
        }
    }
    return $plan;
}

/**
 * Listings that share one pin with other, different places (a placeholder, not the real spot).
 * A product and its own store on the same pin is normal and not reported. Returns groups of "Type: Name".
 */
function kt_shared_pin_groups(mysqli $conn): array
{
    $sql = "SELECT 'Destination' type, destination_name name, latitude, longitude FROM destination WHERE status = 'active'
        UNION ALL SELECT 'Food & Dining', restaurant_name, latitude, longitude FROM restaurants WHERE status = 'active'
        UNION ALL SELECT 'Product', product_name, latitude, longitude FROM products WHERE status = 'active'
        UNION ALL SELECT 'Fiesta / Event', fiesta_name, latitude, longitude FROM fiestas WHERE status = 'active'";
    $groups = [];
    $rows = $conn->query($sql);
    foreach ($rows ? $rows->fetch_all(MYSQLI_ASSOC) : [] as $row) {
        if (!is_numeric($row['latitude']) || (float) $row['latitude'] == 0.0) continue;
        $groups[sprintf('%.5f,%.5f', $row['latitude'], $row['longitude'])][] = $row['type'] . ': ' . $row['name'];
    }
    return array_values(array_filter($groups, static fn(array $names) => count(array_unique($names)) > 1));
}

/** Applies the plan. Returns ['moved' => n, 'links' => n]. */
function kt_apply_pin_fixes(mysqli $conn): array
{
    $plan = kt_pin_fix_plan($conn);
    $done = ['moved' => 0, 'links' => 0];
    $now = date('Y-m-d H:i:s');
    foreach ($plan['moves'] as $move) {
        $table = $move['table'];
        $idColumn = $move['id_column'];
        $old = $conn->query("SELECT latitude, longitude FROM `{$table}` WHERE {$idColumn} = " . (int) $move['id'])->fetch_assoc();
        $conn->begin_transaction();
        try {
            $link = sprintf('%.7f,%.7f', $move['lat'], $move['lng']);
            $sql = $table === 'destination'
                ? "UPDATE destination SET latitude = ?, longitude = ?, google_maps = ? WHERE destination_id = ?"
                : "UPDATE `{$table}` SET latitude = ?, longitude = ? WHERE {$idColumn} = ?";
            $stmt = $conn->prepare($sql);
            if ($table === 'destination') $stmt->bind_param('ddsi', $move['lat'], $move['lng'], $link, $move['id']);
            else $stmt->bind_param('ddi', $move['lat'], $move['lng'], $move['id']);
            $stmt->execute();
            $stmt->close();
            $oldLat = is_numeric($old['latitude'] ?? null) ? (float) $old['latitude'] : null;
            $oldLng = is_numeric($old['longitude'] ?? null) ? (float) $old['longitude'] : null;
            $log = $conn->prepare('INSERT INTO kt_pin_corrections_applied (correction_key, table_name, row_id, old_latitude, old_longitude, applied_at) VALUES (?, ?, ?, ?, ?, ?)');
            $log->bind_param('ssidds', $move['key'], $table, $move['id'], $oldLat, $oldLng, $now);
            $log->execute();
            $log->close();
            $conn->commit();
            $done['moved']++;
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
    }
    // Directions links follow the (possibly just corrected) pins.
    foreach (kt_pin_fix_plan($conn)['links'] as $item) {
        $stmt = $conn->prepare('UPDATE destination SET google_maps = ? WHERE destination_id = ?');
        $stmt->bind_param('si', $item['link'], $item['id']);
        $stmt->execute();
        $stmt->close();
        $done['links']++;
    }
    return $done;
}
