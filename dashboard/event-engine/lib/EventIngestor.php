<?php
declare(strict_types=1);

require_once __DIR__ . '/EventStore.php';

final class SentinelEventIngestor
{
    private $store;

    public function __construct(SentinelEventStoreDb $store)
    {
        $this->store = $store;
    }

    public function ingestFile(string $serverId, string $sourceFile): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $serverId)) {
            throw new InvalidArgumentException('Invalid authoritative server ID.');
        }
        $raw = file_get_contents($sourceFile);
        $payload = $raw === false ? null : json_decode($raw, true);
        if (!is_array($payload) || !isset($payload['events']) || !is_array($payload['events'])) {
            throw new RuntimeException('The source events file is not valid Sentinel event JSON.');
        }

        $sessionId = (string)($payload['session_id'] ?? '');
        $result = ['processed'=>0, 'inserted'=>0, 'duplicates'=>0, 'invalid'=>0, 'projection_errors'=>0, 'last_sequence'=>null, 'session_id'=>$sessionId];

        $this->store->transaction(function () use ($serverId, $payload, $sessionId, &$result): void {
            foreach ($payload['events'] as $source) {
                $result['processed']++;
                try {
                    $event = $this->normalise($serverId, $sessionId, $source);
                    $result['last_sequence'] = $event['sequence'];
                    $inserted = $this->store->insert($event);
                } catch (Throwable $error) {
                    $result['invalid']++;
                    continue;
                }
                if (!$inserted) {
                    $result['duplicates']++;
                    continue;
                }
                $result['inserted']++;
                // Base/vehicle intelligence projection (2026-12-06). Only newly stored
                // events are projected. A projection failure never drops the stored
                // event; tools/reproject-assets.php can rebuild the projection later.
                try {
                    $this->store->projectAssetEvent($event);
                } catch (Throwable $error) {
                    $result['projection_errors']++;
                    error_log('[Sentinel event engine] asset projection failed for ' . $event['source_event_id'] . ': ' . $error->getMessage());
                }
            }

            $this->store->saveDiagnostics($serverId, [
                'last_successful_ingestion'=>gmdate('c'),
                'events_processed'=>$result['processed'],
                'events_inserted'=>$result['inserted'],
                'duplicates_ignored'=>$result['duplicates'],
                'invalid_events_rejected'=>$result['invalid'],
                'last_source_session'=>$sessionId,
                'last_source_sequence'=>$result['last_sequence'],
                'last_error'=>null,
            ]);
        });

        return $result;
    }

    private function normalise(string $serverId, string $sessionId, $source): array
    {
        if (!is_array($source)) {
            throw new InvalidArgumentException('Event must be an object.');
        }
        $sourceId = (string)($source['source_event_id'] ?? $source['event_id'] ?? '');
        $type = strtolower((string)($source['type'] ?? ''));
        $timestamp = (string)($source['timestamp'] ?? '');
        if ($sourceId === '' || $sessionId === '' || $type === '' || strtotime($timestamp) === false) {
            throw new InvalidArgumentException('Event is missing a stable identity, session, type, or UTC timestamp.');
        }

        $player = is_array($source['player'] ?? null) ? $source['player'] : [];
        $killer = is_array($source['killer'] ?? null) ? $source['killer'] : [];
        $victim = is_array($source['victim'] ?? null) ? $source['victim'] : [];
        $position = $this->position($source['position'] ?? $source['killer_position'] ?? $source['victim_position'] ?? null);
        $targetPosition = $this->position($source['target_position'] ?? $source['victim_position'] ?? null);
        $zone = is_array($source['zone'] ?? null) ? $source['zone'] : [];
        $weapon = is_array($source['weapon'] ?? null) ? $source['weapon'] : [];

        if ($type === 'player_killed') {
            $player = $killer;
            $victim = $victim ?: (is_array($source['target'] ?? null) ? $source['target'] : []);
        }

        return [
            'server_id'=>$serverId,
            'source_event_id'=>$sourceId,
            'session_id'=>$sessionId,
            'sequence'=>isset($source['sequence']) ? (int)$source['sequence'] : null,
            'event_type'=>$type,
            'timestamp_utc'=>gmdate('c', (int)strtotime($timestamp)),
            'player_id'=>$this->nullable($player['id'] ?? null),
            'player_name'=>$this->nullable($player['name'] ?? null),
            'target_player_id'=>$this->nullable($victim['id'] ?? null),
            'target_player_name'=>$this->nullable($victim['name'] ?? null),
            'x'=>$position[0], 'y'=>$position[1], 'z'=>$position[2],
            'target_x'=>$targetPosition[0], 'target_y'=>$targetPosition[1], 'target_z'=>$targetPosition[2],
            'zone_id'=>$this->nullable($zone['id'] ?? $source['zone_id'] ?? null),
            'zone_name'=>$this->nullable($zone['name'] ?? $source['zone_name'] ?? null),
            'weapon_class'=>$this->nullable($weapon['class'] ?? null),
            'weapon_name'=>$this->nullable($weapon['display_name'] ?? null),
            'distance'=>isset($source['distance_m']) ? (float)$source['distance_m'] : null,
            'reason'=>$this->nullable($source['reason'] ?? $source['cause'] ?? null),
            'metadata_json'=>json_encode($this->sanitise($source['metadata'] ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            'synthetic'=>!empty($source['synthetic']) ? 1 : 0,
            'ingested_at'=>gmdate('c'),
        ];
    }

    private function position($value): array
    {
        if (!is_array($value)) {
            return [null, null, null];
        }
        return [isset($value['x']) ? (float)$value['x'] : null, isset($value['y']) ? (float)$value['y'] : null, isset($value['z']) ? (float)$value['z'] : null];
    }

    private function nullable($value)
    {
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    private function sanitise($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        $clean = [];
        foreach ($value as $key => $item) {
            if (preg_match('/password|secret|token|credential|api.?key/i', (string)$key)) {
                continue;
            }
            $clean[$key] = $this->sanitise($item);
        }
        return $clean;
    }
}
