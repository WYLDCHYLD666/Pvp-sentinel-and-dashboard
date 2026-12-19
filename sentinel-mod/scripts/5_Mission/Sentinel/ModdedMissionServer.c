modded class MissionServer
{
    override void OnMissionFinish()
    {
        // Entities deleted from here on are shutdown cleanup, not removals.
        SentinelAssetIndex.BeginShutdown();
        super.OnMissionFinish();
    }

    override void OnInit()
    {
        super.OnInit();

        Print(SentinelConstants.LOG_PREFIX + " ==================================================");
        Print(SentinelConstants.LOG_PREFIX + " loading " + SentinelVersion.DISPLAY_NAME + " " + SentinelVersion.BUILD_ID);
        Print(SentinelConstants.LOG_PREFIX + " server profile target: " + SentinelConstants.PROFILE_DIR);

        SentinelLogger.Init();
        SentinelPvPZoneManager.GetInstance().Init();
        SentinelBunkerGarage.Start();

#ifdef SentinelUI
        SentinelUIZoneProvider.Register(new SentinelZoneProviderForUI());
        Print(SentinelConstants.LOG_PREFIX + " SentinelUI bridge enabled (zone updates, map zones, protected zones)");
#else
        Print(SentinelConstants.LOG_PREFIX + " SentinelUI not loaded; UI bridge disabled");
#endif
        SentinelLogger.ScanPlayersOnce();
        SentinelLogger.StartPlayerScanTimer();

        Print(SentinelConstants.LOG_PREFIX + " MissionServer initialized " + SentinelVersion.BUILD_ID);
        Print(SentinelConstants.LOG_PREFIX + " ==================================================");
    }

    override void OnClientReadyEvent(PlayerIdentity identity, PlayerBase player)
    {
        super.OnClientReadyEvent(identity, player);
        SentinelSessionManager.MarkPlayerConnected(identity);
        SentinelLogger.ScanPlayersOnce();
    }

    override void OnClientDisconnectedEvent(PlayerIdentity identity, PlayerBase player, int logoutTime, bool authFailed)
    {
        super.OnClientDisconnectedEvent(identity, player, logoutTime, authFailed);
        SentinelSessionManager.MarkPlayerDisconnected(identity);
        SentinelLogger.ScanPlayersOnce();
    }
}
