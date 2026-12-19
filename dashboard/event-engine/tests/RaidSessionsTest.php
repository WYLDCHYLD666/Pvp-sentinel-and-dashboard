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

// One wall/gate part destroyed, as SentinelPartHits sends it.
function part_destroyed(SentinelEventStoreDb $store, string $server, string $id, string $assetId, string $at, string $part, string $kind, string $evidence, array $attackers): void {
    $list = [];
    foreach ($attackers as $pid => $name) $list[] = ['id'=>(string)$pid, 'name'=>$name];
    $event = raid_event($server, $id, 'base_object_destroyed', $at, [
        'asset'=>['id'=>$assetId, 'kind'=>'base', 'class_name'=>'base_cluster', 'state'=>'active', 'identity_scope'=>'EXPANSION_TERRITORY',
            'owner_status'=>'UNKNOWN', 'owner_player_id'=>'', 'owner_player_name'=>'', 'owner_source'=>'asset_damage_hook'],
        'damage'=>['part'=>$part, 'part_kind'=>$kind, 'object_class'=>'Fence', 'attacker_evidence'=>$evidence,
            'seconds_since_hit'=>$evidence === 'last_hit' ? 2 : -1, 'attackers'=>$list, 'ammo'=>[]]]);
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

// Parts destroyed: a gate inside the Purge raid; a wall broken with no hit on record (decay/fire) in the
// morning owner session; and an outsider breaking a wall at 06:00 with no damage window at all.
part_destroyed($store, 'server-a', 'x1', $T, '2026-12-10T20:18:00+00:00', 'wall_gate', 'gate', 'last_hit', ['X'=>'Hostile']);
part_destroyed($store, 'server-a', 'x2', $T, '2026-12-10T10:04:00+00:00', 'wall_wood_up', 'wall', 'unknown', []);
part_destroyed($store, 'server-a', 'x3', $T, '2026-12-10T06:00:00+00:00', 'wall_metal_up', 'wall', 'player_action', ['Y'=>'Breaker']);
// A whole-object kill from the older hook carries no part, so it is not a part destroyed.
$old = raid_event('server-a', 'x4', 'base_object_destroyed', '2026-12-10T08:00:00+00:00', ['asset'=>['id'=>$T, 'kind'=>'base', 'state'=>'active']]);
$store->insert($old); $store->projectAssetEvent($old);

$now = '2026-12-10T23:55:00+00:00';
$sessions = $store->baseRaids('server-a', $T, $now);
check_raid(count($sessions) === 4, 'four sessions (15 min gap splits, zero-damage window and partless kill ignored), got ' . count($sessions));

[$ongoing, $raid, $owner, $breakIn] = $sessions; // newest first
check_raid($raid['parts_destroyed'] === ['gate'=>1], 'raid counts the gate destroyed');
check_raid($raid['destroyed'] === [['at'=>'2026-12-10T20:18:00+00:00', 'part'=>'wall_gate', 'kind'=>'gate', 'by'=>'Hostile', 'evidence'=>'last_hit']], 'gate destroyed lists who and how known');
check_raid($raid['hits'] === 14 && $raid['last_activity_at'] === '2026-12-10T20:20:00+00:00', 'a part destroyed adds no hits');
check_raid($owner['parts_destroyed'] === ['wall'=>1] && $owner['destroyed'][0]['by'] === null, 'a wall broken with no attacker on record has no attacker');
check_raid($owner['classification'] === 'UNCONFIRMED', 'an unexplained wall loss makes owner damage unconfirmed');
check_raid($breakIn['classification'] === 'RAID' && $breakIn['hits'] === 0 && $breakIn['parts_destroyed'] === ['wall'=>1], 'outsider breaking a wall alone is a raid');
check_raid(array_column($breakIn['attackers'], 'name') === ['Breaker'], 'wall breaker is an attacker');
check_raid($raid['classification'] === 'RAID', 'outsider on a verified base is a raid');
check_raid($raid['started_at'] === '2026-12-10T20:10:00+00:00' && $raid['last_activity_at'] === '2026-12-10T20:20:00+00:00', 'raid start and last hit');
check_raid($raid['ended_at'] === '2026-12-10T20:35:00+00:00' && $raid['status'] === 'ended', 'raid ends 15 min after the last hit');
check_raid($raid['hits'] === 14 && abs($raid['damage'] - 380.0) < 0.001, 'raid totals');
check_raid(array_column($raid['attackers'], 'name') === ['Hostile', 'Owner'], 'raid attackers listed once each');
check_raid($raid['during_purge'] === true, 'raid flagged as during the Purge');

check_raid($owner['during_purge'] === false, 'morning damage is not during the Purge');
check_raid($owner['hits'] === 8, 'owner session hits');

check_raid($ongoing['status'] === 'ongoing' && $ongoing['ended_at'] === null, 'recent damage is still ongoing');
check_raid($ongoing['classification'] === 'UNCONFIRMED' && $ongoing['unidentified_hits'] === true, 'no identified attacker is unconfirmed');
check_raid($ongoing['parts_destroyed'] === [] && $ongoing['destroyed'] === [], 'no parts destroyed is empty');

$unknown = $store->baseRaids('server-a', 'base:anchor:9', $now);
check_raid(count($unknown) === 1 && $unknown[0]['classification'] === 'UNCONFIRMED', 'unknown owner is never a confirmed raid');
check_raid($store->baseRaids('server-a', 'base:missing', $now) === [], 'unknown base has no sessions');
check_raid(count($store->baseRaids('server-b', $T, $now)) === 1, 'server B sees only its own damage');

// Server-wide list for the Raids tab: both bases on server A, newest first, base attached; older than the window left out.
$recent = $store->recentRaids('server-a', $now);
check_raid(count($recent) === 5, 'recent raids: 4 on the territory base + 1 on the anchor base, got ' . count($recent));
check_raid($recent[0]['status'] === 'ongoing' && $recent[0]['base']['asset_id'] === $T, 'newest raid first, with its base');
check_raid($recent[0]['base']['x'] == 1 && $recent[0]['base']['owner_status'] === 'VERIFIED', 'base position and owner attached');
check_raid(in_array('base:anchor:9', array_column(array_column($recent, 'base'), 'asset_id'), true), 'unknown-owner base listed too');
check_raid($store->recentRaids('server-a', '2026-12-20T00:00:00+00:00', 7) === [], 'raids older than the window are left out');
check_raid(count($store->recentRaids('server-b', $now)) === 1, 'server B lists only its own raids');

echo "PASS: raid sessions\n";
