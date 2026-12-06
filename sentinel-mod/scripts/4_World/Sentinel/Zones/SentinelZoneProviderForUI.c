#ifdef SentinelUI
// Exposes Sentinel's authoritative zones to SentinelUI on the server.
// SentinelUI never references Sentinel directly; Sentinel registers this provider at
// MissionServer init (see ModdedMissionServer.c).
class SentinelZoneProviderForUI : SentinelUIZoneProvider
{
    override string GetZoneTypeAt(vector position)
    {
        SentinelZoneDefinition zone = SentinelPvPZoneManager.GetInstance().GetWinningZone(position);

        if (!zone)
        {
            return "";
        }

        string zoneType = zone.type;
        zoneType.ToLower();
        return zoneType;
    }

    override bool ArePositionsInSamePvPZone(vector firstPosition, vector secondPosition)
    {
        return SentinelPvPZoneManager.GetInstance().ArePositionsInSamePvPZone(firstPosition, secondPosition);
    }

    override void SendMapZones(PlayerBase player)
    {
        SentinelPvPZoneManager.GetInstance().SentinelUISendMapZones(player);
    }
}
#endif
