-- Durable, server-isolated projection tables for canonical Sentinel events.
-- Ownership is always explicitly VERIFIED, ASSOCIATED, or UNKNOWN.

CREATE TABLE IF NOT EXISTS intelligence_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    asset_kind TEXT NOT NULL CHECK (asset_kind IN ('base', 'vehicle')),
    class_name TEXT,
    display_name TEXT,
    owner_status TEXT NOT NULL CHECK (owner_status IN ('VERIFIED', 'ASSOCIATED', 'UNKNOWN')) DEFAULT 'UNKNOWN',
    owner_player_id TEXT,
    owner_player_name TEXT,
    owner_source TEXT,
    state TEXT,
    x REAL,
    y REAL,
    z REAL,
    first_seen_at TEXT NOT NULL,
    last_seen_at TEXT NOT NULL,
    last_activity_at TEXT,
    metadata_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, asset_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_assets_server_kind_state
    ON intelligence_assets (server_id, asset_kind, state);
CREATE INDEX IF NOT EXISTS idx_intelligence_assets_server_owner
    ON intelligence_assets (server_id, owner_player_id);
CREATE INDEX IF NOT EXISTS idx_intelligence_assets_server_seen
    ON intelligence_assets (server_id, last_seen_at DESC);

CREATE TABLE IF NOT EXISTS intelligence_asset_evidence (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    source_event_id TEXT NOT NULL,
    player_id TEXT,
    player_name TEXT,
    evidence_type TEXT NOT NULL,
    ownership_state TEXT NOT NULL CHECK (ownership_state IN ('VERIFIED', 'ASSOCIATED', 'UNKNOWN')),
    source TEXT,
    observed_at TEXT NOT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, source_event_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_evidence_server_asset_time
    ON intelligence_asset_evidence (server_id, asset_id, observed_at DESC);
CREATE INDEX IF NOT EXISTS idx_intelligence_evidence_server_player
    ON intelligence_asset_evidence (server_id, player_id);

CREATE TABLE IF NOT EXISTS intelligence_asset_activity (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    source_event_id TEXT NOT NULL,
    activity_type TEXT NOT NULL,
    player_id TEXT,
    player_name TEXT,
    occurred_at TEXT NOT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, source_event_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_activity_server_asset_time
    ON intelligence_asset_activity (server_id, asset_id, occurred_at DESC);

CREATE TABLE IF NOT EXISTS intelligence_vehicle_positions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    sampled_at TEXT NOT NULL,
    x REAL NOT NULL,
    y REAL,
    z REAL NOT NULL,
    reason TEXT,
    source_event_id TEXT UNIQUE,
    details_json TEXT NOT NULL DEFAULT '{}'
);

CREATE INDEX IF NOT EXISTS idx_intelligence_vehicle_positions_server_asset_time
    ON intelligence_vehicle_positions (server_id, asset_id, sampled_at DESC);

CREATE TABLE IF NOT EXISTS intelligence_base_raids (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    raid_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    started_at TEXT NOT NULL,
    last_activity_at TEXT NOT NULL,
    ended_at TEXT,
    status TEXT NOT NULL,
    metadata_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, raid_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_raids_server_asset_time
    ON intelligence_base_raids (server_id, asset_id, last_activity_at DESC);
