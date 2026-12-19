class SentinelAssetIntelligenceConfig
{
    int scan_interval_ms = 60000;
    float scan_radius_metres = 250.0;
    float vehicle_id_match_radius_metres = 80.0;
    float base_cluster_radius_metres = 60.0;
    float base_id_match_radius_metres = 100.0;
    int active_within_seconds = 86400;
    int recently_active_within_seconds = 259200;
    int inactive_within_seconds = 604800;
    int raid_inactivity_seconds = 900;

    // Block 1 (v0.11): lifecycle index instead of the radius scan. Off by default;
    // when false the v0.10.1 observer/registry path runs unchanged.
    bool asset_capture_v1_enabled = false;
    bool self_test_on_start = false;
    int snapshot_interval_ms = 60000;
    int snapshot_settle_seconds = 120;
    int damage_aggregate_ms = 30000;

    // Delete living zombies inside trader zones (v0.11.0-alpha14).
    bool trader_zone_zombie_removal_enabled = true;
}

class SentinelAssetIntelligenceSettings
{
    private static ref SentinelAssetIntelligenceConfig s_Config;

    static SentinelAssetIntelligenceConfig Get()
    {
        if (s_Config)
        {
            return s_Config;
        }

        s_Config = new SentinelAssetIntelligenceConfig();
        string error;
        if (FileExist(SentinelConstants.ASSET_INTELLIGENCE_CONFIG_FILE))
        {
            if (!SentinelJsonFileLoader<SentinelAssetIntelligenceConfig>.LoadFile(SentinelConstants.ASSET_INTELLIGENCE_CONFIG_FILE, s_Config, error))
            {
                Print(SentinelConstants.LOG_PREFIX + " asset intelligence config load failed: " + error);
                s_Config = new SentinelAssetIntelligenceConfig();
            }
            else if (!SentinelJsonFileLoader<SentinelAssetIntelligenceConfig>.SaveFile(SentinelConstants.ASSET_INTELLIGENCE_CONFIG_FILE, s_Config, error))
            {
                // Re-save so keys added in newer versions appear with their defaults.
                Print(SentinelConstants.LOG_PREFIX + " asset intelligence config save failed: " + error);
            }
        }
        else if (!SentinelJsonFileLoader<SentinelAssetIntelligenceConfig>.SaveFile(SentinelConstants.ASSET_INTELLIGENCE_CONFIG_FILE, s_Config, error))
        {
            Print(SentinelConstants.LOG_PREFIX + " asset intelligence config save failed: " + error);
        }

        return s_Config;
    }
}
