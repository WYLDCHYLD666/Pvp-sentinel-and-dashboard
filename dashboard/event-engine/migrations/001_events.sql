CREATE TABLE IF NOT EXISTS events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    server_id TEXT NOT NULL,
    source_event_id TEXT NOT NULL,
    session_id TEXT NOT NULL,
    sequence INTEGER,
    event_type TEXT NOT NULL,
    timestamp_utc TEXT NOT NULL,
    player_id TEXT,
    player_name TEXT,
    target_player_id TEXT,
    target_player_name TEXT,
    x REAL,
    y REAL,
    z REAL,
    target_x REAL,
    target_y REAL,
    target_z REAL,
    zone_id TEXT,
    zone_name TEXT,
    weapon_class TEXT,
    weapon_name TEXT,
    distance REAL,
    reason TEXT,
    metadata_json TEXT NOT NULL DEFAULT '{}',
    synthetic INTEGER NOT NULL DEFAULT 0,
    ingested_at TEXT NOT NULL,
    UNIQUE (server_id, source_event_id)
);

CREATE INDEX IF NOT EXISTS idx_events_server_time ON events (server_id, timestamp_utc);
CREATE INDEX IF NOT EXISTS idx_events_server_type_time ON events (server_id, event_type, timestamp_utc);
CREATE INDEX IF NOT EXISTS idx_events_server_player_time ON events (server_id, player_id, timestamp_utc);
CREATE INDEX IF NOT EXISTS idx_events_server_target_time ON events (server_id, target_player_id, timestamp_utc);

CREATE TABLE IF NOT EXISTS event_ingestion_state (
    server_id TEXT PRIMARY KEY,
    last_successful_ingestion TEXT,
    events_processed INTEGER NOT NULL DEFAULT 0,
    events_inserted INTEGER NOT NULL DEFAULT 0,
    duplicates_ignored INTEGER NOT NULL DEFAULT 0,
    invalid_events_rejected INTEGER NOT NULL DEFAULT 0,
    last_source_session TEXT,
    last_source_sequence INTEGER,
    last_error TEXT
);
