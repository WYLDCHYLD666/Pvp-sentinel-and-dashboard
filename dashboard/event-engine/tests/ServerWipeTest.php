<?php
declare(strict_types=1);

/*
 * Declared server wipes (2026-12-12). CLI only, temporary database.
 *   php tests/ServerWipeTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
require_once dirname(__DIR__) . '/lib/AssetSnapshotIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_wipe(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function wipe_event(string $server, string $id, string $type, string $at, array $metadata = []): array {
    return ['server_id'=>$server, 'source_event_id'=>$id, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>$type,
        'timestamp_utc'=>$at, 'player_id'=>null, 'player_name'=>null, 'target_player_id'=>null, 'target_player_name'=>null,
        'x'=>null, 'y'=>null, 'z'=>null, 'target_x'=>null, 'target_y'=>null, 'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null,
        'weapon_class'=>null, 'weapon_name'=>null, 'distance'=>null, 'reason'=>null,
        'metadata_json'=>json_encode($metadata ?: new stdClass()), 'synthetic'=>0, 'ingested_at'=>$at];
}
function snapshot(string $root, SentinelEventStoreDb $store, string $server, string $at, array $assets): void {
    file_put_contents("$root/assets.json", json_encode(['schema_version'=>1, 'session_id'=>'s', 'generated_at'=>$at, 'complete'=>true, 'departed'=>[], 'assets'=>$assets]));
    (new SentinelAssetSnapshotIngestor($store))->ingestFile($server, "$root/assets.json");
}
function ids(SentinelEventStoreDb $store, string $server): array {
    $rows = array_merge($store->listAssets($server, 'base', ['limit'=>200]), $store->listAssets($server, 'vehicle', ['limit'=>200]));
    $out = [];
    foreach ($rows as $r) $out[$r['asset_id']] = $r['state'] . '/' . $r['owner_status'];
    ksort($out);
    return $out;
}
function damage(SentinelEventStoreDb $store, string $server, string $id, string $at, string $assetId): void {
    $e = wipe_event($server, $id, 'base_damage', $at, ['asset'=>['id'=>$assetId, 'kind'=>'base', 'class_name'=>'base_cluster', 'state'=>'active',
        'identity_scope'=>'EXPANSION_TERRITORY', 'owner_status'=>'UNKNOWN'], 'damage'=>['hits'=>3, 'total'=>30, 'attackers'=>[['id'=>'X', 'name'=>'Hostile']], 'ammo'=>[]]]);
    check_wipe($store->insert($e), "fixture $id stored");
    $store->projectAssetEvent($e);
}

$root = sys_get_temp_dir() . '/sentinel-wipe-test-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');

$T = 'base:territory:0';
$base = ['id'=>$T, 'kind'=>'base', 'class_name'=>'base_cluster', 'identity_scope'=>'EXPANSION_TERRITORY', 'state'=>'active',
    'position'=>['x'=>1, 'y'=>0, 'z'=>1], 'owner_status'=>'VERIFIED', 'owner_player_id'=>'P1', 'owner_player_name'=>'Owner', 'owner_source'=>'expansion_territory', 'territory_member_ids'=>['P1']];
$car = ['id'=>'vehicle:p:1-2-3-4', 'kind'=>'vehicle', 'class_name'=>'OffroadHatchback', 'identity_scope'=>'ENGINE_PERSISTENT', 'state'=>'active',
    'position'=>['x'=>5, 'y'=>0, 'z'=>5], 'owner_status'=>'UNKNOWN'];
// Before the wipe: a verified base with a raid, and a car. Server B has the same base id and must not be touched.
snapshot($root, $store, 'server-a', '2026-12-11T18:00:00Z', [$base, $car]);
snapshot($root, $store, 'server-b', '2026-12-11T18:00:00Z', [$base]);
damage($store, 'server-a', 'd1', '2026-12-11T18:10:00+00:00', $T);
// A second car destroyed before the wipe stays destroyed, not merely removed.
$wreck = wipe_event('server-a', 'v1', 'vehicle_destroyed', '2026-12-11T18:15:00+00:00', ['asset'=>['id'=>'vehicle:p:9-9-9-9', 'kind'=>'vehicle',
    'class_name'=>'CivilianSedan', 'state'=>'destroyed', 'identity_scope'=>'ENGINE_PERSISTENT', 'owner_status'=>'UNKNOWN']]);
check_wipe($store->insert($wreck), 'fixture v1 stored');
$store->projectAssetEvent($wreck);

$wipeAt = '2026-12-12T12:58:00+00:00';
$old = $T . '@wipe-20261212-1258';

// Dry run: reports, changes nothing.
$dry = $store->declareWipe('server-a', $wipeAt, true);
check_wipe($dry['assets'] === 3 && $dry['dry_run'] === true, 'dry run counts 3 assets, got ' . json_encode($dry));
check_wipe(ids($store, 'server-a') === [$T=>'active/VERIFIED', 'vehicle:p:1-2-3-4'=>'active/UNKNOWN', 'vehicle:p:9-9-9-9'=>'destroyed/UNKNOWN'], 'dry run changes nothing');

$real = $store->declareWipe('server-a', $wipeAt, false);
check_wipe($real['assets'] === 3 && $real['tag'] === '@wipe-20261212-1258', 'wipe retires 3 assets, got ' . json_encode($real));
check_wipe(ids($store, 'server-a') === [$old=>'removed/VERIFIED', 'vehicle:p:1-2-3-4@wipe-20261212-1258'=>'removed/UNKNOWN', 'vehicle:p:9-9-9-9@wipe-20261212-1258'=>'destroyed/UNKNOWN'], 'old assets renamed and removed, owner kept: ' . json_encode(ids($store, 'server-a')));
check_wipe(count($store->baseRaids('server-a', $old, '2026-12-12T13:00:00+00:00')) === 1, 'old base keeps its raid history');
check_wipe(ids($store, 'server-b') === [$T=>'active/VERIFIED'], 'other server untouched');
check_wipe($store->declareWipe('server-a', $wipeAt, false)['assets'] === 0, 'declaring the same wipe again changes nothing');

// After the wipe Expansion reuses territory 0 for a new, unowned base: it must not inherit the old owner or raids.
$newBase = ['owner_status'=>'UNKNOWN', 'owner_player_id'=>'', 'owner_player_name'=>'', 'owner_source'=>'', 'territory_member_ids'=>[]] + $base;
snapshot($root, $store, 'server-a', '2026-12-12T13:05:00Z', [$newBase]);
check_wipe(ids($store, 'server-a')[$T] === 'active/UNKNOWN', 'new territory 0 starts unowned');
check_wipe($store->baseRaids('server-a', $T, '2026-12-12T13:10:00+00:00') === [], 'new territory 0 has no old raids');
damage($store, 'server-a', 'd2', '2026-12-12T13:06:00+00:00', $T);
check_wipe(count($store->baseRaids('server-a', $T, '2026-12-12T13:10:00+00:00')) === 1, 'damage after the wipe goes to the new base');

// A rebuild from events must keep the wipe: old events land on the old id, new ones on the new.
$store->reprojectAssets('server-a');
check_wipe(count($store->baseRaids('server-a', $old, '2026-12-12T13:10:00+00:00')) === 1 && count($store->baseRaids('server-a', $T, '2026-12-12T13:10:00+00:00')) === 1, 'rebuild keeps old and new history apart');
check_wipe(ids($store, 'server-a')[$old] === 'removed/VERIFIED' && ids($store, 'server-a')[$T] === 'active/UNKNOWN', 'rebuild does not revive the old base');
check_wipe(ids($store, 'server-a')['vehicle:p:9-9-9-9@wipe-20261212-1258'] === 'destroyed/UNKNOWN', 'rebuild keeps a destroyed car destroyed');

echo "PASS: server wipe\n";
