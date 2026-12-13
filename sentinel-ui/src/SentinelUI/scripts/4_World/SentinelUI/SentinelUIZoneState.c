class SentinelUIZoneProtocol
{
    static const int RPC_ZONE_WARNING = 781943;
    static const int RPC_MAP_ZONE_REQUEST = 781944;
    static const int RPC_MAP_ZONE_HEADER = 781945;
    static const int RPC_MAP_ZONE_DATA = 781946;
    static const int RPC_RULE_REQUEST = 781947;
    static const int RPC_PURGE_STATE = 781948;
    static const int RPC_PUNISHMENT_WARNING = 781949;
    static const int RPC_WELCOME = 781950;
    static const int RPC_SKIN_STATE = 781951;
    static const int RPC_STATS = 781952;
    static const int MAP_PROTOCOL_VERSION = 1;
    static const int RULE_PROTOCOL_VERSION = 1;
    static const int KIND_ENTER_PVP = 1;
    static const int KIND_LEAVE_PVP = 2;
    static const int KIND_PURGE_COUNTDOWN = 20;
    static const int KIND_PURGE_START = 21;
    static const int KIND_PURGE_END = 22;
    static const int KIND_PURGE_SYNC = 23;
    static const int KIND_RESTART_WARNING = 30;
}

class SentinelUIPunishmentState
{
    protected static int s_Sequence;
    protected static int s_WarningCount;
    protected static string s_Message;

    static void Apply(int warningCount, string message)
    {
        s_WarningCount = warningCount;
        s_Message = message;
        s_Sequence++;
    }

    static int GetSequence()
    {
        return s_Sequence;
    }

    static int GetWarningCount()
    {
        return s_WarningCount;
    }

    static string GetMessage()
    {
        return s_Message;
    }

    static void Reset()
    {
        s_Sequence = 0;
        s_WarningCount = 0;
        s_Message = "";
    }
}

class SentinelUIZoneState
{
    protected static int s_Sequence;
    protected static bool s_IsPvP;
    protected static string s_ZoneName;
    protected static string s_ZoneType = "safe";

    static void Apply(int kind, string zoneName, string zoneType)
    {
        zoneType.ToLower();

        if (zoneType == "")
        {
            if (kind == SentinelUIZoneProtocol.KIND_ENTER_PVP)
            {
                zoneType = "pvp";
            }
            else
            {
                zoneType = "safe";
            }
        }

        if (kind == SentinelUIZoneProtocol.KIND_ENTER_PVP)
        {
            s_IsPvP = true;
            s_ZoneName = zoneName;
        }
        else if (kind == SentinelUIZoneProtocol.KIND_LEAVE_PVP)
        {
            s_IsPvP = false;
            s_ZoneName = zoneName;
        }
        else
        {
            return;
        }

        s_ZoneType = zoneType;
        s_Sequence++;
    }

    static int GetSequence()
    {
        return s_Sequence;
    }

    static bool IsPvP()
    {
        return s_IsPvP;
    }

    static string GetZoneName()
    {
        return s_ZoneName;
    }

    static string GetZoneType()
    {
        return s_ZoneType;
    }
}

class SentinelUIPurgeState
{
    protected static int s_Sequence;
    protected static int s_SirenSequence;
    protected static int s_LastKind;
    protected static int s_CountdownSeconds = -1;
    protected static bool s_Active;
    protected static string s_EventName = "Purge";

    static void Apply(int kind, int value, string eventName)
    {
        if (eventName != "")
        {
            s_EventName = eventName;
        }

        if (kind == SentinelUIZoneProtocol.KIND_PURGE_COUNTDOWN)
        {
            s_CountdownSeconds = value;
            s_Active = false;
        }
        else if (kind == SentinelUIZoneProtocol.KIND_PURGE_START)
        {
            s_CountdownSeconds = -1;
            s_Active = true;
            s_SirenSequence++;
        }
        else if (kind == SentinelUIZoneProtocol.KIND_PURGE_END)
        {
            s_CountdownSeconds = -1;
            s_Active = false;
        }
        else if (kind == SentinelUIZoneProtocol.KIND_PURGE_SYNC)
        {
            s_CountdownSeconds = -1;
            s_Active = value == 1;
        }
        else
        {
            return;
        }

        s_LastKind = kind;
        s_Sequence++;
    }

    static void RequestFromServer()
    {
        if (!GetGame() || !GetGame().IsClient())
        {
            return;
        }

        PlayerBase player = PlayerBase.Cast(GetGame().GetPlayer());

        if (!player)
        {
            return;
        }

        ScriptRPC rpc = new ScriptRPC();
        rpc.Write(SentinelUIZoneProtocol.RULE_PROTOCOL_VERSION);
        rpc.Send(player, SentinelUIZoneProtocol.RPC_RULE_REQUEST, true);
    }

    static void Reset()
    {
        s_Sequence = 0;
        s_SirenSequence = 0;
        s_LastKind = 0;
        s_CountdownSeconds = -1;
        s_Active = false;
        s_EventName = "Purge";
    }

    static int GetSequence()
    {
        return s_Sequence;
    }

    static int GetSirenSequence()
    {
        return s_SirenSequence;
    }

    static int GetLastKind()
    {
        return s_LastKind;
    }

    static int GetCountdownSeconds()
    {
        return s_CountdownSeconds;
    }

    static bool IsActive()
    {
        return s_Active;
    }

    static string GetEventName()
    {
        return s_EventName;
    }
}

modded class PlayerBase
{
    protected int m_SentinelUIDamageGateSequence;
    protected bool m_SentinelUIDamageGateOwned;

    override bool EEOnDamageCalculated(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        if (!super.EEOnDamageCalculated(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef))
        {
            return false;
        }

        if (!GetGame() || !GetGame().IsServer() || !source)
        {
            return true;
        }

        PlayerBase attacker = PlayerBase.Cast(source.GetHierarchyRootPlayer());

        if (!attacker || attacker == this)
        {
            return true;
        }

        if (!SentinelUIPunishmentManager.ShouldBlockDamage(attacker, this, ammo))
        {
            return true;
        }

        // Some loaded mods continue their damage chain after this callback returns
        // false. Also close DayZ's authoritative damage gate for the lifetime of the
        // current hit transaction, then release it on the server call queue.
        m_SentinelUIDamageGateSequence++;

        // Only close the gate if nothing else has already closed it (admin god mode, safe zones,
        // other mods). Otherwise releasing it below would wrongly make the player vulnerable again.
        if (GetAllowDamage())
        {
            m_SentinelUIDamageGateOwned = true;
            SetAllowDamage(false);
        }

        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelUIReleaseDamageGate, 250, false, m_SentinelUIDamageGateSequence);
        return false;
    }

    protected void SentinelUIReleaseDamageGate(int sequence)
    {
        if (!GetGame() || !GetGame().IsServer() || sequence != m_SentinelUIDamageGateSequence)
        {
            return;
        }

        if (m_SentinelUIDamageGateOwned)
        {
            m_SentinelUIDamageGateOwned = false;
            SetAllowDamage(true);
        }
    }

    override void OnRPC(PlayerIdentity sender, int rpc_type, ParamsReadContext ctx)
    {
        super.OnRPC(sender, rpc_type, ctx);

        if (rpc_type == SentinelUIZoneProtocol.RPC_RULE_REQUEST && GetGame() && GetGame().IsServer())
        {
            int requestedRuleProtocol;

            if (!ctx.Read(requestedRuleProtocol))
            {
                Print("[SentinelUI] unable to read rule-state request");
                return;
            }

            if (requestedRuleProtocol != SentinelUIZoneProtocol.RULE_PROTOCOL_VERSION)
            {
                Print("[SentinelUI] rejected rule-state request with unsupported protocol " + requestedRuleProtocol.ToString());
                return;
            }

            SentinelUIScheduleBridge.GetInstance().SendStateToPlayer(this);
            SentinelUIScheduleBridge.GetInstance().SendSkinToPlayer(this);
            SentinelUIWelcome.SendIfFirstTime(this);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_MAP_ZONE_REQUEST && GetGame() && GetGame().IsServer())
        {
            int requestedProtocol;

            if (!ctx.Read(requestedProtocol))
            {
                Print("[SentinelUI] unable to read map-zone request");
                return;
            }

            if (requestedProtocol != SentinelUIZoneProtocol.MAP_PROTOCOL_VERSION)
            {
                Print("[SentinelUI] rejected map-zone request with unsupported protocol " + requestedProtocol.ToString());
                return;
            }

            SentinelUIZoneProvider zoneProvider = SentinelUIZoneProvider.Get();

            if (!zoneProvider)
            {
                Print("[SentinelUI] map-zone request ignored: no zone provider registered (is -servermod=@Sentinel loaded?)");
                return;
            }

            zoneProvider.SendMapZones(this);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_ZONE_WARNING)
        {
            if (!GetGame() || !GetGame().IsClient())
            {
                return;
            }

            Param3<int, string, string> payload;

            if (!ctx.Read(payload))
            {
                Print("[SentinelUI] unable to read zone status RPC");
                return;
            }

            SentinelUIZoneState.Apply(payload.param1, payload.param2, payload.param3);
            Print("[SentinelUI] zone status RPC received kind=" + payload.param1.ToString() + " zone=" + payload.param2 + " type=" + payload.param3);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_PURGE_STATE)
        {
            if (!GetGame() || !GetGame().IsClient())
            {
                return;
            }

            Param3<int, int, string> purgePayload;

            if (!ctx.Read(purgePayload))
            {
                Print("[SentinelUI] unable to read Purge state RPC");
                return;
            }

            if (purgePayload.param1 == SentinelUIZoneProtocol.KIND_RESTART_WARNING)
            {
                SentinelUIRestartState.Apply(purgePayload.param2);
                Print("[SentinelUI] restart warning received seconds=" + purgePayload.param2.ToString());
                return;
            }

            SentinelUIPurgeState.Apply(purgePayload.param1, purgePayload.param2, purgePayload.param3);
            Print("[SentinelUI] Purge RPC received kind=" + purgePayload.param1.ToString() + " value=" + purgePayload.param2.ToString() + " event=" + purgePayload.param3);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_PUNISHMENT_WARNING)
        {
            if (!GetGame() || !GetGame().IsClient())
            {
                return;
            }

            Param2<int, string> warningPayload;

            if (!ctx.Read(warningPayload))
            {
                Print("[SentinelUI] unable to read punishment warning RPC");
                return;
            }

            SentinelUIPunishmentState.Apply(warningPayload.param1, warningPayload.param2);
            Print("[SentinelUI] punishment warning received count=" + warningPayload.param1.ToString());
            return;
        }

        if (!GetGame() || !GetGame().IsClient())
        {
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_STATS)
        {
            Param4<int, int, int, int> statsPayload;

            if (!ctx.Read(statsPayload))
            {
                return;
            }

            SentinelUIStatsSync.s_Health = statsPayload.param1;
            SentinelUIStatsSync.s_Water = statsPayload.param2;
            SentinelUIStatsSync.s_Food = statsPayload.param3;
            SentinelUIStatsSync.s_Blood = statsPayload.param4;
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_SKIN_STATE)
        {
            Param1<bool> skinPayload;

            if (!ctx.Read(skinPayload))
            {
                Print("[SentinelUI] unable to read skin RPC");
                return;
            }

            SentinelUISkin.SetEnabled(skinPayload.param1);
            Print("[SentinelUI] inventory skin enabled=" + skinPayload.param1.ToString());
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_WELCOME)
        {
            Param1<string> welcomePayload;

            if (!ctx.Read(welcomePayload))
            {
                Print("[SentinelUI] unable to read welcome RPC");
                return;
            }

            SentinelUIWelcomeState.Set(welcomePayload.param1);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_MAP_ZONE_HEADER)
        {
            int headerProtocol;
            int revision;
            int zoneCount;

            if (!ctx.Read(headerProtocol) || !ctx.Read(revision) || !ctx.Read(zoneCount))
            {
                Print("[SentinelUI] unable to read map-zone header");
                return;
            }

            if (headerProtocol != SentinelUIZoneProtocol.MAP_PROTOCOL_VERSION)
            {
                Print("[SentinelUI] ignored map-zone header with unsupported protocol " + headerProtocol.ToString());
                return;
            }

            SentinelUIMapZoneStore.BeginResponse(revision, zoneCount);
            return;
        }

        if (rpc_type == SentinelUIZoneProtocol.RPC_MAP_ZONE_DATA)
        {
            int dataProtocol;
            int dataRevision;
            string zoneId;
            string zoneName;
            string zoneType;
            string zoneShape;
            int zonePriority;
            float zoneRadius;
            ref array<float> coordinates = new array<float>();

            if (!ctx.Read(dataProtocol) || !ctx.Read(dataRevision) || !ctx.Read(zoneId) || !ctx.Read(zoneName) || !ctx.Read(zoneType) || !ctx.Read(zoneShape) || !ctx.Read(zonePriority) || !ctx.Read(zoneRadius) || !ctx.Read(coordinates))
            {
                Print("[SentinelUI] unable to read map-zone data");
                return;
            }

            if (dataProtocol != SentinelUIZoneProtocol.MAP_PROTOCOL_VERSION)
            {
                Print("[SentinelUI] ignored map-zone data with unsupported protocol " + dataProtocol.ToString());
                return;
            }

            SentinelUIMapZoneStore.ReceiveZone(dataRevision, zoneId, zoneName, zoneType, zoneShape, zonePriority, zoneRadius, coordinates);
        }
    }
}
