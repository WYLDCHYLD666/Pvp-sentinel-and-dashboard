// Wall, gate and door destruction (2026-12-12).
// DayZ reports a part broken by damage with no player (BaseBuildingBase.EEHealthLevelChanged
// passes null), so the attacker is the last player who hit that exact part, if that was recent.
// The event says which kind of evidence it has; nobody is guessed beyond that.
class SentinelPartHit
{
    string attacker_id;
    string attacker_name;
    string ammo;
    int at_ms;
}

class SentinelPartHits
{
    static const int LAST_HIT_MS = 60000;
    static const int MAX_TRACKED = 5000;
    private static ref map<string, ref SentinelPartHit> s_Hits = new map<string, ref SentinelPartHit>();

    static string Key(int entityId, string zone)
    {
        string z = zone;
        z.ToLower();
        return entityId.ToString() + "|" + z;
    }

    static void Remember(int entityId, string zone, string attackerId, string attackerName, string ammo, int nowMs)
    {
        if (zone == "" || attackerId == "")
        {
            return;
        }

        // shortcut: past MAX_TRACKED parts the memory is simply wiped; raise it if busy servers lose attackers.
        if (s_Hits.Count() >= MAX_TRACKED)
        {
            s_Hits.Clear();
        }

        SentinelPartHit hit = new SentinelPartHit();
        hit.attacker_id = attackerId;
        hit.attacker_name = attackerName;
        hit.ammo = ammo;
        hit.at_ms = nowMs;
        s_Hits.Set(Key(entityId, zone), hit);
    }

    // The last player to hit this part within LAST_HIT_MS, or null. Forgets the part either way.
    static SentinelPartHit TakeRecent(int entityId, string zone, int nowMs)
    {
        string key = Key(entityId, zone);
        SentinelPartHit hit = s_Hits.Get(key);
        s_Hits.Remove(key);
        if (!hit || nowMs - hit.at_ms > LAST_HIT_MS)
        {
            return null;
        }
        return hit;
    }

    // Vanilla parts: wall_gate (gate), wall_*_up/down (wall), level_N_wall_* (watchtower wall).
    // Gate is checked first because "wall_gate" also contains "wall".
    static string PartKind(string partName)
    {
        string p = partName;
        p.ToLower();
        if (p.Contains("gate"))
        {
            return "gate";
        }
        if (p.Contains("door"))
        {
            return "door";
        }
        if (p.Contains("wall") || p.Contains("fence"))
        {
            return "wall";
        }
        return "other";
    }

    static void Reset()
    {
        s_Hits.Clear();
    }

    // Called from BaseBuildingBase.OnPartDestroyedServer.
    static void OnPartDestroyed(BaseBuildingBase obj, Man player, string partName, bool connected)
    {
        // Parts that fall because the part under them broke are not separate kills.
        if (!obj || connected || !SentinelAssetIndex.Enabled())
        {
            return;
        }

        SentinelAssetRecord rec = SentinelAssetIndex.BaseRecordOf(obj);
        if (!rec || rec.id == "")
        {
            return;
        }

        int nowMs = GetGame().GetTime();
        string evidence = "unknown";
        string attackerId = "";
        string attackerName = "";
        string ammo = "";
        int secondsSinceHit = -1;

        PlayerBase actor = PlayerBase.Cast(player);
        if (actor && actor.GetIdentity())
        {
            evidence = "player_action";
            attackerId = actor.GetIdentity().GetId();
            attackerName = actor.GetIdentity().GetName();
        }
        else
        {
            SentinelPartHit hit = TakeRecent(obj.GetID(), partName, nowMs);
            if (hit)
            {
                evidence = "last_hit";
                attackerId = hit.attacker_id;
                attackerName = hit.attacker_name;
                ammo = hit.ammo;
                secondsSinceHit = (nowMs - hit.at_ms) / 1000;
            }
        }

        string json = "{\"part\": \"" + SentinelEventStore.EscapeJsonPublic(partName) + "\"";
        json += ", \"part_kind\": \"" + PartKind(partName) + "\"";
        json += ", \"object_class\": \"" + SentinelEventStore.EscapeJsonPublic(obj.GetType()) + "\"";
        json += ", \"attacker_evidence\": \"" + evidence + "\"";
        json += ", \"seconds_since_hit\": " + secondsSinceHit.ToString();
        json += ", \"attackers\": [";
        if (attackerId != "")
        {
            json += "{\"id\": \"" + SentinelEventStore.EscapeJsonPublic(attackerId) + "\", \"name\": \"" + SentinelEventStore.EscapeJsonPublic(attackerName) + "\"}";
        }
        json += "], \"ammo\": [";
        if (ammo != "")
        {
            json += "\"" + SentinelEventStore.EscapeJsonPublic(ammo) + "\"";
        }
        json += "]}";

        SentinelEventStore.RecordAssetDamageEvent("base_object_destroyed", attackerName, attackerId, rec, obj.GetPosition(), json);
    }
}
