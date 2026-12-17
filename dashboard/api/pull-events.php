<?php
declare(strict_types=1);

/*
 * CLI-only durable Event Engine puller.
 *
 * Reuses the encrypted connection record managed by server-connection.php.
 * It deliberately has no HTTP entry point and never prints credentials.
 *
 * With a second argument (a Unix time, 2026-12-16) it only refreshes assets.json, every 10 seconds until
 * then, so vehicle positions arrive faster than the once-a-minute cron. Failures there stay quiet: the
 * normal pull reports them each minute.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const SENTINEL_MAX_EVENT_BYTES = 10485760;
const SENTINEL_POSITION_SECONDS = 10;

function fail(string $message, int $exitCode = 1): void
{
    fwrite(STDERR, "Event pull failed: {$message}\n");
    exit($exitCode);
}

function serverIdFromArgs(array $argv): string
{
    if (count($argv) < 2 || count($argv) > 3 || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $argv[1]) || !ctype_digit($argv[2] ?? '0')) {
        fail('Usage: php pull-events.php <server-id> [positions-until]', 2);
    }
    return $argv[1];
}

function loadEnvironment(string $dashboardRoot): void
{
    $environment = $dashboardRoot . '/dashboard-auth/.private/web-env.php';
    if (!is_file($environment)) {
        fail('Protected dashboard environment is unavailable.');
    }
    require $environment;
}

function connectionStorage(string $dashboardRoot): string
{
    return $dashboardRoot . '/dashboard/api/storage';
}

function connectionKey(string $storage): string
{
    $keyFile = $storage . '/.connection.key';
    $key = @file_get_contents($keyFile);
    if ($key === false || strlen($key) !== 32) {
        fail('The encrypted dashboard connection key is unavailable.');
    }
    return $key;
}

function decryptPassword(array $record, string $key): string
{
    $encoded = (string)($record['password_encrypted'] ?? '');
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29 || !function_exists('openssl_decrypt')) {
        fail('The stored dashboard password cannot be decrypted.');
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if (!is_string($plain) || $plain === '') {
        fail('The stored dashboard password cannot be decrypted.');
    }
    return $plain;
}

function loadConnection(string $dashboardRoot, string $serverId): array
{
    $storage = connectionStorage($dashboardRoot);
    $file = $storage . '/server-connection-' . $serverId . '.json';
    $raw = @file_get_contents($file);
    $record = $raw === false ? null : json_decode($raw, true);
    if (!is_array($record)) {
        fail('No saved dashboard connection exists for this server.');
    }
    foreach (['provider', 'host', 'port', 'username', 'remotePath'] as $field) {
        if (empty($record[$field])) {
            fail('The saved dashboard connection is incomplete.');
        }
    }
    $record['password'] = decryptPassword($record, connectionKey($storage));
    return $record;
}

function sourcePath(string $dashboardRoot, string $serverId): string
{
    $directory = $dashboardRoot . '/dashboard-auth/.private/event-source/' . $serverId;
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        fail('Unable to create the protected event-source directory.');
    }
    @chmod($directory, 0700);
    return $directory . '/events.json';
}

function remoteEventsPath(array $connection): string
{
    return rtrim((string)$connection['remotePath'], '/') . '/events.json';
}

function validateEventFile(string $file): void
{
    $size = @filesize($file);
    if ($size === false || $size < 2 || $size > SENTINEL_MAX_EVENT_BYTES) {
        fail('The downloaded events file has an invalid size.');
    }
    $payload = json_decode((string)@file_get_contents($file), true);
    if (!is_array($payload) || (int)($payload['schema_version'] ?? 0) !== 2 || !is_array($payload['events'] ?? null)) {
        fail('The downloaded events file is not valid Sentinel schema-version-2 JSON.');
    }
}

// Copies one remote file to $temporary. Throws RuntimeException on any failure
// so callers decide whether the failure is fatal (events) or not (assets).
function fetchRemoteFile(array $connection, string $remotePath, string $temporary): void
{
    $provider = (string)$connection['provider'];
    if ($provider === 'generic-sftp') {
        if (!function_exists('ssh2_connect')) throw new RuntimeException('SFTP is unavailable because PHP ssh2 is not installed.');
        $session = @ssh2_connect((string)$connection['host'], (int)$connection['port']);
        if ($session === false || !@ssh2_auth_password($session, (string)$connection['username'], (string)$connection['password'])) throw new RuntimeException('Could not authenticate to game-server SFTP storage.');
        $sftp = @ssh2_sftp($session);
        $source = $sftp === false ? false : @fopen('ssh2.sftp://' . (int)$sftp . $remotePath, 'rb');
        $target = $source === false ? false : @fopen($temporary, 'wb');
        if ($source === false || $target === false || stream_copy_to_stream($source, $target, SENTINEL_MAX_EVENT_BYTES + 1) === false) throw new RuntimeException('Could not download ' . basename($remotePath) . ' from the game server.');
        fclose($source);
        fclose($target);
        return;
    }
    $ftp = $provider === 'generic-ftps' && function_exists('ftp_ssl_connect')
        ? @ftp_ssl_connect((string)$connection['host'], (int)$connection['port'], 20)
        : @ftp_connect((string)$connection['host'], (int)$connection['port'], 20);
    if ($ftp === false || !@ftp_login($ftp, (string)$connection['username'], (string)$connection['password'])) throw new RuntimeException('Could not authenticate to game-server file storage.');
    try {
        @ftp_pasv($ftp, true);
        $size = @ftp_size($ftp, $remotePath);
        if ($size > SENTINEL_MAX_EVENT_BYTES) throw new RuntimeException('Remote ' . basename($remotePath) . ' exceeds the size limit.');
        $target = @fopen($temporary, 'wb');
        if ($target === false || !@ftp_fget($ftp, $target, $remotePath, FTP_BINARY)) throw new RuntimeException('Could not download ' . basename($remotePath) . ' from the game server.');
        fclose($target);
    } finally {
        ftp_close($ftp);
    }
}

function downloadEvents(array $connection, string $destination): void
{
    $temporary = $destination . '.' . bin2hex(random_bytes(6)) . '.tmp';
    try {
        try {
            fetchRemoteFile($connection, remoteEventsPath($connection), $temporary);
        } catch (RuntimeException $e) {
            fail($e->getMessage());
        }
        validateEventFile($temporary);
        if (!@rename($temporary, $destination)) fail('Could not publish the validated events file.');
        @chmod($destination, 0600);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

// Block 1: assets.json sits next to events.json. Mods before 0.11 (or with
// asset_capture_v1_enabled off) do not write it, so a missing remote file is
// not an error: the pull still ingests events and reports assets as skipped.
function downloadAssets(array $connection, string $destination): bool
{
    $temporary = $destination . '.' . bin2hex(random_bytes(6)) . '.tmp';
    try {
        fetchRemoteFile($connection, rtrim((string)$connection['remotePath'], '/') . '/assets.json', $temporary);
        if (!@rename($temporary, $destination)) return false;
        @chmod($destination, 0600);
        return true;
    } catch (RuntimeException $e) {
        return false;
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

$serverId = serverIdFromArgs($argv);
$dashboardRoot = dirname(__DIR__, 2);
loadEnvironment($dashboardRoot);
$eventDb = (string)getenv('SENTINEL_EVENT_DB');
if ($eventDb === '') fail('The protected event database location is unavailable.');

require_once $dashboardRoot . '/dashboard/event-engine/lib/EventIngestor.php';
require_once $dashboardRoot . '/dashboard/event-engine/lib/AssetSnapshotIngestor.php';
$source = sourcePath($dashboardRoot, $serverId);
$connection = loadConnection($dashboardRoot, $serverId);
$assetsFile = dirname($source) . '/assets.json';
$positionsUntil = (int)($argv[2] ?? 0);
if ($positionsUntil > 0) {
    $store = new SentinelEventStoreDb($eventDb, $dashboardRoot . '/dashboard/event-engine/migrations/001_events.sql');
    $ingestor = new SentinelAssetSnapshotIngestor($store);
    $seen = @md5_file($assetsFile);
    while (time() + SENTINEL_POSITION_SECONDS <= $positionsUntil) {
        sleep(SENTINEL_POSITION_SECONDS);
        if (!downloadAssets($connection, $assetsFile) || ($hash = @md5_file($assetsFile)) === $seen) continue;
        $seen = $hash;
        try {
            $ingestor->ingestFile($serverId, $assetsFile);
        } catch (Throwable $e) {
            // Half-written file: the next round gets a whole one.
        }
    }
    exit(0);
}
downloadEvents($connection, $source);
$store = new SentinelEventStoreDb($eventDb, $dashboardRoot . '/dashboard/event-engine/migrations/001_events.sql');
$result = (new SentinelEventIngestor($store))->ingestFile($serverId, $source);

$result['assets'] = 'skipped';
if (downloadAssets($connection, $assetsFile)) {
    try {
        $result['assets'] = (new SentinelAssetSnapshotIngestor($store))->ingestFile($serverId, $assetsFile);
    } catch (RuntimeException $e) {
        $result['assets'] = 'invalid';
    } catch (Throwable $e) {
        $result['assets'] = 'error';
    }
}
fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
