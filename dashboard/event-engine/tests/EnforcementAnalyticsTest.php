<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/EventStore.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDOUT, "SKIP: pdo_sqlite unavailable\n"); exit(0); }
function check_enforcement(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function rule_row(string $id, string $time, string $type, string $player, string $zone, string $reason, string $server = 'server-a'): array {
    return ['server_id'=>$server,'source_event_id'=>$id,'session_id'=>'fixture','sequence'=>1,'event_type'=>$type,'timestamp_utc'=>$time,'player_id'=>$player,'player_name'=>strtoupper($player),'target_player_id'=>null,'target_player_name'=>null,'x'=>1.0,'y'=>0.0,'z'=>2.0,'target_x'=>null,'target_y'=>null,'target_z'=>null,'zone_id'=>$zone===''?null:$zone,'zone_name'=>$zone===''?null:$zone,'weapon_class'=>null,'weapon_name'=>null,'distance'=>null,'reason'=>$reason,'metadata_json'=>'{}','synthetic'=>0,'ingested_at'=>$time];
}
$root=sys_get_temp_dir().'/sentinel-enforcement-'.bin2hex(random_bytes(4));mkdir($root,0700,true);
$store=new SentinelEventStoreDb($root.'/events.sqlite',dirname(__DIR__).'/migrations/001_events.sql');
$store->insert(rule_row('w1','2026-12-09T18:00:00Z','rule_warning_1','alpha','Green Mountain','victim=BRAVO ammo=Melee'));
$store->insert(rule_row('w2','2026-12-09T18:00:02Z','rule_warning_2','alpha','Green Mountain','victim=BRAVO ammo=Melee'));
$store->insert(rule_row('k1','2026-12-09T18:00:04Z','rule_kick','alpha','Green Mountain','victim=BRAVO ammo=Melee'));
$store->insert(rule_row('w3','2026-12-09T18:05:00Z','rule_warning_1','charlie','','victim=ALPHA ammo=Bullet_556x45'));
$store->insert(rule_row('p1','2026-12-09T18:10:00Z','purge_started','','','Weekend Purge'));
$store->insert(rule_row('x1','2026-12-09T18:11:00Z','player_killed','alpha','NWAF',''));
$store->insert(rule_row('old','2026-12-01T18:00:00Z','rule_kick','alpha','Green Mountain','too old'));
$store->insert(rule_row('b1','2026-12-09T18:00:00Z','rule_kick','other','OTHER','other server','server-b'));

$e=$store->enforcement('server-a','2026-12-09T00:00:00Z');
check_enforcement($e['warnings']===3,'warnings count both warning levels in range only');
check_enforcement($e['kicks']===1,'kicks are server-scoped and range-scoped');
check_enforcement($e['offenders'][0]['player_id']==='alpha' && $e['offenders'][0]['warnings']===2 && $e['offenders'][0]['kicks']===1,'offender ranking');
check_enforcement($e['zones'][0]['zone_name']==='Green Mountain' && $e['zones'][0]['count']===3,'zone ranking');
check_enforcement(in_array('Unknown',array_column($e['zones'],'zone_name'),true),'missing zone shown as Unknown');
check_enforcement(count($e['recent'])===5 && $e['recent'][0]['event_type']==='purge_started','recent includes purge events, newest first, no kills');
check_enforcement($e['last_purge']['event_type']==='purge_started','last purge event');
fwrite(STDOUT,"PASS: Enforcement warnings, kicks, offenders, zones, recent events, Purge history and server isolation\n");
