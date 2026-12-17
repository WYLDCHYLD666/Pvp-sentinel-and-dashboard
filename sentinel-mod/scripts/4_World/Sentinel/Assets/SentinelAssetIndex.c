// Lifecycle-driven asset index (Block 1). Entities register themselves from
// EEInit/EEKilled/EEDelete; nothing here scans the world by radius.
class SentinelAssetRecord
{
    string id;
    string kind;
    string class_name;
    string scope = "PENDING";
    string state = "active";
    vector pos;
    string owner_status = "UNKNOWN";
    string owner_id;
    string owner_name;
    string owner_source;
    // Last player seen carrying this vehicle's key (associated, never the owner).
    string key_holder_id;
    ref array<string> territory_member_ids = new array<string>();
    // Departed bases only: the base ID its surviving members now belong to.
    string superseded_by;
    // Vehicles only: lifetime in seconds at the last tick; the engine reports -1 once it is deleting the car.
    float lifetime = -1;
}

class SentinelAssetIndex
{
    private static bool s_EnabledChecked;
    private static bool s_Enabled;
    private static bool s_Started;
    private static bool s_ShuttingDown;
    private static int s_StartMs;
    private static string s_LastCountLine;

    private static ref map<int, CarScript> s_Vehicles = new map<int, CarScript>();
    private static ref map<int, ref SentinelAssetRecord> s_VehicleRecords = new map<int, ref SentinelAssetRecord>();

    private static ref map<int, BaseBuildingBase> s_BaseObjects = new map<int, BaseBuildingBase>();
    private static ref map<int, string> s_BaseOfObject = new map<int, string>();
    private static ref map<string, ref SentinelAssetRecord> s_BaseRecords = new map<string, ref SentinelAssetRecord>();
    private static ref map<string, TerritoryFlag> s_FlagOfBase = new map<string, TerritoryFlag>();
    private static ref map<string, string> s_BaseLossState = new map<string, string>();
    private static bool s_BasesDirty;

    private static ref map<int, bool> s_Killed = new map<int, bool>();
    private static ref map<int, bool> s_PendingStore = new map<int, bool>();
    private static ref array<ref SentinelAssetRecord> s_Departed = new array<ref SentinelAssetRecord>();

    // Read from config, not from Start(): persisted entities can run EEInit
    // before MissionServer.OnInit reaches SentinelLogger.Init.
    static bool Enabled()
    {
        if (!s_EnabledChecked)
        {
            s_EnabledChecked = true;
            s_Enabled = GetGame() && GetGame().IsServer() && SentinelAssetIntelligenceSettings.Get().asset_capture_v1_enabled;
        }
        return s_Enabled;
    }

    static void Start()
    {
        if (s_Started)
        {
            return;
        }
        s_Started = true;
        s_StartMs = GetGame().GetTime();
        int interval = SentinelAssetIntelligenceSettings.Get().snapshot_interval_ms;
        if (interval < 10000)
        {
            interval = 10000;
        }
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelAssetIndex.Tick, interval, true);
        Print(SentinelConstants.LOG_PREFIX + " asset capture v1 enabled (lifecycle index, tick " + interval.ToString() + " ms)");
    }

    static int StartMs()
    {
        return s_StartMs;
    }

    static void Tick()
    {
        ResolvePending();
        SentinelDamageAggregator.FlushDue(GetGame().GetTime());
        SentinelAssetSnapshot.Write();
    }

    // ---- lifecycle entry points -------------------------------------------

    static void OnVehicleInit(CarScript car)
    {
        if (!Enabled() || !car)
        {
            return;
        }
        // Persistent IDs are loaded after EEInit; register a second later.
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelAssetIndex.RegisterVehicle, 1000, false, car);
    }

    static void OnBaseInit(BaseBuildingBase obj)
    {
        if (!Enabled() || !obj)
        {
            return;
        }
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelAssetIndex.RegisterBaseObject, 1000, false, obj);
    }

    static void RegisterVehicle(CarScript car)
    {
        if (!car || s_ShuttingDown)
        {
            return;
        }
        int key = car.GetID();
        if (s_VehicleRecords.Contains(key))
        {
            return;
        }

        SentinelAssetRecord rec = new SentinelAssetRecord();
        rec.kind = "vehicle";
        rec.class_name = car.GetType();
        rec.pos = car.GetPosition();
        string scope;
        rec.id = SentinelAssetIdentity.VehicleId(car, scope);
        rec.scope = scope;
        s_Vehicles.Set(key, car);
        s_VehicleRecords.Set(key, rec);
    }

    static void RegisterBaseObject(BaseBuildingBase obj)
    {
        if (!obj || s_ShuttingDown)
        {
            return;
        }
        int key = obj.GetID();
        if (s_BaseObjects.Contains(key))
        {
            return;
        }
        s_BaseObjects.Set(key, obj);
        s_BasesDirty = true;
    }

    // True the first time an object is reported killed.
    static bool MarkKilled(int key)
    {
        if (s_Killed.Contains(key))
        {
            return false;
        }
        s_Killed.Set(key, true);
        return true;
    }

    static void ForgetKilled(int key)
    {
        s_Killed.Remove(key);
    }

    static void OnKilled(EntityAI entity)
    {
        if (!Enabled() || !entity || s_ShuttingDown)
        {
            return;
        }
        int key = entity.GetID();
        // DayZ can report a kill more than once (a burning wreck did 410 times); record it once.
        if (!MarkKilled(key))
        {
            return;
        }

        CarScript car = CarScript.Cast(entity);
        if (car)
        {
            RegisterVehicle(car);
            SentinelAssetRecord rec = s_VehicleRecords.Get(key);
            if (rec && rec.id == "")
            {
                string scope;
                rec.id = SentinelAssetIdentity.VehicleId(car, scope);
                rec.scope = scope;
            }
            SentinelVehicleAliases.Forget(SentinelVehicleAliases.GlobalIdHex(car));
            if (rec)
            {
                rec.state = "destroyed";
                rec.pos = car.GetPosition();
                if (rec.id != "")
                {
                    SentinelEventStore.RecordIndexedAssetEvent("vehicle_destroyed", null, rec, rec.pos, "vehicle_native_hook", "vehicle_destroyed");
                }
            }
            return;
        }

        BaseBuildingBase obj = BaseBuildingBase.Cast(entity);
        if (obj && s_BaseOfObject.Contains(key))
        {
            SentinelAssetRecord baseRec = s_BaseRecords.Get(s_BaseOfObject.Get(key));
            if (baseRec)
            {
                // One part destroyed; the base stays active while members remain.
                SentinelEventStore.RecordIndexedAssetEvent("base_object_destroyed", null, baseRec, obj.GetPosition(), "base_native_hook", obj.GetType());
            }
        }
    }

    static void OnDeleted(EntityAI entity)
    {
        if (!Enabled() || !entity)
        {
            return;
        }
        int key = entity.GetID();
        bool killed = s_Killed.Contains(key);
        bool pendingStore = s_PendingStore.Contains(key);
        s_Killed.Remove(key);
        s_PendingStore.Remove(key);

        if (s_VehicleRecords.Contains(key))
        {
            SentinelAssetRecord rec = s_VehicleRecords.Get(key);
            s_VehicleRecords.Remove(key);
            s_Vehicles.Remove(key);
            if (s_ShuttingDown || !rec || rec.id == "")
            {
                return;
            }
            string gid = SentinelVehicleAliases.GlobalIdHex(CarScript.Cast(entity));
            bool covering = SentinelVehicleAliases.IsBeingStored(gid);
            string next = NextStateOnDelete(false, pendingStore || covering, killed);
            if (next == "stored")
            {
                SentinelVehicleAliases.Remember(gid, rec.id);
            }
            else if (next == "removed")
            {
                SentinelVehicleAliases.Forget(gid);
            }
            if (next != "")
            {
                rec.state = next;
                string removal = "";
                if (next == "removed")
                {
                    removal = RemovalDetails(entity, rec.lifetime);
                }
                SentinelEventStore.RecordIndexedAssetEvent("vehicle_" + next, null, rec, rec.pos, "vehicle_native_hook", "vehicle_" + next, removal);
            }
            s_Departed.Insert(rec);
            return;
        }

        if (s_BaseObjects.Contains(key))
        {
            s_BaseObjects.Remove(key);
            if (s_ShuttingDown)
            {
                return;
            }
            if (s_BaseOfObject.Contains(key))
            {
                string lossState = "removed";
                if (killed)
                {
                    lossState = "destroyed";
                }
                s_BaseLossState.Set(s_BaseOfObject.Get(key), lossState);
            }
            s_BasesDirty = true;
        }
    }

    // Facts at the moment a vehicle goes. The nearest player is context, never blame.
    static string RemovalDetails(EntityAI vehicle, float lifetimeBefore)
    {
        string nearId = "";
        string nearName = "";
        float nearest = -1;
        array<Man> players = new array<Man>();
        GetGame().GetPlayers(players);
        foreach (Man man : players)
        {
            if (!man || !man.GetIdentity())
            {
                continue;
            }
            float distance = vector.Distance(man.GetPosition(), vehicle.GetPosition());
            if (nearest < 0 || distance < nearest)
            {
                nearest = distance;
                nearId = man.GetIdentity().GetId();
                nearName = man.GetIdentity().GetName();
            }
        }
        return RemovalJson(vehicle.GetHealth01("", "") * 100, lifetimeBefore, vehicle.GetLifetime(), nearId, nearName, nearest);
    }

    static string RemovalJson(float healthPercent, float lifetimeBefore, float lifetimeNow, string nearId, string nearName, float nearMetres)
    {
        int health = Math.Round(healthPercent);
        int before = Math.Round(lifetimeBefore);
        int now = Math.Round(lifetimeNow);
        string json = "{\"health_percent\": " + health.ToString() + ", \"lifetime_before_s\": " + before.ToString() + ", \"lifetime_s\": " + now.ToString();
        if (nearId == "")
        {
            return json + ", \"nearest_player\": null}";
        }
        int metres = Math.Round(nearMetres);
        json += ", \"nearest_player\": {\"id\": \"" + SentinelEventStore.EscapeJsonPublic(nearId) + "\", \"name\": \"" + SentinelEventStore.EscapeJsonPublic(nearName) + "\"";
        return json + ", \"distance_m\": " + metres.ToString() + "}}";
    }

    static void MarkPendingStore(EntityAI entity)
    {
        if (entity)
        {
            MarkPendingStoreId(entity.GetID());
        }
    }

    static void ClearPendingStore(EntityAI entity)
    {
        if (entity)
        {
            ClearPendingStoreId(entity.GetID());
        }
    }

    static bool IsPendingStore(EntityAI entity)
    {
        return entity && IsPendingStoreId(entity.GetID());
    }

    static void MarkPendingStoreId(int key)
    {
        s_PendingStore.Set(key, true);
    }

    static void ClearPendingStoreId(int key)
    {
        s_PendingStore.Remove(key);
    }

    static bool IsPendingStoreId(int key)
    {
        return s_PendingStore.Contains(key);
    }

    static void BeginShutdown()
    {
        s_ShuttingDown = true;
    }

    // "" = leave the state alone (server shutdown, or already destroyed).
    static string NextStateOnDelete(bool shuttingDown, bool pendingStore, bool killed)
    {
        if (shuttingDown || killed)
        {
            return "";
        }
        if (pendingStore)
        {
            return "stored";
        }
        return "removed";
    }

    // ---- read side ---------------------------------------------------------

    static array<ref SentinelAssetRecord> Records()
    {
        array<ref SentinelAssetRecord> result = new array<ref SentinelAssetRecord>();
        foreach (int vKey, SentinelAssetRecord vRec : s_VehicleRecords)
        {
            if (vRec && vRec.id != "")
            {
                result.Insert(vRec);
            }
        }
        foreach (string bId, SentinelAssetRecord bRec : s_BaseRecords)
        {
            if (bRec)
            {
                result.Insert(bRec);
            }
        }
        return result;
    }

    static array<ref SentinelAssetRecord> TakeDeparted()
    {
        array<ref SentinelAssetRecord> result = s_Departed;
        s_Departed = new array<ref SentinelAssetRecord>();
        return result;
    }

    static SentinelAssetRecord VehicleRecordOf(EntityAI entity)
    {
        if (!entity)
        {
            return null;
        }
        SentinelAssetRecord rec = s_VehicleRecords.Get(entity.GetID());
        if (rec && rec.id != "")
        {
            return rec;
        }
        return null;
    }

    // Put back departures whose snapshot write failed.
    static void RestoreDeparted(array<ref SentinelAssetRecord> records)
    {
        foreach (SentinelAssetRecord rec : records)
        {
            s_Departed.Insert(rec);
        }
    }

    static CarScript VehicleOf(SentinelAssetRecord rec)
    {
        foreach (int key, SentinelAssetRecord candidate : s_VehicleRecords)
        {
            if (candidate == rec)
            {
                return s_Vehicles.Get(key);
            }
        }
        return null;
    }

    static SentinelAssetRecord BaseRecordOf(EntityAI obj)
    {
        string baseId = BaseIdOfObject(obj);
        if (baseId == "")
        {
            return null;
        }
        return s_BaseRecords.Get(baseId);
    }

    static string BaseIdOfObject(EntityAI obj)
    {
        if (!obj || !s_BaseOfObject.Contains(obj.GetID()))
        {
            return "";
        }
        return s_BaseOfObject.Get(obj.GetID());
    }

    // Called every snapshot tick: retry PENDING IDs, refresh positions, and
    // re-cluster bases when members were added or removed.
    static void ResolvePending()
    {
        if (s_ShuttingDown)
        {
            return;
        }

        int vehicleCount = 0;
        foreach (int key, SentinelAssetRecord rec : s_VehicleRecords)
        {
            CarScript car = s_Vehicles.Get(key);
            if (!car || !rec)
            {
                continue;
            }
            if (rec.id == "")
            {
                string scope;
                rec.id = SentinelAssetIdentity.VehicleId(car, scope);
                rec.scope = scope;
            }
            rec.pos = car.GetPosition();
            rec.lifetime = car.GetLifetime();
            if (rec.id != "")
            {
                vehicleCount++;
            }
        }

        // Creating a territory on a placed flag adds no object, so look again.
        if (!s_BasesDirty && AnchorBaseHasTerritory())
        {
            s_BasesDirty = true;
        }
        if (s_BasesDirty)
        {
            Recluster();
        }
        SentinelAssetOwnership.RefreshAll();

        string countLine = " asset index vehicles=" + vehicleCount.ToString() + " bases=" + s_BaseRecords.Count().ToString();
        if (countLine != s_LastCountLine)
        {
            s_LastCountLine = countLine;
            Print(SentinelConstants.LOG_PREFIX + countLine);
        }
    }

    private static string CellKey(int cx, int cz)
    {
        return cx.ToString() + "_" + cz.ToString();
    }

    private static void Recluster()
    {
        float radius = SentinelAssetIntelligenceSettings.Get().base_cluster_radius_metres;
        if (radius < 1)
        {
            radius = 60;
        }

        // Spatial grid with cell = radius, so neighbours are in the 3x3 cells.
        array<int> keys = new array<int>();
        map<int, vector> positions = new map<int, vector>();
        map<string, ref array<int>> grid = new map<string, ref array<int>>();
        foreach (int objKey, BaseBuildingBase obj : s_BaseObjects)
        {
            if (!obj)
            {
                continue;
            }
            vector p = obj.GetPosition();
            keys.Insert(objKey);
            positions.Set(objKey, p);
            string cell = CellKey(Math.Floor(p[0] / radius), Math.Floor(p[2] / radius));
            if (!grid.Contains(cell))
            {
                grid.Set(cell, new array<int>());
            }
            grid.Get(cell).Insert(objKey);
        }

        map<int, string> newBaseOfObject = new map<int, string>();
        map<string, ref SentinelAssetRecord> newBases = new map<string, ref SentinelAssetRecord>();
        map<string, TerritoryFlag> newFlagOfBase = new map<string, TerritoryFlag>();
        map<int, bool> visited = new map<int, bool>();
        bool anyPending = false;
        map<int, bool> pendingMembers = new map<int, bool>();
        float radiusSq = radius * radius;

        foreach (int seed : keys)
        {
            if (visited.Contains(seed))
            {
                continue;
            }
            array<int> members = new array<int>();
            array<int> queue = new array<int>();
            queue.Insert(seed);
            visited.Set(seed, true);
            while (queue.Count() > 0)
            {
                int current = queue.Get(queue.Count() - 1);
                queue.Remove(queue.Count() - 1);
                members.Insert(current);
                vector cp = positions.Get(current);
                int ccx = Math.Floor(cp[0] / radius);
                int ccz = Math.Floor(cp[2] / radius);
                for (int dx = -1; dx <= 1; dx++)
                {
                    for (int dz = -1; dz <= 1; dz++)
                    {
                        array<int> bucket = grid.Get(CellKey(ccx + dx, ccz + dz));
                        if (!bucket)
                        {
                            continue;
                        }
                        foreach (int other : bucket)
                        {
                            if (visited.Contains(other))
                            {
                                continue;
                            }
                            if (vector.DistanceSq(cp, positions.Get(other)) <= radiusSq)
                            {
                                visited.Set(other, true);
                                queue.Insert(other);
                            }
                        }
                    }
                }
            }

            vector centroid = "0 0 0";
            array<string> memberKeys = new array<string>();
            foreach (int m : members)
            {
                centroid = centroid + positions.Get(m);
                memberKeys.Insert(SentinelAssetIdentity.BaseObjectKey(s_BaseObjects.Get(m)));
            }
            centroid = centroid * (1.0 / members.Count());

            // A base's own territory flag wins; the position lookup is the fallback.
            int territoryId = SentinelAssetIdentity.NO_TERRITORY;
            TerritoryFlag baseFlag = TerritoryFlagAmong(members);
            if (baseFlag)
            {
                territoryId = TerritoryIdOf(baseFlag);
            }
            else
            {
                territoryId = TerritoryIdAt(centroid);
            }
            string scope;
            string baseId = SentinelAssetIdentity.BaseId(territoryId, SentinelAssetIdentity.PickAnchor(memberKeys), scope);
            if (baseId == "")
            {
                anyPending = true;
                foreach (int pendingKey : members)
                {
                    pendingMembers.Set(pendingKey, true);
                }
                continue;
            }

            SentinelAssetRecord rec = newBases.Get(baseId);
            if (!rec)
            {
                rec = s_BaseRecords.Get(baseId);
                if (!rec)
                {
                    rec = new SentinelAssetRecord();
                    rec.id = baseId;
                    rec.kind = "base";
                    rec.class_name = "base_cluster";
                }
                rec.scope = scope;
                rec.state = "active";
                rec.pos = centroid;
                newBases.Set(baseId, rec);
            }
            if (baseFlag)
            {
                newFlagOfBase.Set(baseId, baseFlag);
            }
            foreach (int member : members)
            {
                newBaseOfObject.Set(member, baseId);
            }
        }

        // Bases that no longer exist: superseded (members live on elsewhere)
        // or gone (every member deleted).
        foreach (string oldId, SentinelAssetRecord oldRec : s_BaseRecords)
        {
            if (newBases.Contains(oldId) || !oldRec)
            {
                continue;
            }
            string successor = "";
            bool memberPending = false;
            foreach (int formerKey, string formerBase : s_BaseOfObject)
            {
                if (formerBase != oldId)
                {
                    continue;
                }
                if (newBaseOfObject.Contains(formerKey) && successor == "")
                {
                    successor = newBaseOfObject.Get(formerKey);
                }
                if (pendingMembers.Contains(formerKey))
                {
                    memberPending = true;
                }
            }
            if (successor == "" && memberPending)
            {
                // Its surviving members sit in a cluster whose ID is not resolved
                // yet: keep it (and their mapping) until that resolves.
                newBases.Set(oldId, oldRec);
                foreach (int keepKey, string keepBase : s_BaseOfObject)
                {
                    if (keepBase == oldId && pendingMembers.Contains(keepKey))
                    {
                        newBaseOfObject.Set(keepKey, oldId);
                    }
                }
                continue;
            }
            if (successor != "")
            {
                oldRec.state = "removed";
                oldRec.superseded_by = successor;
                // Event as well as the snapshot entry, so a pull that misses this
                // one snapshot still learns the old ID is gone.
                SentinelEventStore.RecordIndexedAssetEvent("base_superseded", null, oldRec, oldRec.pos, "base_native_hook", "base_superseded:" + successor);
            }
            else
            {
                string lossState = "removed";
                if (s_BaseLossState.Contains(oldId))
                {
                    lossState = s_BaseLossState.Get(oldId);
                }
                oldRec.state = lossState;
                SentinelEventStore.RecordIndexedAssetEvent("base_" + lossState, null, oldRec, oldRec.pos, "base_native_hook", "base_" + lossState);
            }
            s_BaseLossState.Remove(oldId);
            s_Departed.Insert(oldRec);
        }

        s_BaseRecords = newBases;
        s_BaseOfObject = newBaseOfObject;
        s_FlagOfBase = newFlagOfBase;
        s_BasesDirty = anyPending;
    }

    // The base's own flag with an Expansion territory, for ownership. Null if none.
    static TerritoryFlag TerritoryFlagOf(string baseId)
    {
        return s_FlagOfBase.Get(baseId);
    }

    // shortcut: two territories inside one cluster become one base under the lower ID; split clusters by territory if that matters.
    private static TerritoryFlag TerritoryFlagAmong(array<int> members)
    {
        TerritoryFlag best = null;
        foreach (int key : members)
        {
            TerritoryFlag flag = TerritoryFlag.Cast(s_BaseObjects.Get(key));
            int id = TerritoryIdOf(flag);
            if (id == SentinelAssetIdentity.NO_TERRITORY)
            {
                continue;
            }
            if (!best || id < TerritoryIdOf(best))
            {
                best = flag;
            }
        }
        return best;
    }

    static int TerritoryIdOf(TerritoryFlag flag)
    {
#ifdef EXPANSIONMODBASEBUILDING
        if (flag && flag.GetTerritory())
        {
            return flag.GetTerritoryID();
        }
#endif
        return SentinelAssetIdentity.NO_TERRITORY;
    }

    private static bool AnchorBaseHasTerritory()
    {
        foreach (int key, BaseBuildingBase obj : s_BaseObjects)
        {
            if (TerritoryIdOf(TerritoryFlag.Cast(obj)) == SentinelAssetIdentity.NO_TERRITORY)
            {
                continue;
            }
            SentinelAssetRecord rec = s_BaseRecords.Get(s_BaseOfObject.Get(key));
            if (rec && rec.scope == "BASE_ANCHOR")
            {
                return true;
            }
        }
        return false;
    }

    private static int TerritoryIdAt(vector position)
    {
#ifdef EXPANSIONMODBASEBUILDING
        if (ExpansionTerritoryModule.s_Instance)
        {
            TerritoryFlag flag = ExpansionTerritoryModule.s_Instance.GetFlagAtPosition3D(position);
            if (flag && flag.GetTerritory())
            {
                return flag.GetTerritoryID();
            }
        }
#endif
        return SentinelAssetIdentity.NO_TERRITORY;
    }
}
