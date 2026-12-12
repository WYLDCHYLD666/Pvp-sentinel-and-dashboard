<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/EventStore.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDOUT, "SKIP: pdo_sqlite unavailable\n"); exit(0); }
function check_analytics(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function event_row(string $id, string $time, string $killer, string $victim, ?float $distance, ?string $zone, ?string $weapon): array {
    return ['server_id'=>'server-a','source_event_id'=>$id,'session_id'=>'fixture','sequence'=>1,'event_type'=>'player_killed','timestamp_utc'=>$time,'player_id'=>$killer,'player_name'=>strtoupper($killer),'target_player_id'=>$victim,'target_player_name'=>strtoupper($victim),'x'=>100.0,'y'=>0.0,'z'=>200.0,'target_x'=>101.0,'target_y'=>0.0,'target_z'=>201.0,'zone_id'=>$zone,'zone_name'=>$zone,'weapon_class'=>$weapon,'weapon_name'=>$weapon,'distance'=>$distance,'reason'=>null,'metadata_json'=>'{}','synthetic'=>0,'ingested_at'=>$time];
}
$root=sys_get_temp_dir().'/sentinel-analytics-'.bin2hex(random_bytes(4));mkdir($root,0700,true);
$store=new SentinelEventStoreDb($root.'/events.sqlite',dirname(__DIR__).'/migrations/001_events.sql');
$store->insert(event_row('a1','2026-09-29T10:00:00Z','alpha','bravo',300.0,'NWAF','M4A1'));
$store->insert(event_row('a2','2026-09-29T11:00:00Z','alpha','charlie',null,'NWAF',null));
$store->insert(event_row('a3','2026-09-29T12:00:00Z','bravo','alpha',150.0,'VYBOR','AKM'));
$other=event_row('b1','2026-09-29T12:00:00Z','other','victim',999.0,'OTHER','OTHER');$other['server_id']='server-b';$store->insert($other);
$summary=$store->combatSummary('server-a','2026-09-29T12:30:00Z');
check_analytics($summary['kills_today']===3,'server-scoped kills today');check_analytics($summary['longest_pvp_kill']===300.0,'longest kill excludes other server');check_analytics($summary['average_pvp_kill_distance']===225.0,'average distance excludes null');check_analytics($summary['most_active_pvp_zone']['label']==='NWAF','zone aggregate');check_analytics($summary['most_used_weapon']['label']==='AKM','weapon aggregate: a 1-1 tie (M4A1, AKM) goes to the first name alphabetically, like zones');
$series=$store->combatTimeSeries('server-a','24h','2026-09-29T12:30:00Z');check_analytics(count($series['kills'])===3,'hourly aggregate');
$zones=$store->zoneCombat('server-a','2026-09-29T00:00:00Z');check_analytics($zones[0]['zone_name']==='NWAF' && $zones[0]['kills']===2,'zone analytics ordering');
$weapons=$store->weaponCombat('server-a','2026-09-29T00:00:00Z');check_analytics(count($weapons)===3,'weapon analytics preserves unknown');
$player=$store->playerCombat('server-a','alpha','2026-09-29T12:30:00Z');check_analytics($player['kills']===2 && $player['deaths']===1 && $player['kd']===2.0,'player K/D');check_analytics(count($player['recent_combat'])===3,'player recent combat');
$leaders=$store->leaderboards('server-a','2026-09-29T00:00:00Z',10,1);check_analytics($leaders['most_kills'][0]['player_id']==='alpha','leaderboard ordering');
$heat=$store->heatmap('server-a','2026-09-29T00:00:00Z',['kind'=>'kills'],100);check_analytics(count($heat)===3,'heatmap bounds and server isolation');
$rivals=$store->rivalries('server-a','2026-09-29T00:00:00Z');check_analytics(count($rivals)===3,'rivalry aggregation');
fwrite(STDOUT,"PASS: Combat summary, trends, zones, weapons, player profile, leaderboards, heatmap, null handling, rivalries, and server isolation\n");
