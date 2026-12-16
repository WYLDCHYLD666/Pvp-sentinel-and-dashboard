<?php
declare(strict_types=1);

require_once __DIR__ . '/EventStore.php';

/*
 * Ingests the mod's assets.json (schema_version 1, Block 1). Rows refresh the
 * asset projection; only the explicit "departed" list changes an asset to
 * destroyed/stored/removed. An asset missing from a snapshot keeps its state,
 * so a restart or half-loaded world never marks anything as gone.
 */
final class SentinelAssetSnapshotIngestor
{
    private const MAX_BYTES = 10485760;
    private $store;

    public function __construct(SentinelEventStoreDb $store)
    {
        $this->store = $store;
    }

    public function ingestFile(string $serverId, string $file): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $serverId)) {
            throw new InvalidArgumentException('Invalid authoritative server ID.');
        }
        $size = @filesize($file);
        if ($size === false || $size < 2 || $size > self::MAX_BYTES) {
            throw new RuntimeException('The assets snapshot has an invalid size.');
        }
        $payload = json_decode((string)file_get_contents($file), true);
        if (!is_array($payload) || (int)($payload['schema_version'] ?? 0) !== 1 || !is_array($payload['assets'] ?? null)) {
            throw new RuntimeException('The assets snapshot is not valid schema-version-1 JSON.');
        }
        $generated = strtotime((string)($payload['generated_at'] ?? ''));
        if ($generated === false) {
            throw new RuntimeException('The assets snapshot has no valid generated_at time.');
        }
        $at = gmdate('c', $generated);
        $departed = is_array($payload['departed'] ?? null) ? $payload['departed'] : [];

        $result = ['assets'=>0, 'departed'=>0, 'complete'=>($payload['complete'] ?? false) === true, 'ignored_legacy'=>0];
        $this->store->transaction(function () use ($serverId, $payload, $departed, $at, &$result): void {
            foreach ($payload['assets'] as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                if (SentinelEventStoreDb::isLegacyScope((string)($asset['identity_scope'] ?? ''))) {
                    $result['ignored_legacy']++;
                    continue;
                }
                $this->store->projectAssetSnapshotRow($serverId, $asset, $at);
                $result['assets']++;
            }
            foreach ($departed as $gone) {
                if (!is_array($gone) || !in_array((string)($gone['state'] ?? ''), ['destroyed', 'stored', 'removed'], true)) {
                    continue;
                }
                $this->store->markAssetDeparted($serverId, (string)($gone['id'] ?? ''), (string)$gone['state'], $at);
                $result['departed']++;
            }
            $this->store->pruneVehiclePositions($serverId, $at);
        });
        return $result;
    }
}
