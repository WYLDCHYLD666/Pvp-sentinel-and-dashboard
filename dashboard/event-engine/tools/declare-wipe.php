<?php
declare(strict_types=1);

/*
 * Declares that a game server was wiped at a given time (2026-12-12). Every base and vehicle first
 * seen before then is kept under "<id>@wipe-YYYYMMDD-HHMM" and marked removed, with its history;
 * a server_wiped event goes on the timeline. Run once per wipe; repeating it changes nothing.
 * CLI only. Prints counts only.
 *
 *   php tools/declare-wipe.php <database.sqlite> --server=<id> --at=<UTC time, e.g. 2026-12-12T12:58:00Z> [--dry-run]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventStore.php';

$database = $argv[1] ?? '';
$options = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--(server|at)=(.+)$/', $arg, $m)) $options[$m[1]] = $m[2];
}
if ($database === '' || !is_file($database) || !isset($options['server'], $options['at'])
    || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $options['server']) || strtotime($options['at']) === false) {
    fwrite(STDERR, "usage: php tools/declare-wipe.php <database.sqlite> --server=<id> --at=<UTC time> [--dry-run]\n");
    exit(2);
}
// A wipe in the future would retire everything seen from now until then.
if (strtotime($options['at']) > time()) {
    fwrite(STDERR, "The wipe time is in the future.\n");
    exit(2);
}

$store = new SentinelEventStoreDb($database, dirname(__DIR__) . '/migrations/001_events.sql');
$result = $store->declareWipe($options['server'], $options['at'], in_array('--dry-run', $argv, true));
$result['by_kind'] = $store->countAssets($options['server']);
fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
