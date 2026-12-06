<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/lib/EventIngestor.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR,"SKIP: pdo_sqlite unavailable\n"); exit(0); }

$root=sys_get_temp_dir().'/sentinel-event-test-'.bin2hex(random_bytes(4));mkdir($root,0700,true);
$db=$root.'/events.sqlite';$source=$root.'/events.json';
$payload=['schema_version'=>2,'session_id'=>'session-a','events'=>[
 ['event_id'=>'session-a-1','sequence'=>1,'timestamp'=>'2026-09-18T10:00:00Z','type'=>'player_connected','player'=>['id'=>'a','name'=>'Alpha']],
 ['event_id'=>'session-a-2','sequence'=>2,'timestamp'=>'2026-09-18T10:01:00Z','type'=>'player_killed','killer'=>['id'=>'a','name'=>'Alpha'],'victim'=>['id'=>'b','name'=>'Bravo'],'distance_m'=>187,'killer_position'=>['x'=>100,'y'=>5,'z'=>200],'victim_position'=>['x'=>250,'y'=>5,'z'=>310]],
 ['event_id'=>'bad','type'=>'player_died']
]];
file_put_contents($source,json_encode($payload));
$store=new SentinelEventStoreDb($db,dirname(__DIR__).'/migrations/001_events.sql');$ingestor=new SentinelEventIngestor($store);
$first=$ingestor->ingestFile('server-a',$source);$second=$ingestor->ingestFile('server-a',$source);$other=$ingestor->ingestFile('server-b',$source);
function check($ok,$message){if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);}}
check($first['inserted']===2&&$first['invalid']===1,'first ingestion counts');
check($second['inserted']===0&&$second['duplicates']===2,'duplicate rejection');
check($store->countEvents('server-a')===2,'server A isolation');check($store->countEvents('server-b')===2,'server B isolation');
$kills=$store->query('server-a',['type'=>'player_killed','limit'=>10]);check(count($kills)===1&&$kills[0]['player_id']==='a'&&$kills[0]['target_player_id']==='b','kill normalisation and filter');
fwrite(STDOUT,"PASS: Event Engine ingestion, deduplication, filtering, malformed-event tolerance, and server isolation\n");
