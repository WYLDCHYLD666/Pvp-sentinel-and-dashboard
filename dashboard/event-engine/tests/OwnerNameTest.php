<?php
declare(strict_types=1);

/*
 * Verified owners with no stored name get the player's latest name from
 * events with the same id (2026-12-10). CLI only, temporary database.
 *   php tests/OwnerNameTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
require_once dirname(__DIR__) . '/lib/AssetSnapshotIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_owner(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function owner_event(string $server, string $id, string $type, string $at, string $playerId, string $name): array {
    return ['server_id'=>$server, 'source_event_id'=>$id, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>$type,
        'timestamp_utc'=>$at, 'player_id'=>$playerId, 'player_name'=>$name, 'target_player_id'=>null, 'target_player_name'=>null,
        'x'=>null, 'y'=>null, 'z'=>null, 'target_x'=>null, 'target_y'=>null, 'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null,
        'weapon_class'=>null, 'weapon_name'=>null, 'distance'=>null, 'reason'=>null, 'metadata_json'=>'{}', 'synthetic'=>0,
        'ingested_at'=>$at];
}
function owner_base(string $id, string $status, string $ownerId, string $name): array {
    return ['id'=>$id, 'kind'=>'base', 'class_name'=>'base_cluster', 'identity_scope'=>'EXPANSION_TERRITORY', 'state'=>'active',
        'position'=>['x'=>7000, 'y'=>0, 'z'=>8000], 'owner_status'=>$status, 'owner_player_id'=>$ownerId,
        'owner_player_name'=>$name, 'owner_source'=>$status === 'VERIFIED' ? 'expansion_territory' : '', 'territory_member_ids'=>[]];
}

$root = sys_get_temp_dir() . '/sentinel-owner-name-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');

// Same player id seen under an old name, then a newer one; another server knows a different name.
foreach ([['server-a', 'e1', '2026-12-01T10:00:00+00:00', 'OldName'], ['server-a', 'e2', '2026-12-10T10:00:00+00:00', 'NewName'],
          ['server-a', 'e3', '2026-12-10T11:00:00+00:00', ''], ['server-b', 'e4', '2026-12-11T10:00:00+00:00', 'OtherServerName']] as [$srv, $id, $at, $name]) {
    check_owner($store->insert(owner_event($srv, $id, 'player_connected', $at, 'P1', $name)), "fixture event $id stored");
}

file_put_contents($root . '/assets.json', json_encode(['schema_version'=>1, 'session_id'=>'s', 'generated_at'=>'2026-12-10T12:00:00Z',
    'complete'=>true, 'departed'=>[], 'assets'=>[
        owner_base('base:territory:1', 'VERIFIED', 'P1', ''),          // name missing: fill from events
        owner_base('base:territory:2', 'VERIFIED', 'P1', 'KeyName'),   // stored name wins
        owner_base('base:territory:3', 'VERIFIED', 'P9', ''),          // never seen: stays empty
        owner_base('base:territory:4', 'UNKNOWN', 'P1', ''),           // not verified: no name
    ]]));
(new SentinelAssetSnapshotIngestor($store))->ingestFile('server-a', $root . '/assets.json');

$byId = [];
foreach ($store->listAssets('server-a', 'base', ['limit'=>50]) as $row) $byId[$row['asset_id']] = $row;
check_owner(($byId['base:territory:1']['owner_player_name'] ?? null) === 'NewName', 'missing name filled with latest name on this server');
check_owner(($byId['base:territory:2']['owner_player_name'] ?? null) === 'KeyName', 'stored name is kept');
check_owner(($byId['base:territory:3']['owner_player_name'] ?? '') === '' || $byId['base:territory:3']['owner_player_name'] === null, 'unseen owner stays without a name');
check_owner(($byId['base:territory:4']['owner_player_name'] ?? '') === '' || $byId['base:territory:4']['owner_player_name'] === null, 'unverified owner gets no name');
check_owner(($store->asset('server-a', 'base:territory:1')['owner_player_name'] ?? null) === 'NewName', 'single asset view gets the name too');

echo "PASS: owner names\n";
