<?php
declare(strict_types=1);

/*
 * CLI-only durable Event Engine puller.
 *
 * Reuses the encrypted connection record managed by server-connection.php.
 * It deliberately has no HTTP entry point and never prints credentials.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const SENTINEL_MAX_EVENT_BYTES = 10485760;

function fail(string $message, int $exitCode = 1): void
{
    fwrite(STDERR, "Event pull failed: {$message}\n");
    exit($exitCode);
}

function serverIdFromArgs(array $argv): string
{
    if (count($argv) !== 2 || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $argv[1])) {
        fail('Usage: php pull-events.php <server-id>', 2);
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

function downloadEvents(array $connection, string $destination): void
{
    $temporary = $destination . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $remotePath = remoteEventsPath($connection);
    $provider = (string)$connection['provider'];
    try {
        if ($provider === 'generic-sftp') {
            if (!function_exists('ssh2_connect')) fail('SFTP is unavailable because PHP ssh2 is not installed.');
            $session = @ssh2_connect((string)$connection['host'], (int)$connection['port']);
            if ($session === false || !@ssh2_auth_password($session, (string)$connection['username'], (string)$connection['password'])) fail('Could not authenticate to game-server SFTP storage.');
            $sftp = @ssh2_sftp($session);
            $source = $sftp === false ? false : @fopen('ssh2.sftp://' . (int)$sftp . $remotePath, 'rb');
            $target = $source === false ? false : @fopen($temporary, 'wb');
            if ($source === false || $target === false || stream_copy_to_stream($source, $target, SENTINEL_MAX_EVENT_BYTES + 1) === false) fail('Could not download server events file.');
            fclose($source);
            fclose($target);
        } else {
            $ftp = $provider === 'generic-ftps' && function_exists('ftp_ssl_connect')
                ? @ftp_ssl_connect((string)$connection['host'], (int)$connection['port'], 20)
                : @ftp_connect((string)$connection['host'], (int)$connection['port'], 20);
            if ($ftp === false || !@ftp_login($ftp, (string)$connection['username'], (string)$connection['password'])) fail('Could not authenticate to game-server file storage.');
            try {
                @ftp_pasv($ftp, true);
                $size = @ftp_size($ftp, $remotePath);
                if ($size > SENTINEL_MAX_EVENT_BYTES) fail('Remote events file exceeds the size limit.');
                $target = @fopen($temporary, 'wb');
                if ($target === false || !@ftp_fget($ftp, $target, $remotePath, FTP_BINARY)) fail('Could not download server events file.');
                fclose($target);
            } finally {
                ftp_close($ftp);
            }
        }
        validateEventFile($temporary);
        if (!@rename($temporary, $destination)) fail('Could not publish the validated events file.');
        @chmod($destination, 0600);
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
$source = sourcePath($dashboardRoot, $serverId);
downloadEvents(loadConnection($dashboardRoot, $serverId), $source);
$store = new SentinelEventStoreDb($eventDb, $dashboardRoot . '/dashboard/event-engine/migrations/001_events.sql');
$result = (new SentinelEventIngestor($store))->ingestFile($serverId, $source);
fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
