// Exact health, water and food % for the Sentinel HUD. DayZ only sends the client a warning level,
// so the server sends each player their own numbers every few seconds while the skin is on.
class SentinelUIStatsSync
{
    static const int INTERVAL_MS = 2000;

    // Client copy; -1 until the first update arrives.
    static int s_Health = -1;
    static int s_Water = -1;
    static int s_Food = -1;

    static void Start()
    {
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelUIStatsSync.Tick, INTERVAL_MS, true);
    }

    static void Tick()
    {
        if (!SentinelUIScheduleBridge.GetInstance().IsInventorySkinEnabled())
        {
            return;
        }

        array<Man> players = new array<Man>();
        GetGame().GetPlayers(players);
        foreach (Man man : players)
        {
            PlayerBase player = PlayerBase.Cast(man);
            if (!player || !player.GetIdentity() || !player.IsAlive())
            {
                continue;
            }

            Param3<int, int, int> payload = new Param3<int, int, int>(HealthPercent(player), StatPercent(player.GetStatWater()), StatPercent(player.GetStatEnergy()));
            GetGame().RPCSingleParam(player, SentinelUIZoneProtocol.RPC_STATS, payload, false, player.GetIdentity());
        }
    }

    static int HealthPercent(PlayerBase player)
    {
        float max = player.GetMaxHealth("", "Health");
        if (max <= 0)
        {
            return 0;
        }

        return Percent(player.GetHealth("", "Health"), max);
    }

    static int StatPercent(PlayerStat<float> stat)
    {
        if (!stat || stat.GetMax() <= 0)
        {
            return 0;
        }

        return Percent(stat.Get(), stat.GetMax());
    }

    static int Percent(float value, float max)
    {
        return Math.Clamp(Math.Round(value / max * 100), 0, 100);
    }

    static void SelfCheck()
    {
        int failures;
        if (Percent(2500, 5000) != 50) failures++;
        if (Percent(0, 5000) != 0) failures++;
        if (Percent(6000, 5000) != 100) failures++;
        if (Percent(-5, 100) != 0) failures++;
        if (Percent(99.6, 100) != 100) failures++;
        Print("[SentinelUI] stats self-check failures=" + failures.ToString());
    }
}
