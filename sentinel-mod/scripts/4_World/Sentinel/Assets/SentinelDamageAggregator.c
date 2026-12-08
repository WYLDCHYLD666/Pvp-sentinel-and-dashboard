// Damage aggregation (Block 1): one event per asset per window
// (damage_aggregate_ms, default 30 s) instead of one file write per hit.
class SentinelDamageWindow
{
    int opened_ms;
    int hits;
    float total;
    ref array<string> attacker_ids = new array<string>();
    ref array<string> attacker_names = new array<string>();
    ref array<string> ammo = new array<string>();
    ref SentinelAssetRecord rec;
    vector pos;
}

class SentinelDamageAggregator
{
    private static ref map<string, ref SentinelDamageWindow> s_Windows = new map<string, ref SentinelDamageWindow>();

    static int WindowMs()
    {
        int ms = SentinelAssetIntelligenceSettings.Get().damage_aggregate_ms;
        if (ms < 1000)
        {
            ms = 30000;
        }
        return ms;
    }

    // True when this hit opens a new window for the asset.
    static bool Add(string assetId, string attackerId, string attackerName, string ammo, float damage, int nowMs)
    {
        SentinelDamageWindow window = s_Windows.Get(assetId);
        if (window && nowMs - window.opened_ms >= WindowMs())
        {
            Emit(window);
            s_Windows.Remove(assetId);
            window = null;
        }

        bool opened = false;
        if (!window)
        {
            window = new SentinelDamageWindow();
            window.opened_ms = nowMs;
            s_Windows.Set(assetId, window);
            opened = true;
        }

        window.hits++;
        window.total += damage;
        if (attackerId != "" && window.attacker_ids.Find(attackerId) < 0)
        {
            window.attacker_ids.Insert(attackerId);
            window.attacker_names.Insert(attackerName);
        }
        if (ammo != "" && window.ammo.Find(ammo) < 0)
        {
            window.ammo.Insert(ammo);
        }
        return opened;
    }

    // Which asset record and position the open window belongs to.
    static void SetContext(string assetId, SentinelAssetRecord rec, vector pos)
    {
        SentinelDamageWindow window = s_Windows.Get(assetId);
        if (window)
        {
            window.rec = rec;
            window.pos = pos;
        }
    }

    static void FlushDue(int nowMs)
    {
        array<string> due = new array<string>();
        foreach (string assetId, SentinelDamageWindow window : s_Windows)
        {
            if (nowMs - window.opened_ms >= WindowMs())
            {
                due.Insert(assetId);
            }
        }
        foreach (string key : due)
        {
            Emit(s_Windows.Get(key));
            s_Windows.Remove(key);
        }
    }

    static void FlushNow()
    {
        FlushDue(GetGame().GetTime());
    }

    static void Reset()
    {
        s_Windows.Clear();
    }

    static PlayerBase AttackerOf(EntityAI source)
    {
        if (!source)
        {
            return null;
        }
        return PlayerBase.Cast(source.GetHierarchyRootPlayer());
    }

    // Called from EEHitBy when the flag is on.
    static void OnHit(EntityAI target, SentinelAssetRecord rec, TotalDamageResult damageResult, EntityAI source, string ammo)
    {
        if (!rec || rec.id == "")
        {
            return;
        }

        string attackerId = "";
        string attackerName = "";
        PlayerBase attacker = AttackerOf(source);
        if (attacker && attacker.GetIdentity())
        {
            attackerId = attacker.GetIdentity().GetId();
            attackerName = attacker.GetIdentity().GetName();
        }

        float damage = 0;
        if (damageResult)
        {
            damage = damageResult.GetHighestDamage("Health");
        }

        if (Add(rec.id, attackerId, attackerName, ammo, damage, GetGame().GetTime()))
        {
            GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelDamageAggregator.FlushNow, WindowMs() + 250, false);
        }
        SetContext(rec.id, rec, target.GetPosition());
    }

    // Hits that did no damage (protected by a safe zone or godmode) are not damage.
    static bool Reportable(float total)
    {
        return total > 0;
    }

    private static void Emit(SentinelDamageWindow window)
    {
        if (!window || !window.rec || window.rec.id == "" || !Reportable(window.total))
        {
            return;
        }

        string eventType = "base_damage";
        if (window.rec.kind == "vehicle")
        {
            eventType = "vehicle_damaged";
        }

        string json = "{\"hits\": " + window.hits.ToString() + ", \"total\": " + window.total.ToString() + ", \"attackers\": [";
        for (int i = 0; i < window.attacker_ids.Count(); i++)
        {
            if (i > 0)
            {
                json += ", ";
            }
            json += "{\"id\": \"" + SentinelEventStore.EscapeJsonPublic(window.attacker_ids.Get(i)) + "\", \"name\": \"" + SentinelEventStore.EscapeJsonPublic(window.attacker_names.Get(i)) + "\"}";
        }
        json += "], \"ammo\": [";
        for (int j = 0; j < window.ammo.Count(); j++)
        {
            if (j > 0)
            {
                json += ", ";
            }
            json += "\"" + SentinelEventStore.EscapeJsonPublic(window.ammo.Get(j)) + "\"";
        }
        json += "]}";

        // The event's player is the first identified attacker, if any; an
        // unidentified source stays blank rather than guessed.
        string firstId = "";
        string firstName = "";
        if (window.attacker_ids.Count() > 0)
        {
            firstId = window.attacker_ids.Get(0);
            firstName = window.attacker_names.Get(0);
        }
        SentinelEventStore.RecordAssetDamageEvent(eventType, firstName, firstId, window.rec, window.pos, json);
    }
}
