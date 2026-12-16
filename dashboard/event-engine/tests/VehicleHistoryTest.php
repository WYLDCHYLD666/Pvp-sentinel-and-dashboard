<?php
declare(strict_types=1);

/*
 * Vehicle movement history test (2026-12-16). CLI only. Uses a temporary
 * database and synthetic fixtures; never touches the live database.
 *   php tests/VehicleHistoryTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventStore.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_history(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$root = sys_get_temp_dir() . '/sentinel-history-test-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');
$db = new PDO('sqlite:' . $root . '/events.sqlite');
$see = function (string $at, ?float $x, string $id = 'vehicle:p:1', string $server = 'server-a', string $kind = 'vehicle') use ($store): void {
    $row = ['id'=>$id, 'kind'=>$kind, 'class_name'=>'OffroadHatchback', 'identity_scope'=>'ENGINE_PERSISTENT', 'state'=>'active', 'owner_status'=>'UNKNOWN'];
    if ($x !== null) $row['position'] = ['x'=>$x, 'y'=>5, 'z'=>200];
    $store->projectAssetSnapshotRow($server, $row, $at);
};
$drive = function (string $at, string $type, float $x, string $name) use ($store): void {
    $event = ['server_id'=>'server-a', 'source_event_id'=>$type . $at, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>$type, 'timestamp_utc'=>$at,
        'player_id'=>'p1', 'player_name'=>$name, 'target_player_id'=>null, 'target_player_name'=>null, 'x'=>$x, 'y'=>5, 'z'=>200,
        'target_x'=>null, 'target_y'=>null, 'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null, 'weapon_class'=>null, 'weapon_name'=>null,
        'distance'=>null, 'reason'=>null, 'synthetic'=>0, 'ingested_at'=>$at,
        'metadata_json'=>json_encode(['asset'=>['id'=>'vehicle:p:1', 'kind'=>'vehicle', 'identity_scope'=>'ENGINE_PERSISTENT', 'state'=>'active']])];
    $store->insert($event);
    $store->projectAssetEvent($event);
};
$places = fn(string $id = 'vehicle:p:1', string $server = 'server-a') => array_map(fn($r) => (float)$r['x'],
    array_values(array_filter($store->vehicleHistory($server, $id), fn($r) => in_array($r['type'], ['first_seen', 'moved'], true))));

$see('2026-12-16T12:00:00+00:00', 100);
$see('2026-12-16T12:01:00+00:00', 110);
check_history($places() === [100.0], 'a parked or nudged vehicle saves one place');
$see('2026-12-16T12:02:00+00:00', 120);
$see('2026-12-16T12:03:00+00:00', 130);
check_history($places() === [130.0, 100.0], 'slow creeping counts from the last saved place');
$see('2026-12-16T12:03:00+00:00', 900);
$see('2026-12-16T12:01:30+00:00', 900);
check_history($places() === [130.0, 100.0], 'a repeated or older snapshot adds nothing');
$see('2026-12-16T12:04:00+00:00', null);
check_history($places() === [130.0, 100.0], 'a snapshot without a position adds nothing');

$drive('2026-12-16T12:02:30+00:00', 'vehicle_engine_started', 121, 'Bob');
$history = $store->vehicleHistory('server-a', 'vehicle:p:1');
check_history(array_column($history, 'type') === ['moved', 'vehicle_engine_started', 'first_seen'], 'moves and engine events in one list, newest first');
check_history($history[1]['player_name'] === 'Bob' && (float)$history[1]['x'] === 121.0, 'engine event keeps driver and place');
check_history(count($store->vehicleHistory('server-a', 'vehicle:p:1', 2)) === 2, 'limit applies');

$see('2026-12-16T12:00:00+00:00', 100, 'base:1', 'server-a', 'base');
check_history((int)$db->query("SELECT COUNT(*) FROM intelligence_vehicle_positions WHERE asset_id='base:1'")->fetchColumn() === 0, 'bases have no movement history');
check_history($places('vehicle:p:1', 'server-b') === [], 'another server sees nothing');

// 30-day clean-up keeps the newest place of every vehicle, so a car parked for months is not "first seen" again.
$see('2026-10-01T12:00:00+00:00', 50, 'vehicle:p:old');
$see('2026-10-02T12:00:00+00:00', 500, 'vehicle:p:old');
$see('2026-10-01T12:00:00+00:00', 50, 'vehicle:p:old', 'server-b');
$see('2026-10-02T12:00:00+00:00', 500, 'vehicle:p:old', 'server-b');
$store->pruneVehiclePositions('server-a', '2026-12-16T12:05:00+00:00');
check_history($places('vehicle:p:old') === [500.0], 'old places deleted, newest kept');
check_history($places() === [130.0, 100.0], 'recent places kept');
check_history(count($places('vehicle:p:old', 'server-b')) === 2, 'clean-up touches one server only');

// After a wipe the old car keeps its history and a new car with the same ID starts clean.
$store->declareWipe('server-a', '2026-12-16T13:00:00+00:00', false);
$see('2026-12-16T13:10:00+00:00', 7000);
check_history($places() === [7000.0], 'a new car after a wipe starts a clean history');
check_history($places('vehicle:p:1@wipe-20261216-1300') === [130.0, 100.0], 'the old car keeps its history');

fwrite(STDOUT, "PASS: vehicle movement history\n");
