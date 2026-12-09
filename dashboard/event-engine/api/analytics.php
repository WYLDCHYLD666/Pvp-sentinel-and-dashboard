<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__) . '/lib/EventStore.php';

function analytics_reply(int $status, array $body): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit; }
function analytics_range(string $value): string { return in_array($value, ['24h','7d','30d','all'], true) ? $value : '24h'; }
function analytics_from(string $range, string $now): string { $seconds=['24h'=>86400,'7d'=>604800,'30d'=>2592000]; return $range==='all' ? '1970-01-01T00:00:00Z' : gmdate('c', strtotime($now)-$seconds[$range]); }

$authBootstrap=getenv('SENTINEL_EVENT_AUTH_BOOTSTRAP');
if (!$authBootstrap || !is_file($authBootstrap)) analytics_reply(503,['ok'=>false,'error'=>'Analytics is disabled until dashboard authentication is configured.']);
require_once $authBootstrap;
if (!function_exists('sentinel_authorize_server')) analytics_reply(503,['ok'=>false,'error'=>'Analytics authorization adapter is unavailable.']);
$serverId=preg_replace('/[^A-Za-z0-9_-]/','',(string)($_GET['server']??''));
if ($serverId==='' || !sentinel_authorize_server($serverId,'events.read')) analytics_reply(403,['ok'=>false,'error'=>'You are not authorised to access this server.']);

try {
    $store=new SentinelEventStoreDb(getenv('SENTINEL_EVENT_DB') ?: dirname(__DIR__).'/storage/events.sqlite', dirname(__DIR__).'/migrations/001_events.sql');
    $action=strtolower(trim((string)($_GET['action']??'summary'))); $range=analytics_range((string)($_GET['range']??'24h')); $now=gmdate('c'); $from=analytics_from($range,$now);
    if ($action==='summary') $data=$store->combatSummary($serverId,$now);
    elseif ($action==='timeseries') $data=$store->combatTimeSeries($serverId,$range==='all'?'30d':$range,$now);
    elseif ($action==='zones') $data=$store->zoneCombat($serverId,$from,(int)($_GET['limit']??20));
    elseif ($action==='weapons') $data=$store->weaponCombat($serverId,$from,(int)($_GET['limit']??20));
    elseif ($action==='leaderboards') $data=$store->leaderboards($serverId,$from,(int)($_GET['limit']??10),max(1,min(20,(int)($_GET['minimum_deaths']??3))));
    elseif ($action==='heatmap') $data=$store->heatmap($serverId,$from,['kind'=>(string)($_GET['kind']??'kills'),'zone'=>trim((string)($_GET['zone']??'')),'weapon'=>trim((string)($_GET['weapon']??'')),'player'=>trim((string)($_GET['player']??''))],(int)($_GET['limit']??500));
    elseif ($action==='rivalries') $data=$store->rivalries($serverId,$from,(int)($_GET['limit']??50));
    elseif ($action==='enforcement') $data=$store->enforcement($serverId,$from,(int)($_GET['limit']??20));
    else analytics_reply(400,['ok'=>false,'error'=>'Unsupported analytics action.']);
    analytics_reply(200,['ok'=>true,'data'=>$data,'meta'=>['server_id'=>$serverId,'action'=>$action,'range'=>$range]]);
} catch (InvalidArgumentException $error) { analytics_reply(400,['ok'=>false,'error'=>$error->getMessage()]); }
catch (Throwable $error) { error_log('[Sentinel Analytics] '.$error->getMessage()); analytics_reply(500,['ok'=>false,'error'=>'Analytics storage is temporarily unavailable.']); }
