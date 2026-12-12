<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__) . '/lib/EventStore.php';

function event_reply(int $status, array $body): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit; }

$authBootstrap=getenv('SENTINEL_EVENT_AUTH_BOOTSTRAP');
if (!$authBootstrap || !is_file($authBootstrap)) event_reply(503,['ok'=>false,'error'=>'Event API is disabled until dashboard authentication is configured.']);
require_once $authBootstrap;
if (!function_exists('sentinel_authorize_server')) event_reply(503,['ok'=>false,'error'=>'Event API authorization adapter is unavailable.']);

$serverId=preg_replace('/[^A-Za-z0-9_-]/','',(string)($_GET['server']??''));
if ($serverId==='' || !sentinel_authorize_server($serverId,'events.read')) event_reply(403,['ok'=>false,'error'=>'You are not authorised to access this server.']);

// Event-pull health: times only, never the error text.
if ((string)($_GET['action']??'')==='pull-health') {
    require_once dirname(__DIR__).'/lib/PullHealth.php';
    $private=dirname(__DIR__,3).'/dashboard-auth/.private';
    event_reply(200,['ok'=>true,'data'=>sentinel_pull_health(sentinel_file_time("$private/event-source/$serverId/events.json"),sentinel_file_time("$private/pull-events-errors.log"),time())]);
}

try {
    $store=new SentinelEventStoreDb(
        getenv('SENTINEL_EVENT_DB') ?: dirname(__DIR__).'/storage/events.sqlite',
        dirname(__DIR__).'/migrations/001_events.sql'
    );
    $filters=[
        'type'=>strtolower(trim((string)($_GET['type']??''))),
        'player'=>trim((string)($_GET['player']??'')),
        'from'=>trim((string)($_GET['from']??'')),
        'to'=>trim((string)($_GET['to']??'')),
        'limit'=>(int)($_GET['limit']??50),
        'offset'=>(int)($_GET['offset']??0),
    ];
    event_reply(200,['ok'=>true,'data'=>['events'=>$store->query($serverId,$filters),'pagination'=>['limit'=>max(1,min(200,$filters['limit'])),'offset'=>max(0,$filters['offset'])]]]);
} catch (Throwable $error) {
    error_log('[Sentinel Event Engine] '.$error->getMessage());
    event_reply(500,['ok'=>false,'error'=>'Event storage is temporarily unavailable.']);
}
