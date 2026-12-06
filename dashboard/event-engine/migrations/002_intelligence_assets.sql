CREATE TABLE IF NOT EXISTS intelligence_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    asset_kind TEXT NOT NULL CHECK (asset_kind IN ('base', 'vehicle')),
    class_name TEXT,
    display_name TEXT,
    owner_status TEXT NOT NULL DEFAULT 'UNKNOWN' CHECK (owner_status IN ('VERIFIED', 'ASSOCIATED', 'UNKNOWN')),
    owner_player_id TEXT,
    owner_player_name TEXT,
    owner_source TEXT,
    state TEXT,
    x REAL,
    y REAL,
    z REAL,
    first_seen_at TEXT NOT NULL,
    last_seen_at TEXT NOT NULL,
    last_activity_at TEXT NOT NULL,
    metadata_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, asset_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_assets_server_kind_seen
    ON intelligence_assets (server_id, asset_kind, last_seen_at DESC);

CREATE TABLE IF NOT EXISTS intelligence_asset_evidence (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    asset_id TEXT NOT NULL,
    source_event_id TEXT NOT NULL,
    player_id TEXT,
    player_name TEXT,
    evidence_type TEXT NOT NULL,
    ownership_state TEXT NOT NULL,
    source TEXT,
    observed_at TEXT NOT NULL,
    details_json TEXT NOT NULL DEFAULT '{}',
    UNIQUE (server_id, asset_id, source_event_id)
);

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
    UNIQUE (server_id, asset_id, source_event_id)
);

CREATE INDEX IF NOT EXISTS idx_intelligence_asset_activity_server_asset_time
    ON intelligence_asset_activity (server_id, asset_id, occurred_at DESC);
