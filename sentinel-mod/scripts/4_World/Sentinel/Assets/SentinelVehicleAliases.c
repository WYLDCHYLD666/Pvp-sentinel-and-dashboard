// Covered Expansion vehicles (2026-12-13). Expansion covers a car by saving it to a
// storage file named after its GlobalID and deleting it; uncovering builds a new
// object (new engine ID) with the same GlobalID. This keeps GlobalID -> Sentinel ID
// so the uncovered car keeps its old ID and history.
class SentinelVehicleAliasData
{
    ref map<string, string> aliases = new map<string, string>();
}

class SentinelVehicleAliases
{
    private static ref SentinelVehicleAliasData s_Data;

    static string GlobalIdHex(EntityAI vehicle)
    {
#ifdef EXPANSIONMODVEHICLE
        ExpansionVehicle expansionVehicle = ExpansionVehicle.Get(vehicle);
        if (expansionVehicle)
        {
            ExpansionGlobalID gid = expansionVehicle.GetGlobalID();
            if (gid && !gid.IsZero())
            {
                return gid.IDToHex();
            }
        }
#endif
        return "";
    }

    // Covering and the garage both delete through Expansion's DeleteSavedEntity, which
    // names the vehicle while it deletes it. A left-over storage file proves nothing.
    static bool IsBeingStored(EntityAI vehicle)
    {
        if (!vehicle)
        {
            return false;
        }
#ifdef EXPANSIONMODVEHICLE
        return ExpansionEntityStorageModule.GetSavedEntityToBeDeleted() == vehicle;
#else
        return false;
#endif
    }

    static string Pick(string aliasId, string engineId)
    {
        if (aliasId != "")
        {
            return aliasId;
        }
        return engineId;
    }

    static string Lookup(string gidHex)
    {
        if (gidHex == "")
        {
            return "";
        }
        Load();
        string id;
        if (s_Data.aliases.Find(gidHex, id))
        {
            return id;
        }
        return "";
    }

    static void Remember(string gidHex, string sentinelId)
    {
        if (gidHex == "" || sentinelId == "")
        {
            return;
        }
        Load();
        s_Data.aliases.Set(gidHex, sentinelId);
        Save();
    }

    static void Forget(string gidHex)
    {
        if (gidHex == "")
        {
            return;
        }
        Load();
        if (s_Data.aliases.Contains(gidHex))
        {
            s_Data.aliases.Remove(gidHex);
            Save();
        }
    }

    private static void Load()
    {
        if (s_Data)
        {
            return;
        }
        s_Data = new SentinelVehicleAliasData();
        string error;
        if (FileExist(SentinelConstants.VEHICLE_ALIASES_FILE) && !SentinelJsonFileLoader<SentinelVehicleAliasData>.LoadFile(SentinelConstants.VEHICLE_ALIASES_FILE, s_Data, error))
        {
            Print(SentinelConstants.LOG_PREFIX + " vehicle alias load failed: " + error);
            s_Data = new SentinelVehicleAliasData();
        }
        if (!s_Data.aliases)
        {
            s_Data.aliases = new map<string, string>();
        }
    }

    private static void Save()
    {
        string error;
        if (!SentinelJsonFileLoader<SentinelVehicleAliasData>.SaveFile(SentinelConstants.VEHICLE_ALIASES_FILE, s_Data, error))
        {
            Print(SentinelConstants.LOG_PREFIX + " vehicle alias save failed: " + error);
        }
    }
}
