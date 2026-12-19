<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__) . '/lib/EventStore.php';

function intelligence_reply(int $status, array $body): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit; }

$authBootstrap = getenv('SENTINEL_EVENT_AUTH_BOOTSTRAP');
if (!$authBootstrap || !is_file($authBootstrap)) intelligence_reply(503, ['ok'=>false, 'error'=>'Intelligence API is disabled until dashboard authentication is configured.']);
require_once $authBootstrap;
if (!function_exists('sentinel_authorize_server')) intelligence_reply(503, ['ok'=>false, 'error'=>'Intelligence API authorization adapter is unavailable.']);

$serverId = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['server'] ?? ''));
$kind = strtolower(trim((string)($_GET['kind'] ?? '')));
$action = strtolower(trim((string)($_GET['action'] ?? 'list')));
if ($serverId === '' || !sentinel_authorize_server($serverId, 'events.read')) intelligence_reply(403, ['ok'=>false, 'error'=>'You are not authorised to access this server.']);
if (!in_array($kind, ['base', 'vehicle'], true)) intelligence_reply(400, ['ok'=>false, 'error'=>'A supported intelligence kind is required.']);

try {
    $store = new SentinelEventStoreDb(getenv('SENTINEL_EVENT_DB') ?: dirname(__DIR__).'/storage/events.sqlite', dirname(__DIR__).'/migrations/001_events.sql');
    if ($action === 'list') {
        intelligence_reply(200, ['ok'=>true, 'data'=>['assets'=>$store->listAssets($serverId, $kind, ['status'=>$_GET['owner_status'] ?? '', 'state'=>$_GET['state'] ?? '', 'owner'=>$_GET['owner'] ?? '', 'limit'=>(int)($_GET['limit'] ?? 50)])]]);
    }
    if ($action === 'recent_raids' && $kind === 'base') intelligence_reply(200, ['ok'=>true, 'data'=>['raids'=>$store->recentRaids($serverId, gmdate('c'), (int)($_GET['days'] ?? 7), (int)($_GET['limit'] ?? 50))]]);
    if ($action === 'paths' && $kind === 'vehicle') intelligence_reply(200, ['ok'=>true, 'data'=>['paths'=>$store->vehiclePaths($serverId, gmdate('c'))]]);
    $assetId = trim((string)($_GET['asset'] ?? ''));
    $asset = $store->asset($serverId, $assetId);
    if ($asset === null || $asset['asset_kind'] !== $kind) intelligence_reply(404, ['ok'=>false, 'error'=>'Intelligence asset not found.']);
    if ($action === 'detail') intelligence_reply(200, ['ok'=>true, 'data'=>['asset'=>$asset]]);
    if ($action === 'activity') intelligence_reply(200, ['ok'=>true, 'data'=>['asset'=>$asset, 'activity'=>$store->assetActivity($serverId, $assetId, (int)($_GET['limit'] ?? 50))]]);
    if ($action === 'history' && $kind === 'vehicle') intelligence_reply(200, ['ok'=>true, 'data'=>['history'=>$store->vehicleHistory($serverId, $assetId, (int)($_GET['limit'] ?? 100))]]);
    if ($action === 'raids' && $kind === 'base') intelligence_reply(200, ['ok'=>true, 'data'=>['raids'=>$store->baseRaids($serverId, $assetId, gmdate('c'), (int)($_GET['limit'] ?? 20))]]);
    intelligence_reply(400, ['ok'=>false, 'error'=>'Unsupported intelligence action.']);
} catch (Throwable $error) {
    error_log('[Sentinel Intelligence] '.$error->getMessage());
    intelligence_reply(500, ['ok'=>false, 'error'=>'Intelligence storage is temporarily unavailable.']);
}
