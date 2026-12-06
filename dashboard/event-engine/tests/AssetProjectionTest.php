<?php
declare(strict_types=1);

/*
 * Base/vehicle projection test (2026-12-06). CLI only. Uses a temporary
 * database and synthetic fixture events; never touches the live database.
 *   php tests/AssetProjectionTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_asset(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function asset_event(int $seq, string $time, string $type, string $assetId, string $kind, array $pos, string $owner = 'UNKNOWN', array $extra = []): array {
    $asset = ['id'=>$assetId, 'kind'=>$kind, 'class_name'=>$kind === 'base' ? 'base_cluster' : 'OffroadHatchback',
        'state'=>'OBSERVED', 'owner_status'=>$owner, 'position'=>$pos];
    return array_merge(['event_id'=>'session-a-' . $seq, 'sequence'=>$seq, 'timestamp'=>$time, 'type'=>$type,
        'player'=>['id'=>'p1', 'name'=>'Alpha'], 'metadata'=>['asset'=>array_merge($asset, $extra)]]);
}

$root = sys_get_temp_dir() . '/sentinel-asset-test-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$source = $root . '/events.json';
$events = [
    asset_event(1, '2026-12-05T10:00:00Z', 'vehicle_observed', 'veh-1', 'vehicle', ['x'=>100, 'y'=>5, 'z'=>200]),
    asset_event(2, '2026-12-05T10:05:00Z', 'vehicle_engine_started', 'veh-1', 'vehicle', ['x'=>110, 'y'=>5, 'z'=>210]),
    asset_event(3, '2026-12-05T10:10:00Z', 'vehicle_observed', 'veh-1', 'vehicle', ['x'=>500, 'y'=>5, 'z'=>600]),
    asset_event(4, '2026-12-05T10:00:00Z', 'base_observed', 'base-1', 'base', ['x'=>7000, 'y'=>0, 'z'=>8000]),
    asset_event(5, '2026-12-05T10:20:00Z', 'vehicle_owner_verified', 'veh-2', 'vehicle', ['x'=>1, 'y'=>0, 'z'=>2], 'VERIFIED',
        ['owner_player_id'=>'p9', 'owner_player_name'=>'Owner', 'owner_source'=>'expansion_vehicle_key']),
    asset_event(6, '2026-12-05T10:25:00Z', 'vehicle_observed', 'veh-2', 'vehicle', ['x'=>3, 'y'=>0, 'z'=>4]),
    ['event_id'=>'session-a-7', 'sequence'=>7, 'timestamp'=>'2026-12-05T10:30:00Z', 'type'=>'player_connected', 'player'=>['id'=>'p1', 'name'=>'Alpha']],
];
file_put_contents($source, json_encode(['schema_version'=>2, 'session_id'=>'session-a', 'events'=>$events]));

$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');
$ingestor = new SentinelEventIngestor($store);
$first = $ingestor->ingestFile('server-a', $source);
check_asset($first['inserted'] === 7 && $first['projection_errors'] === 0, 'ingestion projects without errors');

$veh = $store->asset('server-a', 'veh-1');
check_asset($veh !== null, 'vehicle projected on ingest');
check_asset((float)$veh['x'] === 500.0 && (float)$veh['z'] === 600.0, 'latest position kept');
check_asset(strpos((string)$veh['last_activity_at'], '2026-12-05T10:05:00') === 0, 'observation does not count as activity');
check_asset(strpos((string)$veh['last_seen_at'], '2026-12-05T10:10:00') === 0, 'last seen follows latest observation');
check_asset(count($store->assetActivity('server-a', 'veh-1')) === 1, 'one activity row for engine start');

$base = $store->asset('server-a', 'base-1');
check_asset($base !== null && $base['last_activity_at'] === null, 'observed-only base has no activity time');
check_asset($base['owner_status'] === 'UNKNOWN', 'no ownership guessed');

$owned = $store->asset('server-a', 'veh-2');
check_asset($owned['owner_status'] === 'VERIFIED' && $owned['owner_player_id'] === 'p9', 'later UNKNOWN observation keeps VERIFIED owner');

$again = $ingestor->ingestFile('server-a', $source);
check_asset($again['inserted'] === 0 && $again['duplicates'] === 7, 'duplicate ingest projects nothing');
check_asset(count($store->listAssets('server-a', 'vehicle', ['limit'=>50])) === 2, 'no duplicate vehicles');

$ingestor->ingestFile('server-b', $source);
check_asset(count($store->listAssets('server-b', 'vehicle', ['limit'=>50])) === 2, 'server B has its own rows');
check_asset($store->asset('server-a', 'veh-1')['x'] == $veh['x'], 'server B ingest leaves server A unchanged');

$re = $store->reprojectAssets('server-a');
check_asset($re['candidates'] === 6 && $re['projected'] === 6 && $re['errors'] === 0, 'reproject finds asset events only');
$after = $store->asset('server-a', 'veh-1');
check_asset($after['last_seen_at'] === $veh['last_seen_at'] && $after['last_activity_at'] === $veh['last_activity_at'] && (float)$after['x'] === 500.0, 'reproject is idempotent');
check_asset(count($store->assetActivity('server-a', 'veh-1')) === 1, 'reproject adds no duplicate activity');
check_asset($store->asset('server-a', 'veh-2')['owner_status'] === 'VERIFIED', 'reproject keeps VERIFIED');

fwrite(STDOUT, "PASS: Asset projection on ingest, activity vs observation, VERIFIED protection, idempotency, reprojection, and server isolation\n");
