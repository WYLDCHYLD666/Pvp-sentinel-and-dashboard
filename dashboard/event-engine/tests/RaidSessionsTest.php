<?php
declare(strict_types=1);

/*
 * Raid sessions built from base_damage windows (2026-12-11). CLI only, temporary database.
 *   php tests/RaidSessionsTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventIngestor.php';
require_once dirname(__DIR__) . '/lib/AssetSnapshotIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "SKIP: pdo_sqlite unavailable\n"); exit(0); }

function check_raid(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function raid_event(string $server, string $id, string $type, string $at, array $metadata = []): array {
    return ['server_id'=>$server, 'source_event_id'=>$id, 'session_id'=>'s', 'sequence'=>null, 'event_type'=>$type,
        'timestamp_utc'=>$at, 'player_id'=>null, 'player_name'=>null, 'target_player_id'=>null, 'target_player_name'=>null,
        'x'=>null, 'y'=>null, 'z'=>null, 'target_x'=>null, 'target_y'=>null, 'target_z'=>null, 'zone_id'=>null, 'zone_name'=>null,
        'weapon_class'=>null, 'weapon_name'=>null, 'distance'=>null, 'reason'=>null,
        'metadata_json'=>json_encode($metadata ?: new stdClass()), 'synthetic'=>0, 'ingested_at'=>$at];
}
// One damage window as the mod sends it; attackers are [id => name].
function damage_window(SentinelEventStoreDb $store, string $server, string $id, string $assetId, string $scope, string $at, int $hits, float $total, array $attackers): void {
    $list = [];
    foreach ($attackers as $pid => $name) $list[] = ['id'=>(string)$pid, 'name'=>$name];
    $event = raid_event($server, $id, 'base_damage', $at, [
        'asset'=>['id'=>$assetId, 'kind'=>'base', 'class_name'=>'base_cluster', 'state'=>'active', 'identity_scope'=>$scope,
            'owner_status'=>'UNKNOWN', 'owner_player_id'=>'', 'owner_player_name'=>'', 'owner_source'=>'asset_damage_hook'],
        'damage'=>['hits'=>$hits, 'total'=>$total, 'attackers'=>$list, 'ammo'=>[]]]);
    $event['player_id'] = $list[0]['id'] ?? null;
    $event['player_name'] = $list[0]['name'] ?? null;
    check_raid($store->insert($event), "fixture $id stored");
    $store->projectAssetEvent($event);
}

$root = sys_get_temp_dir() . '/sentinel-raid-test-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$store = new SentinelEventStoreDb($root . '/events.sqlite', dirname(__DIR__) . '/migrations/001_events.sql');

// T: territory base, VERIFIED owner P1 with member P2. U: base with no known owner.
file_put_contents($root . '/assets.json', json_encode(['schema_version'=>1, 'session_id'=>'s', 'generated_at'=>'2026-12-10T09:00:00Z',
    'complete'=>true, 'departed'=>[], 'assets'=>[
        ['id'=>'base:territory:1', 'kind'=>'base', 'class_name'=>'base_cluster', 'identity_scope'=>'EXPANSION_TERRITORY', 'state'=>'active',
         'position'=>['x'=>1, 'y'=>0, 'z'=>1], 'owner_status'=>'VERIFIED', 'owner_player_id'=>'P1', 'owner_player_name'=>'Owner',
         'owner_source'=>'expansion_territory', 'territory_member_ids'=>['P1', 'P2']],
        ['id'=>'base:anchor:9', 'kind'=>'base', 'class_name'=>'base_cluster', 'identity_scope'=>'BASE_ANCHOR', 'state'=>'active',
         'position'=>['x'=>2, 'y'=>0, 'z'=>2], 'owner_status'=>'UNKNOWN', 'owner_player_id'=>'', 'owner_player_name'=>'',
         'owner_source'=>'', 'territory_member_ids'=>[]],
    ]]));
(new SentinelAssetSnapshotIngestor($store))->ingestFile('server-a', $root . '/assets.json');

$T = 'base:territory:1';
// Session 1 (10:00-10:05): only the owner and a member -> owner damage.
damage_window($store, 'server-a', 'd1', $T, 'EXPANSION_TERRITORY', '2026-12-10T10:00:30+00:00', 5, 100, ['P1'=>'Owner']);
damage_window($store, 'server-a', 'd2', $T, 'EXPANSION_TERRITORY', '2026-12-10T10:05:00+00:00', 3, 50, ['P2'=>'Member']);
// A window that did no damage (protected base) is not damage at all.
damage_window($store, 'server-a', 'd3', $T, 'EXPANSION_TERRITORY', '2026-12-10T12:00:00+00:00', 40, 0, ['X'=>'Hostile']);
// Session 2 (20:10-20:20, inside the 20:00-20:30 Purge): an outsider -> confirmed raid.
$store->insert(raid_event('server-a', 'p1', 'purge_started', '2026-12-10T20:00:00+00:00'));
$store->insert(raid_event('server-a', 'p2', 'purge_ended', '2026-12-10T20:30:00+00:00'));
damage_window($store, 'server-a', 'd4', $T, 'EXPANSION_TERRITORY', '2026-12-10T20:10:00+00:00', 10, 300, ['X'=>'Hostile']);
damage_window($store, 'server-a', 'd5', $T, 'EXPANSION_TERRITORY', '2026-12-10T20:20:00+00:00', 4, 80, ['P1'=>'Owner', 'X'=>'Hostile']);
// Session 3 (23:50, still within 15 min of "now"): nobody identified -> unconfirmed, ongoing.
damage_window($store, 'server-a', 'd6', $T, 'EXPANSION_TERRITORY', '2026-12-10T23:50:00+00:00', 2, 20, []);
// Same base id on another server must not leak in.
damage_window($store, 'server-b', 'd7', $T, 'EXPANSION_TERRITORY', '2026-12-10T20:15:00+00:00', 9, 999, ['Z'=>'Elsewhere']);
// Unknown-owner base hit by an outsider: shown, but never called a raid.
damage_window($store, 'server-a', 'd8', 'base:anchor:9', 'BASE_ANCHOR', '2026-12-10T10:00:00+00:00', 6, 60, ['X'=>'Hostile']);

$now = '2026-12-10T23:55:00+00:00';
$sessions = $store->baseRaids('server-a', $T, $now);
check_raid(count($sessions) === 3, 'three sessions (15 min gap splits, zero-damage window ignored), got ' . count($sessions));

[$ongoing, $raid, $owner] = $sessions; // newest first
check_raid($raid['classification'] === 'RAID', 'outsider on a verified base is a raid');
check_raid($raid['started_at'] === '2026-12-10T20:10:00+00:00' && $raid['last_activity_at'] === '2026-12-10T20:20:00+00:00', 'raid start and last hit');
check_raid($raid['ended_at'] === '2026-12-10T20:35:00+00:00' && $raid['status'] === 'ended', 'raid ends 15 min after the last hit');
check_raid($raid['hits'] === 14 && abs($raid['damage'] - 380.0) < 0.001, 'raid totals');
check_raid(array_column($raid['attackers'], 'name') === ['Hostile', 'Owner'], 'raid attackers listed once each');
check_raid($raid['during_purge'] === true, 'raid flagged as during the Purge');

check_raid($owner['classification'] === 'OWNER_DAMAGE', 'owner and member only is owner damage');
check_raid($owner['during_purge'] === false, 'morning damage is not during the Purge');
check_raid($owner['hits'] === 8, 'owner session hits');

check_raid($ongoing['status'] === 'ongoing' && $ongoing['ended_at'] === null, 'recent damage is still ongoing');
check_raid($ongoing['classification'] === 'UNCONFIRMED' && $ongoing['unidentified_hits'] === true, 'no identified attacker is unconfirmed');

$unknown = $store->baseRaids('server-a', 'base:anchor:9', $now);
check_raid(count($unknown) === 1 && $unknown[0]['classification'] === 'UNCONFIRMED', 'unknown owner is never a confirmed raid');
check_raid($store->baseRaids('server-a', 'base:missing', $now) === [], 'unknown base has no sessions');
check_raid(count($store->baseRaids('server-b', $T, $now)) === 1, 'server B sees only its own damage');

echo "PASS: raid sessions\n";
