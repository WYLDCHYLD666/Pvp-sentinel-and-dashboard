// Server-side hook into Sentinel's authoritative zone data.
//
// SentinelUI is a client mod and must not compile against the server-only Sentinel mod.
// Instead, Sentinel (loaded with -servermod) registers a subclass of this provider at
// MissionServer init. On clients, and on servers without Sentinel, nothing is registered
// and every caller treats "no provider" as "no zone data".
class SentinelUIZoneProvider
{
    protected static ref SentinelUIZoneProvider s_Provider;

    static void Register(SentinelUIZoneProvider provider)
    {
        s_Provider = provider;
        Print("[SentinelUI] zone provider registered");
    }

    static SentinelUIZoneProvider Get()
    {
        return s_Provider;
    }

    // Lower-case type of the winning zone at a world position, or "" outside every zone.
    string GetZoneTypeAt(vector position)
    {
        return "";
    }

    bool ArePositionsInSamePvPZone(vector firstPosition, vector secondPosition)
    {
        return false;
    }

    void SendMapZones(PlayerBase player)
    {
    }

    // Lets Sentinel record enforcement as events. warningCount 3 means the attacker is about to be kicked.
    void OnPvPWarning(PlayerBase attacker, PlayerBase victim, string mode, int warningCount, string ammo)
    {
    }

    // eventType is purge_warning, purge_started or purge_ended.
    void OnPurgeEvent(string eventType, string eventName, int secondsRemaining)
    {
    }
}
