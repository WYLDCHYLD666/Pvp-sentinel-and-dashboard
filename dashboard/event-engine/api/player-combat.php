<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__) . '/lib/EventStore.php';
function player_combat_reply(int $status, array $body): void { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit; }
$authBootstrap=getenv('SENTINEL_EVENT_AUTH_BOOTSTRAP');
if (!$authBootstrap || !is_file($authBootstrap)) player_combat_reply(503,['ok'=>false,'error'=>'Player intelligence is disabled until dashboard authentication is configured.']);
require_once $authBootstrap;
if (!function_exists('sentinel_authorize_server')) player_combat_reply(503,['ok'=>false,'error'=>'Player intelligence authorization adapter is unavailable.']);
$serverId=preg_replace('/[^A-Za-z0-9_-]/','',(string)($_GET['server']??''));$playerId=trim((string)($_GET['player']??''));
if ($serverId==='' || $playerId==='' || strlen($playerId)>256 || !sentinel_authorize_server($serverId,'events.read')) player_combat_reply(403,['ok'=>false,'error'=>'You are not authorised to access this player.']);
try {$store=new SentinelEventStoreDb(getenv('SENTINEL_EVENT_DB') ?: dirname(__DIR__).'/storage/events.sqlite',dirname(__DIR__).'/migrations/001_events.sql');player_combat_reply(200,['ok'=>true,'data'=>$store->playerCombat($serverId,$playerId,gmdate('c'))]);}
catch (Throwable $error) { error_log('[Sentinel Player Combat] '.$error->getMessage()); player_combat_reply(500,['ok'=>false,'error'=>'Player intelligence is temporarily unavailable.']); }
