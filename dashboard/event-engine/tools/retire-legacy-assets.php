<?php
declare(strict_types=1);

/*
 * Deletes base/vehicle projection rows that were keyed by legacy, unstable IDs
 * (identity_scope PERSISTED_SENTINEL_REGISTRY or SESSION_RUNTIME_OR_POSITIONAL),
 * together with their evidence and activity rows. Events are never touched, so
 * history stays in the events table. CLI only. Prints counts only.
 *
 *   php tools/retire-legacy-assets.php <database.sqlite> [--server=<id>] [--dry-run]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/EventStore.php';

$database = $argv[1] ?? '';
if ($database === '' || !is_file($database)) {
    fwrite(STDERR, "usage: php tools/retire-legacy-assets.php <database.sqlite> [--server=<id>] [--dry-run]\n");
    exit(2);
}
$dryRun = in_array('--dry-run', $argv, true);
$serverId = null;
foreach ($argv as $arg) {
    if (strpos($arg, '--server=') === 0) {
        $serverId = substr($arg, 9);
    }
}

$pdo = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$sql = 'SELECT server_id, asset_id, asset_kind, metadata_json FROM intelligence_assets';
$params = [];
if ($serverId !== null) {
    $sql .= ' WHERE server_id=:server_id';
    $params['server_id'] = $serverId;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$legacy = [];
$counts = [];
foreach ($stmt->fetchAll() as $row) {
    $metadata = json_decode((string)$row['metadata_json'], true);
    $scope = is_array($metadata) ? (string)($metadata['identity_scope'] ?? '') : '';
    if (!SentinelEventStoreDb::isLegacyScope($scope)) {
        continue;
    }
    $legacy[] = $row;
    $key = $row['server_id'] . '.' . $row['asset_kind'];
    $counts[$key] = ($counts[$key] ?? 0) + 1;
}

if (!$dryRun && $legacy !== []) {
    $pdo->beginTransaction();
    foreach (['intelligence_asset_activity', 'intelligence_asset_evidence', 'intelligence_assets'] as $table) {
        $delete = $pdo->prepare("DELETE FROM $table WHERE server_id=:server_id AND asset_id=:asset_id");
        foreach ($legacy as $row) {
            $delete->execute(['server_id' => $row['server_id'], 'asset_id' => $row['asset_id']]);
        }
    }
    $pdo->commit();
}

fwrite(STDOUT, json_encode(['dry_run' => $dryRun, 'legacy_rows' => count($legacy), 'by_server_kind' => $counts], JSON_UNESCAPED_SLASHES) . PHP_EOL);
