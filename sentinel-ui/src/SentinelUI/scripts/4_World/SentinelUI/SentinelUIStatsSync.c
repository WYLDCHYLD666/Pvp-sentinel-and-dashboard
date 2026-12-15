// Exact health, blood, water and food % for the Sentinel HUD. DayZ only sends the client a warning level,
// so the server sends each player their own numbers every few seconds while the skin is on.
class SentinelUIStatsSync
{
    static const int INTERVAL_MS = 2000;

    // Client copy; -1 until the first update arrives.
    static int s_Health = -1;
    static int s_Water = -1;
    static int s_Food = -1;
    static int s_Blood = -1;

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

            Param4<int, int, int, int> payload = new Param4<int, int, int, int>(ZonePercent(player, "Health"), StatPercent(player.GetStatWater()), StatPercent(player.GetStatEnergy()), ZonePercent(player, "Blood"));
            GetGame().RPCSingleParam(player, SentinelUIZoneProtocol.RPC_STATS, payload, false, player.GetIdentity());
        }
    }

    static int ZonePercent(PlayerBase player, string healthType)
    {
        float max = player.GetMaxHealth("", healthType);
        if (max <= 0)
        {
            return 0;
        }

        return Percent(player.GetHealth("", healthType), max);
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

    // Green at 100%, yellow at 50%, red at 0% (the stamina bar's colours).
    static int PercentColor(int pct)
    {
        pct = Math.Clamp(pct, 0, 100);
        int red = 255;
        int green = 200;
        if (pct > 50)
        {
            red = 255 * (100 - pct) / 50;
        }
        else
        {
            green = 200 * pct / 50;
        }

        return ARGB(255, red, green, 40);
    }

    static void SelfCheck()
    {
        int failures;
        if (Percent(2500, 5000) != 50) failures++;
        if (Percent(0, 5000) != 0) failures++;
        if (Percent(6000, 5000) != 100) failures++;
        if (Percent(-5, 100) != 0) failures++;
        if (Percent(99.6, 100) != 100) failures++;
        if (PercentColor(100) != ARGB(255, 0, 200, 40)) failures++;
        if (PercentColor(50) != ARGB(255, 255, 200, 40)) failures++;
        if (PercentColor(0) != ARGB(255, 255, 0, 40)) failures++;
        if (PercentColor(150) != ARGB(255, 0, 200, 40)) failures++;
        Print("[SentinelUI] stats self-check failures=" + failures.ToString());
    }
}
