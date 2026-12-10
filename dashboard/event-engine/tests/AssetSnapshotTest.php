<?php
declare(strict_types=1);

/*
 * assets.json snapshot ingestion test (Block 1, 2026-12-06). CLI only. Uses a
 * temporary database and synthetic fixtures; never touches the live database.
 *   php tests/AssetSnapshotTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
require_once dirname(__DIR__) . '/lib/AssetSnapshotIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_snapshot(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function snapshot_vehicle(string $id, float $x): array {
    return ['id'=>$id, 'kind'=>'vehicle', 'class_name'=>'OffroadHatchback', 'identity_scope'=>'ENGINE_PERSISTENT',
        'state'=>'active', 'position'=>['x'=>$x, 'y'=>5, 'z'=>200], 'owner_status'=>'UNKNOWN',
        'owner_player_id'=>'', 'owner_player_name'=>'', 'owner_source'=>'', 'territory_member_ids'=>[]];
}
function write_snapshot(string $file, string $generatedAt, array $assets, array $departed, bool $complete = true): void {
    file_put_contents($file, json_encode(['schema_version'=>1, 'session_id'=>'session-a', 'generated_at'=>$generatedAt,
        'complete'=>$complete, 'assets'=>$assets, 'departed'=>$departed]));
}

$root = sys_get_temp_dir() . '/sentinel-snapshot-test-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$file = $root . '/assets.json';

$base = ['id'=>'base:territory:7', 'kind'=>'base', 'class_name'=>'base_cluster', 'identity_scope'=>'EXPANSION_TERRITORY',
    'state'=>'active', 'position'=>['x'=>7000, 'y'=>0, 'z'=>8000], 'owner_status'=>'VERIFIED',
    'owner_player_id'=>'76561198000000001', 'owner_player_name'=>'', 'owner_source'=>'expansion_territory',
    'territory_member_ids'=>['76561198000000001', '76561198000000002']];
$stored = snapshot_vehicle('vehicle:x:garage-1', 50);
write_snapshot($file, '2026-12-06T12:00:00Z',
    [snapshot_vehicle('vehicle:p:1-2-3-4', 100), snapshot_vehicle('vehicle:p:1-2-3-5', 105), $base, $stored],
    []);

$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');
$ingestor = new SentinelAssetSnapshotIngestor($store);
$first = $ingestor->ingestFile('server-a', $file);
check_snapshot($first['assets'] === 4 && $first['complete'] === true && $first['ignored_legacy'] === 0, 'first snapshot counted');

// Second snapshot: the garage vehicle departed as stored.
write_snapshot($file, '2026-12-06T12:01:00Z',
    [snapshot_vehicle('vehicle:p:1-2-3-4', 100), snapshot_vehicle('vehicle:p:1-2-3-5', 105), $base],
    [['id'=>'vehicle:x:garage-1', 'kind'=>'vehicle', 'state'=>'stored', 'superseded_by'=>'']]);
$second = $ingestor->ingestFile('server-a', $file);
check_snapshot($second['departed'] === 1, 'departure counted');

$vehicles = $store->listAssets('server-a', 'vehicle', ['limit'=>50]);
check_snapshot(count($vehicles) === 3, 'two nearby same-class vehicles stay distinct (plus the stored one)');
check_snapshot(count($store->listAssets('server-a', 'vehicle', ['state'=>'active', 'limit'=>50])) === 2, 'two active vehicles');

$territory = $store->asset('server-a', 'base:territory:7');
check_snapshot($territory !== null && $territory['owner_status'] === 'VERIFIED', 'territory base is VERIFIED');
check_snapshot($territory['owner_source'] === 'expansion_territory', 'territory owner source kept');

$garage = $store->asset('server-a', 'vehicle:x:garage-1');
check_snapshot($garage !== null && $garage['state'] === 'stored', 'departed vehicle is stored');

// Absent asset keeps state: vehicle 2 missing from a later snapshot is not "removed".
write_snapshot($file, '2026-12-06T12:02:00Z', [snapshot_vehicle('vehicle:p:1-2-3-4', 120), $base], [], false);
$third = $ingestor->ingestFile('server-a', $file);
check_snapshot($third['complete'] === false, 'incomplete flag reported');
check_snapshot($store->asset('server-a', 'vehicle:p:1-2-3-5')['state'] === 'active', 'absent asset keeps state');

// Snapshot rows are presence, not use: last_activity_at stays empty.
check_snapshot($store->asset('server-a', 'vehicle:p:1-2-3-4')['last_activity_at'] === null, 'snapshot is not activity');

// Re-ingesting the same file changes no counts.
$before = $store->countAssets('server-a');
$ingestor->ingestFile('server-a', $file);
check_snapshot($store->countAssets('server-a') === $before, 're-ingest is idempotent');

// Departure never resurrected by an older snapshot row.
write_snapshot($file, '2026-12-06T11:59:00Z', [$stored], []);
$ingestor->ingestFile('server-a', $file);
check_snapshot($store->asset('server-a', 'vehicle:x:garage-1')['state'] === 'stored', 'older snapshot does not undo departure');

// A newer snapshot may clear a VERIFIED owner (territory deleted); an older one may not.
write_snapshot($file, '2026-12-06T12:05:00Z', [array_merge($base, ['owner_status'=>'UNKNOWN', 'owner_player_id'=>'', 'owner_source'=>''])], []);
$ingestor->ingestFile('server-a', $file);
check_snapshot($store->asset('server-a', 'base:territory:7')['owner_status'] === 'UNKNOWN', 'newer snapshot clears stale VERIFIED owner');
write_snapshot($file, '2026-12-06T12:04:00Z', [$base], []);
$ingestor->ingestFile('server-a', $file);
check_snapshot($store->asset('server-a', 'base:territory:7')['owner_status'] === 'UNKNOWN', 'older snapshot does not restore owner');

// Server isolation.
check_snapshot(count($store->listAssets('server-b', 'vehicle', ['limit'=>50])) === 0, 'server B sees nothing');

// Legacy IDs are ignored, both in snapshots and in events.
write_snapshot($file, '2026-12-06T12:03:00Z', [array_merge(snapshot_vehicle('sentinel:vehicle:legacy', 1), ['identity_scope'=>'PERSISTED_SENTINEL_REGISTRY'])], []);
$legacy = $ingestor->ingestFile('server-a', $file);
check_snapshot($legacy['ignored_legacy'] === 1 && $store->asset('server-a', 'sentinel:vehicle:legacy') === null, 'legacy snapshot row ignored');

$store->projectAssetEvent(['server_id'=>'server-a', 'source_event_id'=>'legacy-1', 'event_type'=>'vehicle_observed',
    'timestamp_utc'=>'2026-12-06T12:04:00Z', 'player_id'=>null, 'player_name'=>null,
    'metadata_json'=>json_encode(['asset'=>['id'=>'sentinel:vehicle:old', 'kind'=>'vehicle', 'identity_scope'=>'PERSISTED_SENTINEL_REGISTRY', 'owner_status'=>'UNKNOWN']])]);
check_snapshot($store->asset('server-a', 'sentinel:vehicle:old') === null, 'legacy-scope event creates no row');

// A file that is not schema 1 is rejected without touching the database.
file_put_contents($file, '{"schema_version": 9, "assets": []}');
$threw = false;
try { $ingestor->ingestFile('server-a', $file); } catch (RuntimeException $e) { $threw = true; }
check_snapshot($threw, 'wrong schema rejected');

fwrite(STDOUT, "PASS: AssetSnapshotTest\n");
