<?php
declare(strict_types=1);

/*
 * Event-pull health (2026-12-12). The host's cron runs api/pull-events.php every minute; it rewrites
 * event-source/<server>/events.json on success and appends to pull-events-errors.log on failure.
 * Times are Unix seconds (file modification times), or null when the file does not exist.
 *   none    - never pulled (server not set up yet); the error log is shared, so it does not count here
 *   failing - an error was logged after the last good pull, and that pull is over 90 s old
 *   stale   - no good pull for more than 5 minutes
 *   ok      - otherwise
 */
const SENTINEL_PULL_STALE_SECONDS = 300;
const SENTINEL_PULL_FAILING_SECONDS = 90;

function sentinel_pull_health(?int $lastPull, ?int $lastError, int $now): array
{
    $state = 'ok';
    if ($lastPull === null) $state = 'none';
    // The cron runs every minute, so a good pull over 90 s old means the latest run did not succeed;
    // an error written just after a good pull is only a warning.
    elseif ($lastError !== null && $lastError > $lastPull && $now - $lastPull > SENTINEL_PULL_FAILING_SECONDS) $state = 'failing';
    elseif ($now - $lastPull > SENTINEL_PULL_STALE_SECONDS) $state = 'stale';
    return [
        'state' => $state,
        'last_pull_at' => $lastPull === null ? null : gmdate('c', $lastPull),
        'age_seconds' => $lastPull === null ? null : max(0, $now - $lastPull),
    ];
}

// File modification time, or null if the file is missing.
function sentinel_file_time(string $path): ?int
{
    clearstatcache(true, $path);
    $time = is_file($path) ? filemtime($path) : false;
    return $time === false ? null : $time;
}
