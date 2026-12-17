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

// A removal shows what the mod recorded about it; one from an older mod shows without details.
$gone = function (string $id, string $at, array $extra) use ($store): array {
    $event = ['server_id'=>'server-a', 'source_event_id'=>'gone' . $id, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>'vehicle_removed', 'timestamp_utc'=>$at,
        'player_id'=>null, 'player_name'=>null, 'target_player_id'=>null, 'target_player_name'=>null, 'x'=>1, 'y'=>5, 'z'=>2,
        'target_x'=>null, 'target_y'=>null, 'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null, 'weapon_class'=>null, 'weapon_name'=>null,
        'distance'=>null, 'reason'=>null, 'synthetic'=>0, 'ingested_at'=>$at,
        'metadata_json'=>json_encode(['asset'=>['id'=>$id, 'kind'=>'vehicle', 'identity_scope'=>'ENGINE_PERSISTENT', 'state'=>'removed', 'owner_source'=>'vehicle_native_hook'],
            // What the mod really sends for a vehicle without an owner source.
            'ownership_evidence'=>['type'=>'world_observation', 'source'=>'vehicle_removed']] + $extra)];
    $store->insert($event);
    $store->projectAssetEvent($event);
    return $store->vehicleHistory('server-a', $id)[0] ?? [];
};
$row = $gone('vehicle:p:gone', '2026-12-16T12:04:30+00:00', ['removal'=>['health_percent'=>97, 'lifetime_s'=>-1, 'nearest_player'=>null]]);
check_history($row['type'] === 'vehicle_removed' && $row['removal']['health_percent'] === 97 && !array_key_exists('details', $row), 'removal details shown');
$row = $gone('vehicle:p:gone-old', '2026-12-16T12:04:30+00:00', []);
check_history($row['type'] === 'vehicle_removed' && !isset($row['removal']), 'an older removal shows without details');
check_history($store->vehicleHistory('server-b', 'vehicle:p:gone') === [], 'removals stay with their server');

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

// Paths: the latest trip of each vehicle, from where it started to where it stopped.
$trip = function (string $id, array $steps) use ($store): void {
    foreach ($steps as [$at, $type, $x]) {
        $asset = ['id'=>$id, 'kind'=>'vehicle', 'class_name'=>'Sedan_02', 'identity_scope'=>'ENGINE_PERSISTENT', 'state'=>'active', 'owner_status'=>'UNKNOWN'];
        $at = "2026-12-17T$at+00:00";
        if ($type === 'see') { $store->projectAssetSnapshotRow('server-p', $asset + ['position'=>['x'=>$x, 'y'=>0, 'z'=>0]], $at); continue; }
        $event = ['server_id'=>'server-p', 'source_event_id'=>$id . $type . $at, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>"vehicle_engine_$type", 'timestamp_utc'=>$at,
            'player_id'=>'p1', 'player_name'=>'Bob', 'target_player_id'=>null, 'target_player_name'=>null, 'x'=>$x, 'y'=>0, 'z'=>0, 'target_x'=>null, 'target_y'=>null,
            'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null, 'weapon_class'=>null, 'weapon_name'=>null, 'distance'=>null, 'reason'=>null, 'synthetic'=>0,
            'ingested_at'=>$at, 'metadata_json'=>json_encode(['asset'=>$asset])];
        $store->insert($event); $store->projectAssetEvent($event);
    }
};
$path = function (string $id, string $now = '2026-12-17T13:00:00+00:00') use ($store): ?array {
    foreach ($store->vehiclePaths('server-p', $now) as $p) if ($p['asset_id'] === $id) return $p;
    return null;
};
$xs = fn(?array $p) => $p === null ? null : array_map(fn($q) => (float)$q['x'], $p['points']);

$trip('parked', [['12:00:00', 'see', 10.0], ['12:30:00', 'see', 12.0]]);
check_history($path('parked') === null, 'a parked vehicle has no path');
$trip('drive', [['12:00:00', 'see', 100.0], ['12:10:00', 'started', 101.0], ['12:10:10', 'see', 200.0], ['12:10:20', 'see', 400.0], ['12:10:25', 'stopped', 480.0], ['12:10:30', 'see', 485.0], ['12:40:00', 'see', 485.0]]);
$p = $path('drive');
check_history($xs($p) === [101.0, 200.0, 400.0, 480.0, 485.0], 'path runs from engine start to the resting place');
check_history($p['driver'] === 'Bob' && $p['moving'] === false && $p['class_name'] === 'Sedan_02', 'path names the driver and is finished');
check_history($path('drive', '2026-12-18T13:00:00+00:00') === null, 'paths older than 24 hours are gone');
$trip('drive', [['12:50:00', 'started', 485.0], ['12:50:10', 'see', 600.0]]);
check_history($xs($path('drive')) === [485.0, 600.0], 'only the latest trip is shown');
check_history($path('drive', '2026-12-17T12:50:20+00:00')['moving'] === true, 'a trip under way is marked as moving');
$trip('stall', [['12:00:00', 'see', 0.0], ['12:10:00', 'started', 0.0], ['12:10:10', 'see', 300.0], ['12:10:15', 'stopped', 320.0], ['12:10:40', 'started', 320.0], ['12:10:50', 'see', 700.0], ['12:11:00', 'stopped', 800.0]]);
check_history($xs($path('stall'))[0] === 0.0 && max($xs($path('stall'))) === 800.0, 'a short stall does not cut the path in two');
$trip('push', [['12:00:00', 'see', 0.0], ['12:30:00', 'see', 60.0], ['12:30:10', 'see', 120.0]]);
check_history($xs($path('push')) === [0.0, 60.0, 120.0] && $path('push')['driver'] === null, 'moved without an engine start: path from where it stood, no driver');
$trip('idle', [['12:00:00', 'see', 0.0], ['12:10:00', 'started', 0.0], ['12:15:00', 'stopped', 0.0]]);
check_history($path('idle') === null, 'engine run on the spot is not a path');
// The last driver is shown beside the owner, and never makes them the owner.
$car = $store->asset('server-p', 'drive');
check_history($car['last_driver_name'] === 'Bob' && $car['owner_status'] === 'UNKNOWN' && $car['owner_player_name'] === null, 'last driver known, owner still unknown');
check_history($store->asset('server-p', 'push')['last_driver_name'] === null, 'no driver recorded, none shown');
check_history(array_column($store->listAssets('server-p', 'vehicle'), 'last_driver_name', 'asset_id')['drive'] === 'Bob', 'the list has the last driver too');
$trip('crash', [['12:00:00', 'see', 0.0], ['12:10:00', 'started', 0.0], ['12:10:10', 'see', 300.0], ['12:40:00', 'started', 300.0], ['12:40:10', 'see', 900.0]]);
check_history($xs($path('crash')) === [300.0, 900.0], 'a stop missed in a server restart does not join two trips');
$trip('gone', [['12:00:00', 'see', 0.0], ['12:10:00', 'see', 500.0]]);
$store->markAssetDeparted('server-p', 'gone', 'removed', '2026-12-17T12:11:00+00:00');
check_history($path('gone') === null, 'a removed vehicle leaves the map');
check_history($store->vehiclePaths('server-b', '2026-12-17T13:00:00+00:00') === [], 'paths stay on their own server');

fwrite(STDOUT, "PASS: vehicle movement history\n");
