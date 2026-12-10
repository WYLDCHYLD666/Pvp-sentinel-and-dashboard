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

    override void OnPvPWarning(PlayerBase attacker, PlayerBase victim, string mode, int warningCount, string ammo)
    {
        if (!attacker)
        {
            return;
        }

        string eventType = "rule_warning_1";

        if (warningCount == 2)
        {
            eventType = "rule_warning_2";
        }
        else if (warningCount >= 3)
        {
            eventType = "rule_kick";
        }

        string zoneId;
        string zoneName;
        string zoneType;
        int zonePriority;
        SentinelZoneDefinition zone = SentinelPvPZoneManager.GetInstance().GetWinningZone(attacker.GetPosition());

        if (zone)
        {
            zoneId = zone.id;
            zoneName = zone.name;
            zoneType = zone.type;
            zonePriority = zone.priority;
        }

        string victimName = "unknown";

        if (victim && victim.GetIdentity())
        {
            victimName = victim.GetIdentity().GetName();
        }

        SentinelEventStore.RecordRuleAction(eventType, attacker, zoneId, zoneName, zoneType, zonePriority, "pvp:" + mode, warningCount, "victim=" + victimName + " ammo=" + ammo);
    }

    override void OnPurgeEvent(string eventType, string eventName, int secondsRemaining)
    {
        SentinelEventStore.RecordPurgeEvent(eventType, eventName, secondsRemaining);
    }
}
#endif
