<?php
declare(strict_types=1);

/*
 * Rebuild the base/vehicle intelligence tables from events already stored
 * (2026-12-06). CLI only. Safe to run more than once.
 *
 *   php reproject-assets.php --dry-run            count candidate events, change nothing
 *   php reproject-assets.php                      all servers
 *   php reproject-assets.php srv-1786651891729    one server
 *
 * Needs PHP 7.4+ CLI (same as the dashboard). Prints counts only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$args = array_slice($argv, 1);
$dryRun = false;
if (($args[0] ?? '') === '--dry-run') {
    $dryRun = true;
    array_shift($args);
}
$serverId = $args[0] ?? null;
if ($serverId !== null && !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $serverId)) {
    fwrite(STDERR, "Usage: php reproject-assets.php [--dry-run] [server-id]\n");
    exit(2);
}

$siteRoot = dirname(__DIR__, 3);
$webEnv = $siteRoot . '/dashboard-auth/.private/web-env.php';
if (is_file($webEnv)) {
    require_once $webEnv;
}
$eventDb = (string)getenv('SENTINEL_EVENT_DB');
if ($eventDb === '' || !is_file($eventDb)) {
    fwrite(STDERR, "SENTINEL_EVENT_DB is not set or the event database does not exist.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/lib/EventStore.php';
$store = new SentinelEventStoreDb($eventDb, dirname(__DIR__) . '/migrations/001_events.sql');
$result = $store->reprojectAssets($serverId, $dryRun);
fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
foreach (['default', 'srv-1786651891729', 'srv-1792845814958'] as $id) {
    if ($serverId !== null && $id !== $serverId) {
        continue;
    }
    fwrite(STDOUT, $id . ' assets: ' . json_encode($store->countAssets($id)) . PHP_EOL);
}
exit($result['errors'] > 0 ? 1 : 0);
