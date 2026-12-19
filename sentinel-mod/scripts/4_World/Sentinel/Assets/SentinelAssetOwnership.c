// Ownership (Block 1). VERIFIED comes only from Expansion's own records:
// the vehicle key owner or the territory flag owner. Everything else is
// UNKNOWN; proximity never makes anyone an owner.
class SentinelAssetOwnership
{
    static bool OwnerChanged(string oldStatus, string oldId, string newStatus, string newId)
    {
        return oldStatus != newStatus || oldId != newId;
    }

    static void ApplyVehicleOwner(Transport car, SentinelAssetRecord rec)
    {
        string status = "UNKNOWN";
        string ownerId = "";
        string ownerName = "";
        string source = "";
#ifdef EXPANSIONMODVEHICLE
        // ExpansionVehicle accessors; the CarScript.Expansion_GetOwner*
        // wrappers are deprecated and log an error with a stack trace per call.
        ExpansionVehicle expansionVehicle = ExpansionVehicle.Get(car);
        if (expansionVehicle)
        {
            string uid = expansionVehicle.GetOwnerUID();
            if (uid != "")
            {
                status = "VERIFIED";
                ownerId = uid;
                ownerName = expansionVehicle.GetOwnerName();
                source = "expansion_vehicle_key";
            }
        }
#endif
        Apply(rec, status, ownerId, ownerName, source);
        ApplyKeyHolder(car, rec);
    }

    // True when the known holder no longer carries a key but someone else does.
    static bool HolderChanged(string currentId, array<string> holderIds)
    {
        return holderIds.Count() > 0 && holderIds.Find(currentId) == -1;
    }

    // A player carrying the vehicle's paired key is associated with it. Keys get
    // lent, so this never touches the owner fields.
    private static void ApplyKeyHolder(Transport car, SentinelAssetRecord rec)
    {
#ifdef EXPANSIONMODVEHICLE
        ExpansionVehicle expansionVehicle = ExpansionVehicle.Get(car);
        if (!rec || rec.id == "" || !expansionVehicle)
        {
            return;
        }

        array<ExpansionCarKey> keys = new array<ExpansionCarKey>();
        ExpansionCarKey.GetKeysForVehicle(expansionVehicle, keys);
        array<PlayerBase> holders = new array<PlayerBase>();
        array<string> holderIds = new array<string>();
        foreach (ExpansionCarKey key : keys)
        {
            PlayerBase holder = PlayerBase.Cast(key.GetHierarchyRootPlayer());
            if (holder && holder.IsAlive() && holder.GetIdentity())
            {
                holders.Insert(holder);
                holderIds.Insert(holder.GetIdentity().GetId());
            }
        }

        if (HolderChanged(rec.key_holder_id, holderIds))
        {
            rec.key_holder_id = holderIds.Get(0);
            SentinelEventStore.RecordIndexedAssetEvent("vehicle_key_holder_seen", holders.Get(0), rec, rec.pos, "expansion_paired_key", "key_holder");
        }
#endif
    }

    static void ApplyTerritoryOwner(TerritoryFlag flag, SentinelAssetRecord rec, out array<string> memberIds)
    {
        memberIds = new array<string>();
        string status = "UNKNOWN";
        string ownerId = "";
        string source = "";
#ifdef EXPANSIONMODBASEBUILDING
        if (flag && flag.GetTerritory())
        {
            ownerId = flag.GetTerritory().GetOwnerID();
            TStringArray members = flag.GetTerritory().GetTerritoryMemberIDs();
            if (members)
            {
                memberIds.Copy(members);
            }
            if (ownerId != "")
            {
                status = "VERIFIED";
                source = "expansion_territory";
            }
        }
#endif
        Apply(rec, status, ownerId, "", source);
    }

    // Re-read every snapshot tick (not per frame).
    static void RefreshAll()
    {
        array<ref SentinelAssetRecord> records = SentinelAssetIndex.Records();
        foreach (SentinelAssetRecord rec : records)
        {
            if (rec.kind == "vehicle")
            {
                ApplyVehicleOwner(SentinelAssetIndex.VehicleOf(rec), rec);
            }
            else if (rec.kind == "base")
            {
                array<string> memberIds;
                ApplyTerritoryOwner(TerritoryFlagAt(rec), rec, memberIds);
                rec.territory_member_ids = memberIds;
            }
        }
    }

    private static TerritoryFlag TerritoryFlagAt(SentinelAssetRecord rec)
    {
#ifdef EXPANSIONMODBASEBUILDING
        if (rec.scope == "EXPANSION_TERRITORY")
        {
            TerritoryFlag own = SentinelAssetIndex.TerritoryFlagOf(rec.id);
            if (own)
            {
                return own;
            }
            if (ExpansionTerritoryModule.s_Instance)
            {
                return ExpansionTerritoryModule.s_Instance.GetFlagAtPosition3D(rec.pos);
            }
        }
#endif
        return null;
    }

    private static void Apply(SentinelAssetRecord rec, string status, string ownerId, string ownerName, string source)
    {
        if (!rec || !OwnerChanged(rec.owner_status, rec.owner_id, status, ownerId))
        {
            return;
        }
        rec.owner_status = status;
        rec.owner_id = ownerId;
        rec.owner_name = ownerName;
        rec.owner_source = source;
        if (status == "VERIFIED")
        {
            SentinelEventStore.RecordIndexedAssetEvent(rec.kind + "_owner_verified", null, rec, rec.pos, "provider_owner_api", "provider_owner");
        }
    }
}
