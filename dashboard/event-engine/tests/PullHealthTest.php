<?php
declare(strict_types=1);

/*
 * Event-pull health (2026-12-12): the map telemetry stayed "Healthy" for 19 h while every event
 * pull failed. CLI only.   php tests/PullHealthTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/PullHealth.php';

function check_pull(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
$now = 1765544400; // 2025-12-12T13:00:00Z; only differences matter

$h = sentinel_pull_health(null, null, $now);
check_pull($h['state'] === 'none' && $h['last_pull_at'] === null && $h['age_seconds'] === null, 'never pulled is none');
// The error log is shared by every server's pulls, so a server that never pulled is not set up, not failing.
check_pull(sentinel_pull_health(null, $now - 10, $now)['state'] === 'none', 'never pulled is none even with an error logged');

$h = sentinel_pull_health($now - 60, null, $now);
check_pull($h['state'] === 'ok' && $h['age_seconds'] === 60 && $h['last_pull_at'] === gmdate('c', $now - 60), 'pulled a minute ago is ok');
check_pull(sentinel_pull_health($now - 300, null, $now)['state'] === 'ok', 'exactly 5 minutes is still ok');
check_pull(sentinel_pull_health($now - 301, null, $now)['state'] === 'stale', 'over 5 minutes is stale');
check_pull(sentinel_pull_health($now - 68400, null, $now)['state'] === 'stale', 'the 19-hour outage is stale');

// The error log only counts if it was written after the last good pull.
check_pull(sentinel_pull_health($now - 60, $now - 3600, $now)['state'] === 'ok', 'an old error before a good pull is ignored');
check_pull(sentinel_pull_health($now - 600, $now - 30, $now)['state'] === 'failing', 'an error after the last pull is failing');
check_pull(sentinel_pull_health($now - 60, $now - 60, $now)['state'] === 'ok', 'error and pull in the same second is not failing');
check_pull(sentinel_pull_health($now - 60, $now - 55, $now)['state'] === 'ok', 'a warning just after a good pull a minute ago is not failing');
check_pull(sentinel_pull_health($now - 120, $now - 60, $now)['state'] === 'failing', 'an error and no good pull for 2 minutes is failing');
check_pull(sentinel_pull_health($now + 5, null, $now)['age_seconds'] === 0, 'clock skew never gives a negative age');

echo "PASS: pull health\n";
