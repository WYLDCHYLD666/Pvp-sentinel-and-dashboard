<?php
declare(strict_types=1);

final class SentinelEventStoreDb
{
    private $pdo;

    public function __construct(string $databasePath, string $migrationPath)
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('The PHP pdo_sqlite extension is required for durable Sentinel events.');
        }

        $dir = dirname($databasePath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Unable to create the Sentinel event database directory.');
        }

        $this->pdo = new PDO('sqlite:' . $databasePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA foreign_keys=ON');
        $migrationDirectory = dirname($migrationPath);
        $migrations = glob($migrationDirectory . '/*.sql') ?: [];
        sort($migrations, SORT_STRING);
        if ($migrations === []) {
            throw new RuntimeException('Unable to find Sentinel event migrations.');
        }
        foreach ($migrations as $migration) {
            $sql = file_get_contents($migration);
            if ($sql === false) {
                throw new RuntimeException('Unable to read Sentinel event migration: ' . basename($migration));
            }
            $this->pdo->exec($sql);
        }
    }

    public function insert(array $event): bool
    {
        $sql = 'INSERT OR IGNORE INTO events (
            server_id, source_event_id, session_id, sequence, event_type, timestamp_utc,
            player_id, player_name, target_player_id, target_player_name,
            x, y, z, target_x, target_y, target_z, zone_id, zone_name,
            weapon_class, weapon_name, distance, reason, metadata_json, synthetic, ingested_at
        ) VALUES (
            :server_id, :source_event_id, :session_id, :sequence, :event_type, :timestamp_utc,
            :player_id, :player_name, :target_player_id, :target_player_name,
            :x, :y, :z, :target_x, :target_y, :target_z, :zone_id, :zone_name,
            :weapon_class, :weapon_name, :distance, :reason, :metadata_json, :synthetic, :ingested_at
        )';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($event);
        return $stmt->rowCount() === 1;
    }

    /**
     * Projects canonical base/vehicle events into durable intelligence rows.
     * The producer contract is deliberately explicit: an event must carry an
     * asset object in metadata before it can alter an asset record. This keeps
     * unrelated events from creating guessed ownership.
     */
    public function projectAssetEvent(array $event): void
    {
        $metadata = json_decode((string)($event['metadata_json'] ?? '{}'), true);
        $asset = is_array($metadata['asset'] ?? null) ? $metadata['asset'] : null;
        if ($asset === null) {
            return;
        }

        $kind = strtolower(trim((string)($asset['kind'] ?? '')));
        $assetId = trim((string)($asset['id'] ?? ''));
        if (($kind !== 'base' && $kind !== 'vehicle') || $assetId === '') {
            return;
        }
        // Block 1: positional-registry and runtime IDs are not stable identities.
        if (self::isLegacyScope((string)($asset['identity_scope'] ?? ''))) {
            return;
        }
        // Anything seen before a declared wipe belongs to the old world (see declareWipe).
        $wipeTag = $this->wipeTag((string)$event['server_id'], (string)$event['timestamp_utc']);
        if ($wipeTag !== '') {
            $assetId .= $wipeTag;
            if (!in_array($asset['state'] ?? '', ['destroyed', 'stored'], true)) $asset['state'] = 'removed';
        }

        $ownerStatus = strtoupper(trim((string)($asset['owner_status'] ?? 'UNKNOWN')));
        if (!in_array($ownerStatus, ['VERIFIED', 'ASSOCIATED', 'UNKNOWN'], true)) {
            $ownerStatus = 'UNKNOWN';
        }

        $activityTypes = [
            'vehicle_engine_started', 'vehicle_engine_stopped', 'vehicle_damaged', 'vehicle_destroyed',
            'base_gate_opened', 'base_gate_closed', 'base_storage_used', 'base_object_built',
            'base_object_removed', 'base_object_repaired', 'base_lock_used', 'base_flag_interaction',
            'base_damage', 'base_object_destroyed', 'base_raid_started', 'base_raid_ended',
        ];
        // 2026-12-06: a passive world scan (base_observed / vehicle_observed) proves the
        // asset still exists, not that anyone used it. Only real activity moves
        // last_activity_at, so abandonment can later be judged from it.
        $isActivity = in_array((string)$event['event_type'], $activityTypes, true);

        $position = is_array($asset['position'] ?? null) ? $asset['position'] : [];
        $now = (string)$event['timestamp_utc'];
        // Only snapshots carry territory members; an event must not wipe them, or a
        // teammate's damage would look like a raid until the next snapshot.
        if (!array_key_exists('territory_member_ids', $asset)) {
            $prev = $this->asset((string)$event['server_id'], $assetId);
            $prevMeta = $prev ? json_decode((string)$prev['metadata_json'], true) : null;
            if (is_array($prevMeta['territory_member_ids'] ?? null)) $asset['territory_member_ids'] = $prevMeta['territory_member_ids'];
        }
        $params = [
            'server_id'=>$event['server_id'], 'asset_id'=>$assetId, 'asset_kind'=>$kind,
            'class_name'=>$this->nullable($asset['class_name'] ?? null),
            'display_name'=>$this->nullable($asset['display_name'] ?? null),
            'owner_status'=>$ownerStatus,
            'owner_player_id'=>$this->nullable($asset['owner_player_id'] ?? null),
            'owner_player_name'=>$this->nullable($asset['owner_player_name'] ?? null),
            'owner_source'=>$this->nullable($asset['owner_source'] ?? null),
            'state'=>$this->nullable($asset['state'] ?? null),
            'x'=>isset($position['x']) ? (float)$position['x'] : ($event['x'] ?? null),
            'y'=>isset($position['y']) ? (float)$position['y'] : ($event['y'] ?? null),
            'z'=>isset($position['z']) ? (float)$position['z'] : ($event['z'] ?? null),
            'first_seen_at'=>$now, 'last_seen_at'=>$now, 'last_activity_at'=>$isActivity ? $now : null,
            'metadata_json'=>json_encode($asset, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            'sticky_owner'=>1,
        ];
        $this->upsertAsset($params);

        $evidence = is_array($metadata['ownership_evidence'] ?? null) ? $metadata['ownership_evidence'] : null;
        // Attackers are not ownership evidence for what they damaged.
        $damageTypes = ['base_damage', 'vehicle_damaged', 'vehicle_destroyed', 'base_object_destroyed'];
        if ($evidence !== null && !in_array((string)$event['event_type'], $damageTypes, true)) {
            // Carrying a paired key links a player to the vehicle; keys get lent, so it never proves ownership.
            $isKeyHolder = ($evidence['source'] ?? '') === 'expansion_paired_key' && $ownerStatus !== 'VERIFIED';
            $this->pdo->prepare('INSERT OR IGNORE INTO intelligence_asset_evidence (
                server_id, asset_id, source_event_id, player_id, player_name,
                evidence_type, ownership_state, source, observed_at, details_json
            ) VALUES (
                :server_id, :asset_id, :source_event_id, :player_id, :player_name,
                :evidence_type, :ownership_state, :source, :observed_at, :details_json
            )')->execute([
                'server_id'=>$event['server_id'], 'asset_id'=>$assetId,
                'source_event_id'=>$event['source_event_id'],
                'player_id'=>$this->nullable($evidence['player_id'] ?? $event['player_id'] ?? null),
                'player_name'=>$this->nullable($evidence['player_name'] ?? $event['player_name'] ?? null),
                'evidence_type'=>$this->nullable($evidence['type'] ?? null) ?? 'observed',
                'ownership_state'=>$isKeyHolder ? 'ASSOCIATED' : $ownerStatus,
                'source'=>$this->nullable($evidence['source'] ?? $asset['owner_source'] ?? null),
                'observed_at'=>$now,
                'details_json'=>json_encode($evidence, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            ]);
        }

        if ($isActivity) {
            $this->pdo->prepare('INSERT OR IGNORE INTO intelligence_asset_activity (
                server_id, asset_id, source_event_id, activity_type, player_id, player_name, occurred_at, details_json
            ) VALUES (
                :server_id, :asset_id, :source_event_id, :activity_type, :player_id, :player_name, :occurred_at, :details_json
            )')->execute([
                'server_id'=>$event['server_id'], 'asset_id'=>$assetId,
                'source_event_id'=>$event['source_event_id'], 'activity_type'=>$event['event_type'],
                'player_id'=>$this->nullable($event['player_id'] ?? null),
                'player_name'=>$this->nullable($event['player_name'] ?? null),
                'occurred_at'=>$now, 'details_json'=>$event['metadata_json'] ?: '{}',
            ]);
        }
    }

    // Shared upsert for events and snapshot rows: VERIFIED owners are never
    // downgraded, and state/position follow the newest last_seen_at.
    // CAST: PDO execute() binds every value as text, and '1' = 1 is false in SQLite.
    private function upsertAsset(array $params): void
    {
        $sql = <<<SQL
INSERT INTO intelligence_assets (
            server_id, asset_id, asset_kind, class_name, display_name,
            owner_status, owner_player_id, owner_player_name, owner_source,
            state, x, y, z, first_seen_at, last_seen_at, last_activity_at, metadata_json
        ) VALUES (
            :server_id, :asset_id, :asset_kind, :class_name, :display_name,
            :owner_status, :owner_player_id, :owner_player_name, :owner_source,
            :state, :x, :y, :z, :first_seen_at, :last_seen_at, :last_activity_at, :metadata_json
        ) ON CONFLICT(server_id, asset_id) DO UPDATE SET
            class_name=COALESCE(excluded.class_name, intelligence_assets.class_name),
            display_name=COALESCE(excluded.display_name, intelligence_assets.display_name),
            owner_status=CASE
                WHEN intelligence_assets.owner_status='VERIFIED' AND excluded.owner_status<>'VERIFIED'
                    AND (CAST(:sticky_owner AS INTEGER) = 1 OR excluded.last_seen_at < intelligence_assets.last_seen_at)
                    THEN intelligence_assets.owner_status
                WHEN CAST(:sticky_owner AS INTEGER) = 0 AND excluded.last_seen_at < intelligence_assets.last_seen_at
                    THEN intelligence_assets.owner_status
                ELSE excluded.owner_status
            END,
            owner_player_id=CASE
                WHEN intelligence_assets.owner_status='VERIFIED' AND excluded.owner_status<>'VERIFIED'
                    AND (CAST(:sticky_owner AS INTEGER) = 1 OR excluded.last_seen_at < intelligence_assets.last_seen_at)
                    THEN intelligence_assets.owner_player_id
                WHEN CAST(:sticky_owner AS INTEGER) = 0 AND excluded.last_seen_at < intelligence_assets.last_seen_at
                    THEN intelligence_assets.owner_player_id
                ELSE excluded.owner_player_id
            END,
            owner_player_name=CASE
                WHEN intelligence_assets.owner_status='VERIFIED' AND excluded.owner_status<>'VERIFIED'
                    AND (CAST(:sticky_owner AS INTEGER) = 1 OR excluded.last_seen_at < intelligence_assets.last_seen_at)
                    THEN intelligence_assets.owner_player_name
                WHEN CAST(:sticky_owner AS INTEGER) = 0 AND excluded.last_seen_at < intelligence_assets.last_seen_at
                    THEN intelligence_assets.owner_player_name
                ELSE excluded.owner_player_name
            END,
            owner_source=CASE
                WHEN intelligence_assets.owner_status='VERIFIED' AND excluded.owner_status<>'VERIFIED'
                    AND (CAST(:sticky_owner AS INTEGER) = 1 OR excluded.last_seen_at < intelligence_assets.last_seen_at)
                    THEN intelligence_assets.owner_source
                WHEN CAST(:sticky_owner AS INTEGER) = 0 AND excluded.last_seen_at < intelligence_assets.last_seen_at
                    THEN intelligence_assets.owner_source
                ELSE excluded.owner_source
            END,
            state=CASE WHEN excluded.last_seen_at >= intelligence_assets.last_seen_at
                THEN COALESCE(excluded.state, intelligence_assets.state) ELSE intelligence_assets.state END,
            x=CASE WHEN excluded.last_seen_at >= intelligence_assets.last_seen_at
                THEN COALESCE(excluded.x, intelligence_assets.x) ELSE intelligence_assets.x END,
            y=CASE WHEN excluded.last_seen_at >= intelligence_assets.last_seen_at
                THEN COALESCE(excluded.y, intelligence_assets.y) ELSE intelligence_assets.y END,
            z=CASE WHEN excluded.last_seen_at >= intelligence_assets.last_seen_at
                THEN COALESCE(excluded.z, intelligence_assets.z) ELSE intelligence_assets.z END,
            first_seen_at=MIN(excluded.first_seen_at, intelligence_assets.first_seen_at),
            last_seen_at=MAX(excluded.last_seen_at, intelligence_assets.last_seen_at),
            last_activity_at=CASE
                WHEN excluded.last_activity_at IS NULL THEN intelligence_assets.last_activity_at
                WHEN intelligence_assets.last_activity_at IS NULL THEN excluded.last_activity_at
                ELSE MAX(excluded.last_activity_at, intelligence_assets.last_activity_at)
            END,
            metadata_json=CASE WHEN excluded.last_seen_at >= intelligence_assets.last_seen_at
                THEN excluded.metadata_json ELSE intelligence_assets.metadata_json END
SQL;
        $this->pdo->prepare($sql)->execute($params);
    }

    public static function isLegacyScope(string $scope): bool
    {
        return in_array(strtoupper(trim($scope)), ['PERSISTED_SENTINEL_REGISTRY', 'SESSION_RUNTIME_OR_POSITIONAL'], true);
    }

    /**
     * One row of assets.json (Block 1). A snapshot proves the asset exists, not
     * that anyone used it, so last_activity_at is never set from here.
     */
    public function projectAssetSnapshotRow(string $serverId, array $asset, string $observedAtUtc): void
    {
        $kind = strtolower(trim((string)($asset['kind'] ?? '')));
        $assetId = trim((string)($asset['id'] ?? ''));
        if (($kind !== 'base' && $kind !== 'vehicle') || $assetId === '' || self::isLegacyScope((string)($asset['identity_scope'] ?? ''))) {
            return;
        }
        $wipeTag = $this->wipeTag($serverId, $observedAtUtc);
        if ($wipeTag !== '') {
            $assetId .= $wipeTag;
            if (!in_array($asset['state'] ?? '', ['destroyed', 'stored'], true)) $asset['state'] = 'removed';
        }
        $ownerStatus = strtoupper(trim((string)($asset['owner_status'] ?? 'UNKNOWN')));
        if (!in_array($ownerStatus, ['VERIFIED', 'ASSOCIATED', 'UNKNOWN'], true)) {
            $ownerStatus = 'UNKNOWN';
        }
        $position = is_array($asset['position'] ?? null) ? $asset['position'] : [];
        $this->upsertAsset([
            'server_id'=>$serverId, 'asset_id'=>$assetId, 'asset_kind'=>$kind,
            'class_name'=>$this->nullable($asset['class_name'] ?? null),
            'display_name'=>$this->nullable($asset['display_name'] ?? null),
            'owner_status'=>$ownerStatus,
            'owner_player_id'=>$this->nullable($asset['owner_player_id'] ?? null),
            'owner_player_name'=>$this->nullable($asset['owner_player_name'] ?? null),
            'owner_source'=>$this->nullable($asset['owner_source'] ?? null),
            'state'=>$this->nullable($asset['state'] ?? null),
            'x'=>isset($position['x']) ? (float)$position['x'] : null,
            'y'=>isset($position['y']) ? (float)$position['y'] : null,
            'z'=>isset($position['z']) ? (float)$position['z'] : null,
            'first_seen_at'=>$observedAtUtc, 'last_seen_at'=>$observedAtUtc, 'last_activity_at'=>null,
            'metadata_json'=>json_encode($asset, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            // The mod re-reads Expansion every tick, so a newer snapshot may clear
            // a VERIFIED owner (key reset, territory deleted); events never can.
            'sticky_owner'=>0,
        ]);
        if ($kind === 'vehicle' && isset($position['x'], $position['z'])) {
            $this->recordVehiclePosition($serverId, $assetId, $observedAtUtc, (float)$position['x'], (float)($position['y'] ?? 0), (float)$position['z']);
        }
    }

    // Vehicle movement history (2026-12-16). A place is saved only once the vehicle is this far
    // from the last saved one, so parked vehicles add nothing.
    private const VEHICLE_MOVE_METRES = 25;
    private const VEHICLE_HISTORY_DAYS = 30;

    private function recordVehiclePosition(string $serverId, string $assetId, string $atUtc, float $x, float $y, float $z): void
    {
        $stmt = $this->pdo->prepare('SELECT x, z, sampled_at FROM intelligence_vehicle_positions
            WHERE server_id=:server_id AND asset_id=:asset_id ORDER BY sampled_at DESC, id DESC LIMIT 1');
        $stmt->execute(['server_id'=>$serverId, 'asset_id'=>$assetId]);
        $last = $stmt->fetch();
        if ($last !== false && ($atUtc <= $last['sampled_at'] || hypot($x - $last['x'], $z - $last['z']) <= self::VEHICLE_MOVE_METRES)) return;
        $this->pdo->prepare('INSERT INTO intelligence_vehicle_positions (server_id, asset_id, sampled_at, x, y, z, reason)
            VALUES (:server_id, :asset_id, :sampled_at, :x, :y, :z, :reason)')
            ->execute(['server_id'=>$serverId, 'asset_id'=>$assetId, 'sampled_at'=>$atUtc, 'x'=>$x, 'y'=>$y, 'z'=>$z,
                'reason'=>$last === false ? 'first_seen' : 'moved']);
    }

    /** Deletes places older than the history window, but never a vehicle's newest one: the next move is measured from it. */
    public function pruneVehiclePositions(string $serverId, string $nowUtc): void
    {
        $this->pdo->prepare('DELETE FROM intelligence_vehicle_positions WHERE server_id=:server_id AND sampled_at < :cutoff
            AND EXISTS (SELECT 1 FROM intelligence_vehicle_positions newer WHERE newer.server_id=intelligence_vehicle_positions.server_id
                AND newer.asset_id=intelligence_vehicle_positions.asset_id AND newer.sampled_at > intelligence_vehicle_positions.sampled_at)')
            ->execute(['server_id'=>$serverId, 'cutoff'=>gmdate('c', (int)strtotime($nowUtc) - self::VEHICLE_HISTORY_DAYS * 86400)]);
    }

    /**
     * Explicit departure reported by the mod. Absence from a snapshot is never
     * treated as a departure; only this call changes state to gone.
     */
    public function markAssetDeparted(string $serverId, string $assetId, string $state, string $atUtc): void
    {
        if (!in_array($state, ['destroyed', 'stored', 'removed'], true) || trim($assetId) === '') {
            return;
        }
        $assetId .= $this->wipeTag($serverId, $atUtc);
        $this->pdo->prepare('UPDATE intelligence_assets
            SET state=:state, last_seen_at=MAX(last_seen_at, :at)
            WHERE server_id=:server_id AND asset_id=:asset_id AND last_seen_at <= :at')
            ->execute(['state'=>$state, 'at'=>$atUtc, 'server_id'=>$serverId, 'asset_id'=>$assetId]);
    }

    /**
     * Rebuilds the base/vehicle projection from events already stored in the
     * events table (2026-12-06). Safe to re-run: asset rows are upserted and
     * evidence/activity rows are INSERT OR IGNORE on their source event ID.
     * Returns counts only; never prints event content.
     */
    public function reprojectAssets(?string $serverId = null, bool $dryRun = false): array
    {
        $sql = "SELECT * FROM events WHERE metadata_json LIKE '%\"asset\"%'";
        $params = [];
        if ($serverId !== null) {
            $sql .= ' AND server_id=:server_id';
            $params['server_id'] = $serverId;
        }
        $sql .= ' ORDER BY server_id, timestamp_utc, session_id, sequence, id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $result = ['candidates'=>count($rows), 'projected'=>0, 'skipped'=>0, 'errors'=>0, 'dry_run'=>$dryRun];
        if ($dryRun) {
            return $result;
        }
        $this->transaction(function () use ($rows, &$result): void {
            foreach ($rows as $row) {
                $metadata = json_decode((string)($row['metadata_json'] ?? ''), true);
                if (!is_array($metadata['asset'] ?? null)) {
                    $result['skipped']++;
                    continue;
                }
                try {
                    $this->projectAssetEvent($row);
                    $result['projected']++;
                } catch (Throwable $error) {
                    $result['errors']++;
                }
            }
        });
        return $result;
    }

    public function countAssets(string $serverId): array
    {
        $stmt = $this->pdo->prepare('SELECT asset_kind, owner_status, COUNT(*) AS n FROM intelligence_assets WHERE server_id=:server_id GROUP BY asset_kind, owner_status');
        $stmt->execute(['server_id'=>$serverId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['asset_kind'] . '.' . $row['owner_status']] = (int)$row['n'];
        }
        return $out;
    }

    // Trimmed string, or null for empty values (2026-12-06: used by projectAssetEvent,
    // which was written against a helper the live EventStore never had).
    private function nullable($value)
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    // Declared wipes (2026-12-12). A wipe deletes bases and vehicles in game, and the mod never reports
    // them gone, and Expansion reuses territory numbers. So everything seen before a wipe is kept under
    // "<id>@wipe-YYYYMMDD-HHMM", marked removed, and a new base with the same number starts clean.
    // The rule lives in the projection (wipeTag), so a rebuild from events keeps it.
    private $wipeTimes = [];

    private function wipeTag(string $serverId, string $atUtc): string
    {
        if (!isset($this->wipeTimes[$serverId])) {
            $stmt = $this->pdo->prepare("SELECT timestamp_utc FROM events WHERE server_id=:server_id AND event_type='server_wiped' ORDER BY timestamp_utc");
            $stmt->execute(['server_id'=>$serverId]);
            $this->wipeTimes[$serverId] = array_map(function ($t) { return (int)strtotime((string)$t); }, $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        $at = (int)strtotime($atUtc);
        foreach ($this->wipeTimes[$serverId] as $wipe) {
            if ($at < $wipe) return '@wipe-' . gmdate('Ymd-Hi', $wipe);
        }
        return '';
    }

    public function declareWipe(string $serverId, string $atUtc, bool $dryRun): array
    {
        $at = strtotime($atUtc);
        if ($at === false || trim($serverId) === '') throw new InvalidArgumentException('A server and a valid wipe time are required.');
        $iso = gmdate('c', $at);
        $tag = '@wipe-' . gmdate('Ymd-Hi', $at);
        $stmt = $this->pdo->prepare("SELECT asset_id, first_seen_at FROM intelligence_assets WHERE server_id=:server_id AND asset_id NOT LIKE '%@wipe-%'");
        $stmt->execute(['server_id'=>$serverId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            if ((int)strtotime((string)$row['first_seen_at']) < $at) $ids[] = (string)$row['asset_id'];
        }
        $result = ['dry_run'=>$dryRun, 'server_id'=>$serverId, 'at'=>$iso, 'tag'=>$tag, 'assets'=>count($ids)];
        if ($dryRun) return $result;

        $this->transaction(function () use ($serverId, $iso, $tag, $ids): void {
            $this->insert(['server_id'=>$serverId, 'source_event_id'=>'server-wiped' . $tag, 'session_id'=>'admin', 'sequence'=>null,
                'event_type'=>'server_wiped', 'timestamp_utc'=>$iso, 'player_id'=>null, 'player_name'=>null, 'target_player_id'=>null,
                'target_player_name'=>null, 'x'=>null, 'y'=>null, 'z'=>null, 'target_x'=>null, 'target_y'=>null, 'target_z'=>null,
                'zone_id'=>null, 'zone_name'=>null, 'weapon_class'=>null, 'weapon_name'=>null, 'distance'=>null, 'reason'=>'declared by an admin',
                'metadata_json'=>'{}', 'synthetic'=>0, 'ingested_at'=>gmdate('c')]);
            // Rows with an asset_id and when they happened; activity after the wipe keeps the plain id.
            $tables = ['intelligence_assets'=>null, 'intelligence_asset_activity'=>'occurred_at', 'intelligence_asset_evidence'=>'observed_at',
                'intelligence_vehicle_positions'=>'sampled_at', 'intelligence_base_raids'=>'last_activity_at'];
            $exists = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table => $timeColumn) {
                if (!in_array($table, $exists, true)) continue;
                $sql = "UPDATE $table SET asset_id=:new WHERE server_id=:server_id AND asset_id=:old"
                    . ($timeColumn === null ? '' : " AND substr($timeColumn, 1, 19) < substr(:at, 1, 19)");
                $update = $this->pdo->prepare($sql);
                foreach ($ids as $id) {
                    $params = ['new'=>$id . $tag, 'server_id'=>$serverId, 'old'=>$id];
                    if ($timeColumn !== null) $params['at'] = $iso;
                    $update->execute($params);
                }
            }
            $this->pdo->prepare("UPDATE intelligence_assets SET state='removed' WHERE server_id=:server_id AND asset_id LIKE :tag AND state='active'")
                ->execute(['server_id'=>$serverId, 'tag'=>'%' . $tag]);
        });
        unset($this->wipeTimes[$serverId]);
        return $result;
    }

    public function transaction(callable $callback)
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function saveDiagnostics(string $serverId, array $values): void
    {
        $sql = 'INSERT INTO event_ingestion_state (
            server_id, last_successful_ingestion, events_processed, events_inserted,
            duplicates_ignored, invalid_events_rejected, last_source_session,
            last_source_sequence, last_error
        ) VALUES (
            :server_id, :last_successful_ingestion, :events_processed, :events_inserted,
            :duplicates_ignored, :invalid_events_rejected, :last_source_session,
            :last_source_sequence, :last_error
        ) ON CONFLICT(server_id) DO UPDATE SET
            last_successful_ingestion=excluded.last_successful_ingestion,
            events_processed=excluded.events_processed,
            events_inserted=excluded.events_inserted,
            duplicates_ignored=excluded.duplicates_ignored,
            invalid_events_rejected=excluded.invalid_events_rejected,
            last_source_session=excluded.last_source_session,
            last_source_sequence=excluded.last_source_sequence,
            last_error=excluded.last_error';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge(['server_id' => $serverId], $values));
    }

    public function countEvents(string $serverId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM events WHERE server_id = :server_id');
        $stmt->execute(['server_id' => $serverId]);
        return (int)$stmt->fetchColumn();
    }

    public function query(string $serverId, array $filters): array
    {
        $where = ['server_id = :server_id'];
        $params = ['server_id'=>$serverId];
        if (!empty($filters['type'])) { $where[]='event_type = :event_type'; $params['event_type']=$filters['type']; }
        if (!empty($filters['player'])) { $where[]='(player_id = :player_actor OR target_player_id = :player_target)'; $params['player_actor']=$filters['player']; $params['player_target']=$filters['player']; }
        if (!empty($filters['from'])) { $where[]='timestamp_utc >= :from_utc'; $params['from_utc']=$filters['from']; }
        if (!empty($filters['to'])) { $where[]='timestamp_utc <= :to_utc'; $params['to_utc']=$filters['to']; }
        $limit = max(1, min(200, (int)($filters['limit'] ?? 50)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $sql='SELECT * FROM events WHERE '.implode(' AND ',$where).' ORDER BY timestamp_utc DESC, id DESC LIMIT '.$limit.' OFFSET '.$offset;
        $stmt=$this->pdo->prepare($sql);$stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listAssets(string $serverId, string $kind, array $filters = []): array
    {
        if (!in_array($kind, ['base', 'vehicle'], true)) {
            throw new InvalidArgumentException('Unsupported intelligence asset kind.');
        }
        $where = ['server_id=:server_id', 'asset_kind=:asset_kind'];
        $params = ['server_id'=>$serverId, 'asset_kind'=>$kind];
        $status = strtoupper(trim((string)($filters['status'] ?? '')));
        if (in_array($status, ['VERIFIED', 'ASSOCIATED', 'UNKNOWN'], true)) {
            $where[] = 'owner_status=:owner_status';
            $params['owner_status'] = $status;
        }
        $state = trim((string)($filters['state'] ?? ''));
        if ($state !== '') {
            $where[] = 'state=:state';
            $params['state'] = $state;
        }
        $owner = trim((string)($filters['owner'] ?? ''));
        if ($owner !== '') {
            $where[] = 'owner_player_id=:owner_player_id';
            $params['owner_player_id'] = $owner;
        }
        $limit = max(1, min(200, (int)($filters['limit'] ?? 50)));
        $stmt = $this->pdo->prepare('SELECT * FROM intelligence_assets WHERE '.implode(' AND ', $where).' ORDER BY last_seen_at DESC, id DESC LIMIT '.$limit);
        $stmt->execute($params);
        return array_map(fn(array $row) => $this->withKeyHolder($this->withOwnerName($row)), $stmt->fetchAll());
    }

    // Territory ownership carries only the owner's id; show the name that id last used on this server.
    // Ownership itself still comes only from the mod; this only labels an already VERIFIED id.
    private function withOwnerName(array $asset): array
    {
        if (($asset['owner_status'] ?? '') !== 'VERIFIED' || trim((string)($asset['owner_player_name'] ?? '')) !== ''
            || trim((string)($asset['owner_player_id'] ?? '')) === '') {
            return $asset;
        }
        $stmt = $this->pdo->prepare("SELECT player_name FROM events WHERE server_id=:server_id AND player_id=:player_id
            AND TRIM(COALESCE(player_name,''))<>'' ORDER BY timestamp_utc DESC LIMIT 1");
        $stmt->execute(['server_id'=>$asset['server_id'], 'player_id'=>$asset['owner_player_id']]);
        $name = $stmt->fetchColumn();
        if ($name !== false) $asset['owner_player_name'] = $name;
        return $asset;
    }

    // Latest player seen carrying the vehicle's key, only while nobody is the verified owner.
    // One indexed query per row; lists are capped at 200 rows.
    private function withKeyHolder(array $asset): array
    {
        $holder = false;
        if ($asset['asset_kind'] === 'vehicle' && $asset['owner_status'] !== 'VERIFIED') {
            $stmt = $this->pdo->prepare("SELECT player_id, player_name, observed_at FROM intelligence_asset_evidence
                WHERE server_id=:server_id AND asset_id=:asset_id AND source='expansion_paired_key' AND ownership_state='ASSOCIATED'
                ORDER BY observed_at DESC, id DESC LIMIT 1");
            $stmt->execute(['server_id'=>$asset['server_id'], 'asset_id'=>$asset['asset_id']]);
            $holder = $stmt->fetch();
        }
        $asset['associated_player_id'] = $holder['player_id'] ?? null;
        $asset['associated_player_name'] = $holder['player_name'] ?? null;
        $asset['associated_at'] = $holder['observed_at'] ?? null;
        // Who last started or stopped the engine. Driving is not ownership, so this stays a separate field.
        $driver = false;
        if ($asset['asset_kind'] === 'vehicle') {
            $stmt = $this->pdo->prepare("SELECT player_name FROM intelligence_asset_activity WHERE server_id=:server_id AND asset_id=:asset_id
                AND activity_type IN ('vehicle_engine_started','vehicle_engine_stopped') AND TRIM(COALESCE(player_name,''))<>'' ORDER BY occurred_at DESC, id DESC LIMIT 1");
            $stmt->execute(['server_id'=>$asset['server_id'], 'asset_id'=>$asset['asset_id']]);
            $driver = $stmt->fetchColumn();
        }
        $asset['last_driver_name'] = $driver === false ? null : $driver;
        return $asset;
    }

    public function asset(string $serverId, string $assetId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM intelligence_assets WHERE server_id=:server_id AND asset_id=:asset_id LIMIT 1');
        $stmt->execute(['server_id'=>$serverId, 'asset_id'=>$assetId]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->withKeyHolder($this->withOwnerName($row));
    }

    public function assetActivity(string $serverId, string $assetId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM intelligence_asset_activity WHERE server_id=:server_id AND asset_id=:asset_id ORDER BY occurred_at DESC, id DESC LIMIT '.$limit);
        $stmt->execute(['server_id'=>$serverId, 'asset_id'=>$assetId]);
        return $stmt->fetchAll();
    }

    /** Saved places plus recorded use, damage and removal of one vehicle, newest first. Engine events keep the place from the original event. */
    public function vehicleHistory(string $serverId, string $assetId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare('SELECT sampled_at AS at, reason AS type, NULL AS player_name, x, z, NULL AS details FROM intelligence_vehicle_positions
                WHERE server_id=:server_id AND asset_id=:asset_id
            UNION ALL
            SELECT a.occurred_at, a.activity_type, a.player_name, e.x, e.z, NULL FROM intelligence_asset_activity a
                LEFT JOIN events e ON e.server_id=a.server_id AND e.source_event_id=a.source_event_id
                WHERE a.server_id=:server_id AND a.asset_id=:asset_id
            UNION ALL
            SELECT v.observed_at, e.event_type, NULL, e.x, e.z, e.metadata_json FROM intelligence_asset_evidence v
                JOIN events e ON e.server_id=v.server_id AND e.source_event_id=v.source_event_id
                WHERE v.server_id=:server_id AND v.asset_id=:asset_id AND e.event_type=\'vehicle_removed\'
            ORDER BY 1 DESC LIMIT '.$limit);
        $stmt->execute(['server_id'=>$serverId, 'asset_id'=>$assetId]);
        return array_map(function (array $row): array {
            // Only what the mod recorded about the removal (alpha12 and later); older removals have none.
            $removal = json_decode((string)$row['details'], true)['removal'] ?? null;
            unset($row['details']);
            return is_array($removal) ? $row + ['removal'=>$removal] : $row;
        }, $stmt->fetchAll());
    }

    // Trips closer together than this are one path (a stall, or the last place saved just after the engine stops).
    private const TRIP_GAP_SECONDS = 120;

    /**
     * Latest trip of every vehicle still in the world that moved in the last 24 hours: from engine start (or the
     * place it stood, when no start was recorded) through the saved places to where it is now. Built on read.
     */
    public function vehiclePaths(string $serverId, string $nowUtc): array
    {
        $now = (int)strtotime($nowUtc);
        $since = gmdate('c', $now - 86400);
        $assets = $this->pdo->prepare("SELECT asset_id, class_name, x, z, last_seen_at FROM intelligence_assets a
            WHERE server_id=:server_id AND asset_kind='vehicle' AND COALESCE(state,'active')='active' AND EXISTS (
                SELECT 1 FROM intelligence_vehicle_positions p WHERE p.server_id=a.server_id AND p.asset_id=a.asset_id AND p.reason='moved' AND p.sampled_at >= :since)");
        $assets->execute(['server_id'=>$serverId, 'since'=>$since]);
        $rows = $this->pdo->prepare("SELECT sampled_at AS at, reason AS type, NULL AS player_name, x, z FROM intelligence_vehicle_positions
                WHERE server_id=:server_id AND asset_id=:asset_id
            UNION ALL
            SELECT a.occurred_at, a.activity_type, a.player_name, e.x, e.z FROM intelligence_asset_activity a
                JOIN events e ON e.server_id=a.server_id AND e.source_event_id=a.source_event_id
                WHERE a.server_id=:server_id AND a.asset_id=:asset_id AND a.activity_type IN ('vehicle_engine_started','vehicle_engine_stopped') AND e.x IS NOT NULL
            ORDER BY 1");
        $paths = [];
        foreach ($assets->fetchAll() as $asset) {
            $rows->execute(['server_id'=>$serverId, 'asset_id'=>$asset['asset_id']]);
            $points = [];
            $driver = null;
            $running = false;
            foreach ($rows->fetchAll() as $row) {
                $point = ['at'=>$row['at'], 'x'=>(float)$row['x'], 'z'=>(float)$row['z']];
                $last = $points === [] ? null : $points[count($points) - 1];
                $gap = $last === null ? PHP_INT_MAX : (int)strtotime($row['at']) - (int)strtotime($last['at']);
                $start = $row['type'] === 'vehicle_engine_started';
                if ((!$running || $start) && $gap > self::TRIP_GAP_SECONDS) {
                    // A new trip. Moved without a recorded start: it began at the last known place.
                    $points = $start || $last === null ? [] : [$last];
                    $driver = null;
                }
                $points[] = $point;
                if ($start) { $running = true; $driver = $this->nullable($row['player_name']) ?? $driver; }
                if ($row['type'] === 'vehicle_engine_stopped') $running = false;
            }
            if ($asset['x'] !== null && $asset['z'] !== null) $points[] = ['at'=>$asset['last_seen_at'], 'x'=>(float)$asset['x'], 'z'=>(float)$asset['z']];
            $line = [];
            foreach ($points as $point) {
                $last = $line === [] ? null : $line[count($line) - 1];
                if ($last === null || hypot($point['x'] - $last['x'], $point['z'] - $last['z']) >= 1) $line[] = $point;
            }
            $reach = 0;
            foreach ($line as $point) $reach = max($reach, hypot($point['x'] - $line[0]['x'], $point['z'] - $line[0]['z']));
            $end = $line[count($line) - 1];
            if ($reach <= self::VEHICLE_MOVE_METRES || $end['at'] < $since) continue;
            $paths[] = ['asset_id'=>$asset['asset_id'], 'class_name'=>$asset['class_name'], 'driver'=>$driver,
                'moving'=>$running && $now - (int)strtotime($end['at']) <= self::TRIP_GAP_SECONDS, 'points'=>$line];
        }
        return $paths;
    }

    // A raid session ends after this long without damage (matches the mod's raid_inactivity_seconds).
    private const RAID_GAP_SECONDS = 900;

    /**
     * Groups a base's damage windows into sessions, newest first. Built on read from
     * intelligence_asset_activity, so nothing is stored and old data is covered too.
     * RAID only when the owner is VERIFIED and someone outside owner + territory members
     * did damage; owner/members only is OWNER_DAMAGE; anything else stays UNCONFIRMED.
     */
    public function baseRaids(string $serverId, string $assetId, string $nowUtc, int $limit = 20): array
    {
        $asset = $this->asset($serverId, $assetId);
        if ($asset === null || $asset['asset_kind'] !== 'base') return [];

        $friends = null; // null = owner unknown, so nobody can be called hostile
        if ($asset['owner_status'] === 'VERIFIED' && trim((string)$asset['owner_player_id']) !== '') {
            $meta = json_decode((string)$asset['metadata_json'], true);
            $members = is_array($meta['territory_member_ids'] ?? null) ? $meta['territory_member_ids'] : [];
            $friends = array_map('strval', array_merge([$asset['owner_player_id']], $members));
        }

        $stmt = $this->pdo->prepare("SELECT occurred_at, details_json FROM intelligence_asset_activity
            WHERE server_id=:server_id AND asset_id=:asset_id AND activity_type IN ('base_damage','base_object_destroyed') ORDER BY occurred_at, id");
        $stmt->execute(['server_id'=>$serverId, 'asset_id'=>$assetId]);

        $sessions = [];
        $current = null;
        $lastTs = null;
        foreach ($stmt->fetchAll() as $row) {
            $damage = json_decode((string)$row['details_json'], true)['damage'] ?? [];
            $part = trim((string)($damage['part'] ?? ''));
            $total = (float)($damage['total'] ?? 0);
            if ($part === '' && $total <= 0) continue; // protected hits did no damage; older whole-object kills name no part
            $ts = (int)strtotime((string)$row['occurred_at']);
            if ($current === null || $ts - $lastTs > self::RAID_GAP_SECONDS) {
                if ($current !== null) $sessions[] = $current;
                $current = ['started_at'=>$row['occurred_at'], 'last_activity_at'=>$row['occurred_at'], 'hits'=>0, 'damage'=>0.0,
                    'attackers'=>[], 'unidentified_hits'=>false, 'windows'=>0, 'parts_destroyed'=>[], 'destroyed'=>[]];
            }
            $current['last_activity_at'] = $row['occurred_at'];
            $attackers = is_array($damage['attackers'] ?? null) ? $damage['attackers'] : [];
            if ($part !== '') {
                $kind = (string)($damage['part_kind'] ?? 'other');
                $current['parts_destroyed'][$kind] = ($current['parts_destroyed'][$kind] ?? 0) + 1;
                $current['destroyed'][] = ['at'=>$row['occurred_at'], 'part'=>$part, 'kind'=>$kind,
                    'by'=>$attackers === [] ? null : (string)($attackers[0]['name'] ?? ''), 'evidence'=>(string)($damage['attacker_evidence'] ?? 'unknown')];
            } else {
                $current['hits'] += (int)($damage['hits'] ?? 0);
                $current['damage'] += $total;
                $current['windows']++;
            }
            if ($attackers === []) $current['unidentified_hits'] = true;
            foreach ($attackers as $a) {
                $id = trim((string)($a['id'] ?? ''));
                if ($id !== '' && !isset($current['attackers'][$id])) $current['attackers'][$id] = ['id'=>$id, 'name'=>(string)($a['name'] ?? '')];
            }
            $lastTs = $ts;
        }
        if ($current !== null) $sessions[] = $current;

        $purges = $this->purgePeriods($serverId);
        $now = (int)strtotime($nowUtc);
        foreach ($sessions as &$s) {
            $start = (int)strtotime($s['started_at']);
            $end = (int)strtotime($s['last_activity_at']) + self::RAID_GAP_SECONDS;
            $s['status'] = $end > $now ? 'ongoing' : 'ended';
            $s['ended_at'] = $end > $now ? null : gmdate('c', $end);
            $s['attackers'] = array_values($s['attackers']);
            usort($s['attackers'], fn($a, $b) => strcmp($a['name'], $b['name']));
            $ids = array_column($s['attackers'], 'id');
            if ($friends === null || $ids === []) $s['classification'] = 'UNCONFIRMED';
            elseif (array_diff($ids, $friends) !== []) $s['classification'] = 'RAID';
            else $s['classification'] = $s['unidentified_hits'] ? 'UNCONFIRMED' : 'OWNER_DAMAGE';
            $s['during_purge'] = false;
            $last = (int)strtotime($s['last_activity_at']);
            foreach ($purges as [$pStart, $pEnd]) {
                if ($start <= ($pEnd ?? PHP_INT_MAX) && $last >= $pStart) { $s['during_purge'] = true; break; }
            }
        }
        unset($s);
        return array_slice(array_reverse($sessions), 0, max(1, min(100, $limit)));
    }

    /**
     * Raid sessions on every base with damage in the last $days, newest first, each with its base
     * attached (owner, position) for the Raids tab and the map's "raid ongoing" badge.
     */
    public function recentRaids(string $serverId, string $nowUtc, int $days = 7, int $limit = 50): array
    {
        $since = (int)strtotime($nowUtc) - max(1, min(30, $days)) * 86400;
        $stmt = $this->pdo->prepare("SELECT DISTINCT asset_id FROM intelligence_asset_activity
            WHERE server_id=:server_id AND activity_type IN ('base_damage','base_object_destroyed') AND occurred_at>=:since");
        $stmt->execute(['server_id'=>$serverId, 'since'=>gmdate('c', $since)]);
        $raids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $assetId) {
            $asset = $this->asset($serverId, (string)$assetId);
            if ($asset === null || $asset['asset_kind'] !== 'base') continue;
            $meta = json_decode((string)$asset['metadata_json'], true);
            $base = ['asset_id'=>$asset['asset_id'], 'identity_scope'=>(string)($meta['identity_scope'] ?? ''), 'state'=>$asset['state'],
                'owner_status'=>$asset['owner_status'], 'owner_player_name'=>$asset['owner_player_name'], 'x'=>$asset['x'], 'z'=>$asset['z']];
            foreach ($this->baseRaids($serverId, (string)$assetId, $nowUtc, 100) as $s) {
                if ((int)strtotime($s['last_activity_at']) < $since) break; // newest first, so the rest are older
                $raids[] = $s + ['base'=>$base];
            }
        }
        usort($raids, fn($a, $b) => strtotime($b['started_at']) <=> strtotime($a['started_at']));
        return array_slice($raids, 0, max(1, min(200, $limit)));
    }

    // [start, end|null] Purge periods from purge_started / purge_ended events.
    private function purgePeriods(string $serverId): array
    {
        $stmt = $this->pdo->prepare("SELECT event_type, timestamp_utc FROM events WHERE server_id=:server_id
            AND event_type IN ('purge_started','purge_ended') ORDER BY timestamp_utc, id");
        $stmt->execute(['server_id'=>$serverId]);
        $periods = [];
        $open = null;
        foreach ($stmt->fetchAll() as $row) {
            $ts = (int)strtotime((string)$row['timestamp_utc']);
            if ($row['event_type'] === 'purge_started') { if ($open === null) $open = $ts; }
            elseif ($open !== null) { $periods[] = [$open, $ts]; $open = null; }
        }
        if ($open !== null) $periods[] = [$open, null];
        return $periods;
    }

    public function analytics(string $serverId, string $sinceUtc): array
    {
        $base=['server_id'=>$serverId,'since'=>$sinceUtc];
        $scalar=function(string $sql,array $params) { $s=$this->pdo->prepare($sql);$s->execute($params);return $s->fetchColumn(); };
        $kills=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND timestamp_utc>=:since AND synthetic=0",$base);
        $deaths=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type IN ('player_killed','player_died') AND timestamp_utc>=:since AND synthetic=0",$base);
        $unique=(int)$scalar("SELECT COUNT(DISTINCT player_id) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND timestamp_utc>=:since AND synthetic=0",$base);
        $longest=$scalar("SELECT MAX(distance) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND timestamp_utc>=:since AND synthetic=0",$base);
        $groups=[];
        foreach (['hour'=>"strftime('%H',timestamp_utc)",'zone'=>'COALESCE(zone_name,\'Unknown\')','weapon'=>'COALESCE(weapon_name,weapon_class,\'Unknown\')'] as $name=>$expr) {
            $s=$this->pdo->prepare("SELECT $expr AS label, COUNT(*) AS count FROM events WHERE server_id=:server_id AND event_type='player_killed' AND timestamp_utc>=:since AND synthetic=0 GROUP BY label ORDER BY count DESC");
            $s->execute($base);$groups[$name]=$s->fetchAll();
        }
        return ['kills'=>$kills,'deaths'=>$deaths,'unique_pvp_players'=>$unique,'longest_kill'=>$longest===false||$longest===null?null:(float)$longest,'kills_by_hour'=>$groups['hour'],'kills_by_zone'=>$groups['zone'],'kills_by_weapon'=>$groups['weapon']];
    }

    public function playerStats(string $serverId, string $playerId): array
    {
        $p=['server_id'=>$serverId,'player_actor'=>$playerId,'player_target'=>$playerId];
        $scalar=function(string $sql,array $params) { $s=$this->pdo->prepare($sql);$s->execute($params);return $s->fetchColumn(); };
        $kills=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player_actor AND synthetic=0",['server_id'=>$serverId,'player_actor'=>$playerId]);
        $deaths=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type IN ('player_killed','player_died') AND (target_player_id=:player_target OR (event_type='player_died' AND player_id=:player_actor)) AND synthetic=0",$p);
        $longest=$scalar("SELECT MAX(distance) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player_actor AND synthetic=0",['server_id'=>$serverId,'player_actor'=>$playerId]);
        return ['kills'=>$kills,'deaths'=>$deaths,'kd'=>$deaths>0?round($kills/$deaths,2):(float)$kills,'longest_kill'=>$longest===false||$longest===null?null:(float)$longest];
    }

    /**
     * Durable, server-scoped combat aggregates.  These methods deliberately
     * only use stored Event Engine rows: live dashboard state is never an
     * input to analytics.
     */
    public function combatSummary(string $serverId, string $nowUtc): array
    {
        $now = strtotime($nowUtc);
        if ($now === false) throw new InvalidArgumentException('Invalid analytics clock.');
        $today = gmdate('Y-m-d\\T00:00:00\\Z', $now);
        $oneHour = gmdate('c', $now - 3600);
        $oneDay = gmdate('c', $now - 86400);
        $sevenDays = gmdate('c', $now - 604800);
        $pvp = "event_type='player_killed' AND synthetic=0";
        $scalar = function (string $sql, array $params = []) { $s = $this->pdo->prepare($sql); $s->execute($params); return $s->fetchColumn(); };
        $base = ['server_id'=>$serverId];
        $countSince = function (string $since) use ($scalar, $base, $pvp): int {
            return (int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND $pvp AND timestamp_utc>=:since", $base + ['since'=>$since]);
        };
        $top = function (string $column) use ($scalar, $base, $pvp) {
            $sql = "SELECT $column AS label, COUNT(*) AS count FROM events WHERE server_id=:server_id AND $pvp AND $column IS NOT NULL AND TRIM($column)<>'' GROUP BY $column ORDER BY count DESC, label ASC LIMIT 1";
            $s = $this->pdo->prepare($sql); $s->execute($base); $row = $s->fetch();
            return $row ?: null;
        };
        $longest = $scalar("SELECT MAX(distance) FROM events WHERE server_id=:server_id AND $pvp AND distance IS NOT NULL", $base);
        $average = $scalar("SELECT AVG(distance) FROM events WHERE server_id=:server_id AND $pvp AND distance IS NOT NULL", $base);
        $players = $scalar("SELECT COUNT(*) FROM (SELECT player_id AS id FROM events WHERE server_id=:server_id AND $pvp AND timestamp_utc>=:today AND player_id IS NOT NULL UNION SELECT target_player_id AS id FROM events WHERE server_id=:server_id AND $pvp AND timestamp_utc>=:today AND target_player_id IS NOT NULL)", $base + ['today'=>$today]);
        $hour = $scalar("SELECT strftime('%H', timestamp_utc) AS label FROM events WHERE server_id=:server_id AND $pvp AND timestamp_utc>=:day GROUP BY label ORDER BY COUNT(*) DESC, label ASC LIMIT 1", $base + ['day'=>$oneDay]);
        return [
            'generated_at'=>gmdate('c', $now), 'today_from'=>$today,
            'kills_today'=>$countSince($today),
            'deaths_today'=>(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND synthetic=0 AND timestamp_utc>=:today AND (event_type='player_killed' OR event_type='player_died')", $base + ['today'=>$today]),
            'pvp_kills_today'=>$countSince($today), 'unique_pvp_players_today'=>(int)$players,
            'kills_last_1h'=>$countSince($oneHour), 'kills_last_24h'=>$countSince($oneDay), 'kills_last_7d'=>$countSince($sevenDays),
            'longest_pvp_kill'=>$longest === null || $longest === false ? null : (float)$longest,
            'average_pvp_kill_distance'=>$average === null || $average === false ? null : round((float)$average, 2),
            'most_active_pvp_zone'=>$top('zone_name'), 'most_used_weapon'=>$top("COALESCE(weapon_name, weapon_class)"),
            'busiest_pvp_hour_utc'=>$hour === false ? null : $hour,
        ];
    }

    public function combatTimeSeries(string $serverId, string $range, string $nowUtc): array
    {
        $ranges = ['24h'=>86400, '7d'=>604800, '30d'=>2592000];
        if (!isset($ranges[$range])) throw new InvalidArgumentException('Unsupported analytics range.');
        $now = strtotime($nowUtc); if ($now === false) throw new InvalidArgumentException('Invalid analytics clock.');
        $bucket = $range === '24h' ? "%Y-%m-%dT%H:00:00Z" : '%Y-%m-%d';
        $from = gmdate('c', $now - $ranges[$range]);
        $params = ['server_id'=>$serverId, 'from'=>$from];
        $group = function (string $where, string $value = 'COUNT(*)') use ($bucket, $params): array {
            $sql = "SELECT strftime('$bucket', timestamp_utc) AS bucket, $value AS value FROM events WHERE server_id=:server_id AND synthetic=0 AND timestamp_utc>=:from AND $where GROUP BY bucket ORDER BY bucket ASC";
            $s = $this->pdo->prepare($sql); $s->execute($params); return $s->fetchAll();
        };
        return ['range'=>$range, 'from'=>$from, 'to'=>gmdate('c', $now), 'bucket'=>$range === '24h' ? 'hour' : 'day',
            'kills'=>$group("event_type='player_killed'"),
            'deaths'=>$group("event_type IN ('player_killed','player_died')"),
            'unique_pvp_players'=>$group("event_type='player_killed'", 'COUNT(DISTINCT player_id)'),
            'average_kill_distance'=>$group("event_type='player_killed' AND distance IS NOT NULL", 'AVG(distance)'),
        ];
    }

    public function zoneCombat(string $serverId, string $fromUtc, int $limit = 20): array
    {
        $params = ['server_id'=>$serverId, 'from'=>$fromUtc];
        $sql = "SELECT COALESCE(NULLIF(TRIM(zone_name),''), 'Unknown') AS zone_name, zone_id,
            SUM(CASE WHEN event_type='player_killed' THEN 1 ELSE 0 END) AS kills,
            SUM(CASE WHEN event_type IN ('player_killed','player_died') THEN 1 ELSE 0 END) AS deaths,
            COUNT(DISTINCT CASE WHEN event_type='player_killed' THEN player_id END) AS unique_players,
            AVG(CASE WHEN event_type='player_killed' AND distance IS NOT NULL THEN distance END) AS average_kill_distance,
            MAX(CASE WHEN event_type='player_killed' AND distance IS NOT NULL THEN distance END) AS longest_kill
            FROM events WHERE server_id=:server_id AND synthetic=0 AND timestamp_utc>=:from
            GROUP BY zone_name, zone_id ORDER BY kills DESC, zone_name ASC LIMIT ".max(1, min(100, $limit));
        $s = $this->pdo->prepare($sql); $s->execute($params); $rows = $s->fetchAll();
        foreach ($rows as &$row) {
            $row['kills']=(int)$row['kills']; $row['deaths']=(int)$row['deaths']; $row['unique_players']=(int)$row['unique_players'];
            $row['average_kill_distance']=$row['average_kill_distance']===null?null:round((float)$row['average_kill_distance'],2);
            $row['longest_kill']=$row['longest_kill']===null?null:(float)$row['longest_kill'];
        }
        return $rows;
    }

    public function weaponCombat(string $serverId, string $fromUtc, int $limit = 20): array
    {
        $params=['server_id'=>$serverId,'from'=>$fromUtc];
        $sql="SELECT COALESCE(NULLIF(TRIM(weapon_name),''), NULLIF(TRIM(weapon_class),''), 'Unknown') AS weapon,
            weapon_class, COUNT(*) AS kills, AVG(distance) AS average_kill_distance, MAX(distance) AS longest_kill
            FROM events WHERE server_id=:server_id AND event_type='player_killed' AND synthetic=0 AND timestamp_utc>=:from
            GROUP BY weapon, weapon_class ORDER BY kills DESC, weapon ASC LIMIT ".max(1,min(100,$limit));
        $s=$this->pdo->prepare($sql);$s->execute($params);$rows=$s->fetchAll();
        $total=array_sum(array_map(function($row){return (int)$row['kills'];},$rows));
        foreach($rows as &$row){$row['kills']=(int)$row['kills'];$row['usage_percent']=$total?round($row['kills']*100/$total,2):0;$row['average_kill_distance']=$row['average_kill_distance']===null?null:round((float)$row['average_kill_distance'],2);$row['longest_kill']=$row['longest_kill']===null?null:(float)$row['longest_kill'];}
        return $rows;
    }

    public function playerCombat(string $serverId, string $playerId, string $nowUtc): array
    {
        $now=strtotime($nowUtc); if($now===false) throw new InvalidArgumentException('Invalid analytics clock.');
        $today=gmdate('Y-m-d\\T00:00:00\\Z',$now); $p=['server_id'=>$serverId,'player'=>$playerId];
        $scalar=function(string $sql,array $params){$s=$this->pdo->prepare($sql);$s->execute($params);return $s->fetchColumn();};
        $kills=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0",$p);
        $deaths=(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND synthetic=0 AND ((event_type='player_killed' AND target_player_id=:player) OR (event_type='player_died' AND player_id=:player))",$p);
        $profile=$this->query($serverId,['player'=>$playerId,'limit'=>1]); $latest=$profile[0]??null;
        $recent=$this->query($serverId,['player'=>$playerId,'limit'=>50]);
        $byWeapon=$this->weaponBreakdownForPlayer($serverId,$playerId); $byZone=$this->zoneBreakdownForPlayer($serverId,$playerId);
        $longest=$scalar("SELECT MAX(distance) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0 AND distance IS NOT NULL",$p);
        $average=$scalar("SELECT AVG(distance) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0 AND distance IS NOT NULL",$p);
        return ['player_id'=>$playerId,'display_name'=>$latest && $latest['player_id']===$playerId?($latest['player_name']?:null):($latest['target_player_name']??null),'last_seen'=>$latest['timestamp_utc']??null,
            'kills'=>$kills,'deaths'=>$deaths,'kd'=>$deaths?round($kills/$deaths,2):(float)$kills,
            'kills_today'=>(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0 AND timestamp_utc>=:today",$p+['today'=>$today]),
            'deaths_today'=>(int)$scalar("SELECT COUNT(*) FROM events WHERE server_id=:server_id AND synthetic=0 AND timestamp_utc>=:today AND ((event_type='player_killed' AND target_player_id=:player) OR (event_type='player_died' AND player_id=:player))",$p+['today'=>$today]),
            'longest_kill'=>$longest===null?null:(float)$longest,'average_kill_distance'=>$average===null?null:round((float)$average,2),
            'recent_combat'=>$recent,'kills_by_weapon'=>$byWeapon,'kills_by_zone'=>$byZone,'last_combat_event'=>$latest];
    }

    public function leaderboards(string $serverId, string $fromUtc, int $limit = 10, int $minimumDeaths = 3): array
    {
        $limit=max(1,min(100,$limit));$p=['server_id'=>$serverId,'from'=>$fromUtc];
        $kills=$this->aggregatePlayers($serverId,$fromUtc,'player_id','player_name',$limit);
        $deaths=$this->aggregatePlayers($serverId,$fromUtc,'target_player_id','target_player_name',$limit);
        $all=$this->aggregatePlayers($serverId,$fromUtc,'player_id','player_name',500);
        $deathMap=[];foreach($this->aggregatePlayers($serverId,$fromUtc,'target_player_id','target_player_name',500) as $row)$deathMap[$row['player_id']]=$row['count'];
        $kd=[];foreach($all as $row){$d=(int)($deathMap[$row['player_id']]??0);if($d<$minimumDeaths)continue;$row['deaths']=$d;$row['kd']=round((int)$row['count']/$d,2);$kd[]=$row;}usort($kd,function($a,$b){return $b['kd']<=>$a['kd']?:$b['count']<=>$a['count'];});
        $longest=$this->playerLongest($serverId,$fromUtc,$limit);
        return ['minimum_deaths_for_kd'=>$minimumDeaths,'most_kills'=>$kills,'most_deaths'=>$deaths,'highest_kd'=>array_slice($kd,0,$limit),'longest_kill'=>$longest,'most_active_pvp_players'=>$kills];
    }

    public function heatmap(string $serverId, string $fromUtc, array $filters, int $limit = 500): array
    {
        $where=["server_id=:server_id","synthetic=0","timestamp_utc>=:from","x IS NOT NULL","z IS NOT NULL"];$p=['server_id'=>$serverId,'from'=>$fromUtc];
        $kind=$filters['kind']??'kills'; if($kind==='kills')$where[]="event_type='player_killed'"; elseif($kind==='deaths')$where[]="event_type IN ('player_killed','player_died')"; else throw new InvalidArgumentException('Unsupported heatmap event kind.');
        if(!empty($filters['zone'])){$where[]='zone_id=:zone';$p['zone']=$filters['zone'];} if(!empty($filters['weapon'])){$where[]='(weapon_class=:weapon OR weapon_name=:weapon)';$p['weapon']=$filters['weapon'];} if(!empty($filters['player'])){$where[]='(player_id=:player OR target_player_id=:player)';$p['player']=$filters['player'];}
        $sql='SELECT timestamp_utc,x,z,zone_id,zone_name,weapon_class,weapon_name,player_id,target_player_id,event_type FROM events WHERE '.implode(' AND ',$where).' ORDER BY timestamp_utc DESC LIMIT '.max(1,min(1000,$limit));
        $s=$this->pdo->prepare($sql);$s->execute($p);return $s->fetchAll();
    }

    public function rivalries(string $serverId, string $fromUtc, int $limit = 50): array
    {
        $sql="SELECT player_id AS killer_id, player_name AS killer_name, target_player_id AS victim_id, target_player_name AS victim_name, COUNT(*) AS kills
              FROM events WHERE server_id=:server_id AND event_type='player_killed' AND synthetic=0 AND timestamp_utc>=:from AND player_id IS NOT NULL AND target_player_id IS NOT NULL
              GROUP BY player_id,target_player_id ORDER BY kills DESC LIMIT ".max(1,min(100,$limit));
        $s=$this->pdo->prepare($sql);$s->execute(['server_id'=>$serverId,'from'=>$fromUtc]);$rows=$s->fetchAll();$byPair=[];foreach($rows as $row)$byPair[$row['killer_id'].'|'.$row['victim_id']]=$row;
        foreach($rows as &$row){$reverse=$byPair[$row['victim_id'].'|'.$row['killer_id']]??null;$row['reverse_kills']=$reverse?(int)$reverse['kills']:0;$row['kills']=(int)$row['kills'];}return $rows;
    }

    private function aggregatePlayers(string $serverId,string $fromUtc,string $id,string $name,int $limit): array
    { $sql="SELECT $id AS player_id, MAX($name) AS player_name, COUNT(*) AS count FROM events WHERE server_id=:server_id AND event_type='player_killed' AND synthetic=0 AND timestamp_utc>=:from AND $id IS NOT NULL GROUP BY $id ORDER BY count DESC, player_name ASC LIMIT ".max(1,min(500,$limit));$s=$this->pdo->prepare($sql);$s->execute(['server_id'=>$serverId,'from'=>$fromUtc]);$rows=$s->fetchAll();foreach($rows as &$r)$r['count']=(int)$r['count'];return $rows; }
    private function playerLongest(string $serverId,string $fromUtc,int $limit): array
    { $sql="SELECT player_id, MAX(player_name) AS player_name, MAX(distance) AS distance FROM events WHERE server_id=:server_id AND event_type='player_killed' AND synthetic=0 AND timestamp_utc>=:from AND player_id IS NOT NULL AND distance IS NOT NULL GROUP BY player_id ORDER BY distance DESC LIMIT ".max(1,min(100,$limit));$s=$this->pdo->prepare($sql);$s->execute(['server_id'=>$serverId,'from'=>$fromUtc]);$rows=$s->fetchAll();foreach($rows as &$r)$r['distance']=(float)$r['distance'];return $rows; }
    private function weaponBreakdownForPlayer(string $serverId,string $playerId): array
    { $sql="SELECT COALESCE(NULLIF(TRIM(weapon_name),''),NULLIF(TRIM(weapon_class),''),'Unknown') AS weapon,weapon_class,COUNT(*) AS kills FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0 GROUP BY weapon,weapon_class ORDER BY kills DESC";$s=$this->pdo->prepare($sql);$s->execute(['server_id'=>$serverId,'player'=>$playerId]);$rows=$s->fetchAll();foreach($rows as &$r)$r['kills']=(int)$r['kills'];return $rows; }
    private function zoneBreakdownForPlayer(string $serverId,string $playerId): array
    { $sql="SELECT COALESCE(NULLIF(TRIM(zone_name),''),'Unknown') AS zone_name,zone_id,COUNT(*) AS kills FROM events WHERE server_id=:server_id AND event_type='player_killed' AND player_id=:player AND synthetic=0 GROUP BY zone_name,zone_id ORDER BY kills DESC";$s=$this->pdo->prepare($sql);$s->execute(['server_id'=>$serverId,'player'=>$playerId]);$rows=$s->fetchAll();foreach($rows as &$r)$r['kills']=(int)$r['kills'];return $rows; }

    // 3-strike PvP enforcement (rule_warning_1/2, rule_kick) and Purge transitions written by Sentinel.
    public function enforcement(string $serverId, string $fromUtc, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $base = "server_id=:server_id AND synthetic=0 AND timestamp_utc>=:from";
        $params = ['server_id'=>$serverId, 'from'=>$fromUtc];
        $rows = function (string $sql) use ($params): array { $s=$this->pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); };
        $rule = "event_type IN ('rule_warning_1','rule_warning_2','rule_kick')";

        $totals = $rows("SELECT SUM(CASE WHEN event_type IN ('rule_warning_1','rule_warning_2') THEN 1 ELSE 0 END) AS warnings,
            SUM(CASE WHEN event_type='rule_kick' THEN 1 ELSE 0 END) AS kicks FROM events WHERE $base AND $rule")[0];
        $offenders = $rows("SELECT player_id, MAX(player_name) AS player_name,
            SUM(CASE WHEN event_type IN ('rule_warning_1','rule_warning_2') THEN 1 ELSE 0 END) AS warnings,
            SUM(CASE WHEN event_type='rule_kick' THEN 1 ELSE 0 END) AS kicks, MAX(timestamp_utc) AS last_at
            FROM events WHERE $base AND $rule AND player_id IS NOT NULL GROUP BY player_id
            ORDER BY kicks DESC, warnings DESC, last_at DESC LIMIT $limit");
        foreach ($offenders as &$o) { $o['warnings']=(int)$o['warnings']; $o['kicks']=(int)$o['kicks']; }
        unset($o);
        $zones = $rows("SELECT COALESCE(NULLIF(TRIM(zone_name),''), 'Unknown') AS zone_name, COUNT(*) AS count
            FROM events WHERE $base AND $rule GROUP BY 1 ORDER BY count DESC, zone_name ASC LIMIT $limit");
        foreach ($zones as &$z) { $z['count']=(int)$z['count']; }
        unset($z);
        $recent = $rows("SELECT event_type, timestamp_utc, player_id, player_name, zone_name, reason FROM events
            WHERE $base AND ($rule OR event_type IN ('purge_warning','purge_started','purge_ended'))
            ORDER BY timestamp_utc DESC, id DESC LIMIT $limit");
        $last = $this->pdo->prepare("SELECT event_type, timestamp_utc, reason FROM events WHERE server_id=:server_id AND synthetic=0
            AND event_type IN ('purge_started','purge_ended') ORDER BY timestamp_utc DESC, id DESC LIMIT 1");
        $last->execute(['server_id'=>$serverId]);

        return ['warnings'=>(int)$totals['warnings'], 'kicks'=>(int)$totals['kicks'], 'offenders'=>$offenders,
            'zones'=>$zones, 'recent'=>$recent, 'last_purge'=>$last->fetch() ?: null];
    }
}
