// Stable asset identity (Block 1). IDs come only from engine persistence or
// Expansion's own IDs; an asset without either stays PENDING (empty ID).
class SentinelAssetIdentity
{
    // Expansion may number its first territory 0, so "none" is -1.
    static const int NO_TERRITORY = -1;

    static string FormatPersistent(string prefix, int b1, int b2, int b3, int b4)
    {
        if (b1 == 0 && b2 == 0 && b3 == 0 && b4 == 0)
        {
            return "";
        }

        return prefix + "p:" + b1.ToString() + "-" + b2.ToString() + "-" + b3.ToString() + "-" + b4.ToString();
    }

    static string VehicleId(CarScript car, out string scope)
    {
        scope = "PENDING";
        if (!car)
        {
            return "";
        }

        // Expansion's persistent ID string is the same engine ID in hex (and
        // all zeros, not empty, before it loads), so the engine ID alone is used.
        int b1, b2, b3, b4;
        car.GetPersistentID(b1, b2, b3, b4);
        string id = FormatPersistent("vehicle:", b1, b2, b3, b4);
        // An uncovered Expansion car comes back as a new object; give it its old ID.
        id = SentinelVehicleAliases.Pick(SentinelVehicleAliases.Lookup(SentinelVehicleAliases.GlobalIdHex(car)), id);
        if (id != "")
        {
            scope = "ENGINE_PERSISTENT";
        }

        return id;
    }

    static string BaseObjectKey(BaseBuildingBase obj)
    {
        if (!obj)
        {
            return "";
        }

        int b1, b2, b3, b4;
        obj.GetPersistentID(b1, b2, b3, b4);
        return FormatPersistent("", b1, b2, b3, b4);
    }

    static string BaseId(int territoryId, string anchorKey, out string scope)
    {
        if (territoryId >= 0)
        {
            scope = "EXPANSION_TERRITORY";
            return "base:territory:" + territoryId.ToString();
        }

        if (anchorKey != "")
        {
            scope = "BASE_ANCHOR";
            string key = anchorKey;
            if (key.IndexOf("p:") == 0)
            {
                key = key.Substring(2, key.Length() - 2);
            }
            return "base:anchor:" + key;
        }

        scope = "PENDING";
        return "";
    }

    // identity_scope written to events.json, derived from the ID prefix.
    static string ScopeForId(string id)
    {
        if (id.IndexOf("vehicle:x:") == 0) return "EXPANSION_VEHICLE";
        if (id.IndexOf("vehicle:p:") == 0) return "ENGINE_PERSISTENT";
        if (id.IndexOf("base:territory:") == 0) return "EXPANSION_TERRITORY";
        if (id.IndexOf("base:anchor:") == 0) return "BASE_ANCHOR";
        if (id.IndexOf("sentinel:") == 0) return "PERSISTED_SENTINEL_REGISTRY";
        return "SESSION_RUNTIME_OR_POSITIONAL";
    }

    // Smallest non-empty key in sorted order: the same member stays the anchor
    // for as long as it exists, whatever order members are discovered in.
    static string PickAnchor(array<string> memberKeys)
    {
        if (!memberKeys)
        {
            return "";
        }

        array<string> sorted = new array<string>();
        sorted.Copy(memberKeys);
        sorted.Sort();
        foreach (string key : sorted)
        {
            if (key != "")
            {
                return key;
            }
        }

        return "";
    }
}
