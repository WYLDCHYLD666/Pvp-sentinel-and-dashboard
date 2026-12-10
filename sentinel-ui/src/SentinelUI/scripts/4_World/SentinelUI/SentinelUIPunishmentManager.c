class SentinelUIPunishmentManager
{
    static const int WARNING_COOLDOWN_MS = 1500;
    protected static ref map<string, int> s_WarningCounts = new map<string, int>();
    protected static ref map<string, int> s_LastWarningTimes = new map<string, int>();

    static bool ShouldBlockDamage(PlayerBase attacker, PlayerBase victim, string ammo)
    {
        SentinelUIZoneProvider zoneProvider = SentinelUIZoneProvider.Get();

        if (!zoneProvider)
        {
            // Without Sentinel there is no zone data to judge PvP against. Never block (or punish) blindly.
            return false;
        }

        // PvP rules are for real players. AI soldiers (Expansion AI) are PlayerBase with no identity:
        // shooting one is never blocked or punished.
        if (!victim.GetIdentity())
        {
            return false;
        }

        // Purge: the whole map is PvP, except admin and trader zones, which stay protected.
        if (SentinelUIEnforcementState.IsPurgeActive())
        {
            if (IsProtectedZone(zoneProvider, attacker.GetPosition()) || IsProtectedZone(zoneProvider, victim.GetPosition()))
            {
                RegisterWarning(attacker, victim, "PROTECTED_ZONE", ammo);
                return true;
            }

            return false;
        }

        if (!SentinelUIEnforcementState.ArePunishmentsEnabled())
        {
            return false;
        }

        bool legalDamage;
        string mode = SentinelUIEnforcementState.GetPvPMode();

        if (mode == "WHOLE_MAP_KOS")
        {
            legalDamage = true;
        }
        else if (mode == "ZONE_ONLY")
        {
            legalDamage = zoneProvider.ArePositionsInSamePvPZone(attacker.GetPosition(), victim.GetPosition());
        }

        if (legalDamage)
        {
            return false;
        }

        RegisterWarning(attacker, victim, mode, ammo);
        return true;
    }

    protected static bool IsProtectedZone(SentinelUIZoneProvider zoneProvider, vector position)
    {
        string zoneType = zoneProvider.GetZoneTypeAt(position);
        zoneType.ToLower();
        return zoneType == "admin" || zoneType == "trader";
    }

    protected static void RegisterWarning(PlayerBase attacker, PlayerBase victim, string mode, string ammo)
    {
        PlayerIdentity attackerIdentity = attacker.GetIdentity();

        if (!attackerIdentity)
        {
            return;
        }

        string uid = attackerIdentity.GetId();
        int now = GetGame().GetTime();
        int lastWarning;

        if (s_LastWarningTimes.Contains(uid))
        {
            lastWarning = s_LastWarningTimes.Get(uid);
        }

        if ((now - lastWarning) < WARNING_COOLDOWN_MS)
        {
            return;
        }

        int count;

        if (s_WarningCounts.Contains(uid))
        {
            count = s_WarningCounts.Get(uid);
        }

        count++;
        s_WarningCounts.Set(uid, count);
        s_LastWarningTimes.Set(uid, now);

        string message = "SHOOTING OUTSIDE A PVP ZONE";

        if (mode == "SAFE")
        {
            message = "PVP IS DISABLED IN SAFE MODE";
        }
        else if (mode == "PROTECTED_ZONE")
        {
            message = "NO PVP IN ADMIN OR TRADER ZONES";
        }

        Param2<int, string> payload = new Param2<int, string>(count, message);
        GetGame().RPCSingleParam(attacker, SentinelUIZoneProtocol.RPC_PUNISHMENT_WARNING, payload, true, attackerIdentity);

        string victimName = "unknown";
        if (victim.GetIdentity())
        {
            victimName = victim.GetIdentity().GetName();
        }

        Print("[SentinelUI] blocked illegal PvP warning=" + count.ToString() + " attacker=" + attackerIdentity.GetName() + " victim=" + victimName + " mode=" + mode + " ammo=" + ammo);

        // Before the kick, while the attacker's identity is still valid.
        if (SentinelUIZoneProvider.Get())
        {
            SentinelUIZoneProvider.Get().OnPvPWarning(attacker, victim, mode, count, ammo);
        }

        if (count >= 3)
        {
            Print("[SentinelUI] kicking player after third prohibited PvP warning attacker=" + attackerIdentity.GetName() + " uid=" + uid);
            GetGame().DisconnectPlayer(attackerIdentity, uid);
            s_WarningCounts.Remove(uid);
            s_LastWarningTimes.Remove(uid);
        }
    }
}
