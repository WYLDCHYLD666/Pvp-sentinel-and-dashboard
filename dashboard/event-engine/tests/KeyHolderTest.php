<?php
declare(strict_types=1);

/*
 * A player carrying a vehicle's paired key is ASSOCIATED, never the owner
 * (2026-12-15). CLI only, temporary database.
 *   php tests/KeyHolderTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_key(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function key_event(string $id, string $type, string $at, string $vehicle, array $player, array $owner = [], array $evidence = ['type'=>'key_holder', 'source'=>'expansion_paired_key']): array {
    return ['event_id'=>$id, 'source_event_id'=>$id, 'session_id'=>'s', 'timestamp'=>$at, 'type'=>$type,
        'player'=>['id'=>$player[0], 'name'=>$player[1]], 'position'=>['x'=>100, 'y'=>0, 'z'=>200],
        'metadata'=>['asset'=>['id'=>$vehicle, 'kind'=>'vehicle', 'class_name'=>'Expansion_Landrover', 'state'=>'active',
            'identity_scope'=>'ENGINE_PERSISTENT', 'owner_status'=>$owner ? 'VERIFIED' : 'UNKNOWN', 'owner_player_id'=>$owner[0] ?? '',
            'owner_player_name'=>$owner[1] ?? '', 'owner_source'=>$owner ? 'expansion_vehicle_key' : ''],
            'ownership_evidence'=>$evidence]];
}

$root = sys_get_temp_dir() . '/sentinel-key-holder-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');
$ingest = function (string $server, array ...$events) use ($root, $store): void {
    file_put_contents($root . '/events.json', json_encode(['session_id'=>'s', 'events'=>$events]));
    $result = (new SentinelEventIngestor($store))->ingestFile($server, $root . '/events.json');
    check_key($result['invalid'] === 0 && $result['projection_errors'] === 0, 'events accepted: ' . json_encode($result));
};
$evidenceRows = fn(string $where): int => (int)(new PDO('sqlite:' . $root . '/events.sqlite'))->query("SELECT COUNT(*) FROM intelligence_asset_evidence WHERE $where")->fetchColumn();
$seen = 'vehicle_key_holder_seen';

$first = key_event('k1', $seen, '2026-12-15T10:00:00Z', 'vehicle:p:1', ['P1', 'Alice']);
$ingest('server-a', $first);
$car = $store->asset('server-a', 'vehicle:p:1');
check_key(array_key_exists('associated_player_name', $car), 'associated_player_name is returned');
check_key($car['associated_player_name'] === 'Alice' && $car['associated_player_id'] === 'P1' && $car['associated_at'] !== null, 'key holder recorded');
check_key($car['owner_status'] === 'UNKNOWN' && ($car['owner_player_id'] ?? '') === '', 'holding a key never makes an owner');
check_key($car['last_activity_at'] === null, 'holding a key is not vehicle use');

$ingest('server-a', $first);
check_key($evidenceRows("source='expansion_paired_key'") === 1, 'a retried pull adds no second row');

// Bob is newest even when an older event arrives after his.
$ingest('server-a', key_event('k2', $seen, '2026-12-15T12:00:00Z', 'vehicle:p:1', ['P2', 'Bob']),
    key_event('k3', $seen, '2026-12-15T11:00:00Z', 'vehicle:p:1', ['P3', 'Carol']));
check_key($store->asset('server-a', 'vehicle:p:1')['associated_player_name'] === 'Bob', 'newest holder wins');
check_key($store->listAssets('server-a', 'vehicle')[0]['associated_player_name'] === 'Bob', 'list shows the holder too');

// An owner Expansion confirms hides whoever borrowed the key.
$ingest('server-a', key_event('k4', $seen, '2026-12-15T12:00:00Z', 'vehicle:p:2', ['P2', 'Bob'], ['P9', 'Owner']));
$owned = $store->asset('server-a', 'vehicle:p:2');
check_key($owned['owner_player_name'] === 'Owner' && $owned['associated_player_name'] === null, 'verified owner shown alone');
check_key($evidenceRows("asset_id='vehicle:p:2' AND ownership_state='VERIFIED'") === 1, 'evidence on an owned car is not stored as associated');

// Normal activity and damage are not key evidence; other servers never see it.
$ingest('server-a', key_event('k5', 'vehicle_engine_started', '2026-12-15T12:00:00Z', 'vehicle:p:3', ['P1', 'Alice'], [], ['type'=>'vehicle_activity', 'source'=>'vehicle_native_hook']),
    key_event('k6', 'vehicle_damaged', '2026-12-15T12:01:00Z', 'vehicle:p:3', ['P1', 'Alice']));
check_key($store->asset('server-a', 'vehicle:p:3')['associated_player_name'] === null, 'driving or damaging a car is not holding its key');
check_key($evidenceRows("asset_id='vehicle:p:3' AND ownership_state='UNKNOWN'") === 1 && $evidenceRows("asset_id='vehicle:p:3'") === 1, 'activity evidence unchanged, damage adds none');
$ingest('server-b', key_event('k7', 'vehicle_engine_started', '2026-12-15T12:00:00Z', 'vehicle:p:1', ['P5', 'Dan'], [], ['type'=>'vehicle_activity', 'source'=>'vehicle_native_hook']));
check_key($store->asset('server-b', 'vehicle:p:1')['associated_player_name'] === null, 'holders never cross servers');

echo "PASS: key holders\n";
