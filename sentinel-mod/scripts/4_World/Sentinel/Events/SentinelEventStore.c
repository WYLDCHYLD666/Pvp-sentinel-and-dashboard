class SentinelEventStore
{
    private static ref map<string, string> s_OnlinePlayers = new map<string, string>();
    private static ref array<int> s_EventSequences = new array<int>();
    private static ref array<string> s_EventTimestamps = new array<string>();
    private static ref array<string> s_EventTypes = new array<string>();
    private static ref array<string> s_EventPlayerNames = new array<string>();
    private static ref array<string> s_EventPlayerIds = new array<string>();
    private static ref array<string> s_EventKillerNames = new array<string>();
    private static ref array<string> s_EventKillerIds = new array<string>();
    private static ref array<string> s_EventWeaponClasses = new array<string>();
    private static ref array<string> s_EventWeaponDisplayNames = new array<string>();
    private static ref array<string> s_EventCauses = new array<string>();
    private static ref array<float> s_EventDistances = new array<float>();
    private static ref array<vector> s_EventKillerPositions = new array<vector>();
    private static ref array<vector> s_EventVictimPositions = new array<vector>();
    private static ref array<string> s_EventZoneIds = new array<string>();
    private static ref array<string> s_EventZoneNames = new array<string>();
    private static ref array<string> s_EventZoneTypes = new array<string>();
    private static ref array<int> s_EventZonePriorities = new array<int>();
    private static ref array<string> s_EventRuleIds = new array<string>();
    private static ref array<string> s_EventReasons = new array<string>();
    private static ref array<int> s_EventWarningCounts = new array<int>();
    private static ref array<string> s_EventAssetIds = new array<string>();
    private static ref array<string> s_EventAssetKinds = new array<string>();
    private static ref array<string> s_EventAssetClasses = new array<string>();
    private static ref array<string> s_EventAssetStates = new array<string>();
    private static ref array<string> s_EventAssetOwnerStates = new array<string>();
    private static ref array<string> s_EventAssetOwnerIds = new array<string>();
    private static ref array<string> s_EventAssetOwnerNames = new array<string>();
    private static ref array<string> s_EventAssetOwnerSources = new array<string>();
    // Pre-built JSON object for aggregated damage events ("" for none).
    private static ref array<string> s_EventAssetDetails = new array<string>();
    private static ref map<string, bool> s_ObservedAssetIds = new map<string, bool>();
    private static bool s_HasBaseline = false;
    private static int s_NextSequence = 1;
    private static string s_SessionId = "";

    static void Init()
    {
        s_OnlinePlayers.Clear();
        s_EventSequences.Clear();
        s_EventTimestamps.Clear();
        s_EventTypes.Clear();
        s_EventPlayerNames.Clear();
        s_EventPlayerIds.Clear();
        s_EventKillerNames.Clear();
        s_EventKillerIds.Clear();
        s_EventWeaponClasses.Clear();
        s_EventWeaponDisplayNames.Clear();
        s_EventCauses.Clear();
        s_EventDistances.Clear();
        s_EventKillerPositions.Clear();
        s_EventVictimPositions.Clear();
        s_EventZoneIds.Clear();
        s_EventZoneNames.Clear();
        s_EventZoneTypes.Clear();
        s_EventZonePriorities.Clear();
        s_EventRuleIds.Clear();
        s_EventReasons.Clear();
        s_EventWarningCounts.Clear();
        s_EventAssetIds.Clear();
        s_EventAssetKinds.Clear();
        s_EventAssetClasses.Clear();
        s_EventAssetStates.Clear();
        s_EventAssetOwnerStates.Clear();
        s_EventAssetOwnerIds.Clear();
        s_EventAssetOwnerNames.Clear();
        s_EventAssetOwnerSources.Clear();
        s_EventAssetDetails.Clear();
        s_ObservedAssetIds.Clear();
        // Init runs before the repeating player scan starts. Treat the known
        // empty set as the baseline so players present on the first scan emit
        // player_connected instead of being silently absorbed into it.
        s_HasBaseline = true;
        s_NextSequence = 1;
        s_SessionId = BuildUtcTimestamp() + "-" + Math.RandomInt(100000, 999999).ToString();

        AddSystemEvent("server_started", "Sentinel server telemetry initialized");
        Print(SentinelConstants.LOG_PREFIX + " event store initialized session=" + s_SessionId);
    }

    static string GetSessionId()
    {
        return s_SessionId;
    }

    static void ScanPlayerLifecycle(array<Man> players)
    {
        ref map<string, string> currentPlayers = new map<string, string>();

        foreach (Man man : players)
        {
            PlayerBase player = PlayerBase.Cast(man);

            if (!player)
            {
                continue;
            }

            PlayerIdentity identity = player.GetIdentity();

            if (!identity)
            {
                continue;
            }

            string playerId = identity.GetId();
            string playerName = identity.GetName();

            if (playerId == "" || SentinelSessionManager.IsPlayerDisconnecting(playerId))
            {
                continue;
            }

            currentPlayers.Insert(playerId, playerName);

            if (s_HasBaseline && !s_OnlinePlayers.Contains(playerId))
            {
                AddEvent("player_connected", playerName, playerId);
            }
        }

        if (s_HasBaseline)
        {
            foreach (string knownId, string knownName : s_OnlinePlayers)
            {
                if (!currentPlayers.Contains(knownId))
                {
                    AddEvent("player_disconnected", knownName, knownId);
                }
            }
        }

        s_OnlinePlayers.Clear();

        foreach (string currentId, string currentName : currentPlayers)
        {
            s_OnlinePlayers.Insert(currentId, currentName);
        }

        s_HasBaseline = true;
    }

    static void RecordPlayerDeathSnapshot(string victimName, string victimId, string killerName, string killerId, string weaponClass = "", string weaponDisplayName = "", string cause = "unknown", float distanceMetres = 0.0, vector killerPosition = "0 0 0", vector victimPosition = "0 0 0")
    {
        if (victimId == "")
        {
            Print(SentinelConstants.LOG_PREFIX + " death snapshot skipped: empty victim id; victim_name=" + victimName + " killer_id=" + killerId);
            return;
        }

        if (killerId != "" && killerId != victimId)
        {
            Print(SentinelConstants.LOG_PREFIX + " death classified as player_killed cause=" + cause + " weapon=" + weaponClass + " distance_m=" + distanceMetres.ToString());
            AddKillEvent(victimName, victimId, killerName, killerId, weaponClass, weaponDisplayName, cause, distanceMetres, killerPosition, victimPosition);
            return;
        }

        if (killerId == victimId && killerId != "")
        {
            Print(SentinelConstants.LOG_PREFIX + " death classified as player_died (self kill)");
        }
        else
        {
            Print(SentinelConstants.LOG_PREFIX + " death classified as player_died (no human killer identity)");
        }

        AddDeathEvent(victimName, victimId, cause, victimPosition);
    }

    static void RecordPlayerDeath(PlayerBase victim, Object killerObject)
    {
        if (!victim)
        {
            return;
        }

        PlayerBase killer = PlayerBase.Cast(killerObject);

        if (!killer || killer == victim)
        {
            RecordPlayerDied(victim);
            return;
        }

        RecordPlayerKilled(victim, killer);
    }

    static void RecordPlayerDied(PlayerBase player)
    {
        if (!player)
        {
            return;
        }

        PlayerIdentity identity = player.GetIdentity();

        if (!identity)
        {
            Print(SentinelConstants.LOG_PREFIX + " player_died skipped: missing identity");
            return;
        }

        string playerId = identity.GetId();
        string playerName = identity.GetName();

        if (playerId == "")
        {
            Print(SentinelConstants.LOG_PREFIX + " player_died skipped: empty player id");
            return;
        }

        AddDeathEvent(playerName, playerId, "unknown", player.GetPosition());
    }

    static void RecordPlayerKilled(PlayerBase victim, PlayerBase killer)
    {
        if (!victim || !killer)
        {
            RecordPlayerDied(victim);
            return;
        }

        PlayerIdentity victimIdentity = victim.GetIdentity();
        PlayerIdentity killerIdentity = killer.GetIdentity();

        if (!victimIdentity || !killerIdentity)
        {
            Print(SentinelConstants.LOG_PREFIX + " player_killed fallback: missing victim or killer identity");
            RecordPlayerDied(victim);
            return;
        }

        string victimId = victimIdentity.GetId();
        string victimName = victimIdentity.GetName();
        string killerId = killerIdentity.GetId();
        string killerName = killerIdentity.GetName();

        if (victimId == "" || killerId == "")
        {
            Print(SentinelConstants.LOG_PREFIX + " player_killed fallback: empty victim or killer id");
            RecordPlayerDied(victim);
            return;
        }

        vector killerPosition = killer.GetPosition();
        vector victimPosition = victim.GetPosition();
        float distanceMetres = vector.Distance(killerPosition, victimPosition);

        AddKillEvent(victimName, victimId, killerName, killerId, "", "", "player", distanceMetres, killerPosition, victimPosition);
    }

    static void RecordZoneTransition(string eventType, PlayerBase player, string zoneId, string zoneName, string zoneType, int zonePriority, vector position)
    {
        if ((eventType != "zone_enter" && eventType != "zone_exit") || !player || !player.GetIdentity())
        {
            return;
        }

        PlayerIdentity identity = player.GetIdentity();
        AddContextEvent(eventType, identity.GetName(), identity.GetId(), position, zoneId, zoneName, zoneType, zonePriority, "zone:" + zoneType, 0, "Effective zone changed");
    }

    static void RecordRuleAction(string eventType, PlayerBase player, string zoneId, string zoneName, string zoneType, int zonePriority, string ruleId, int warningCount, string reason)
    {
        if ((eventType != "rule_warning_1" && eventType != "rule_warning_2" && eventType != "rule_kick") || !player || !player.GetIdentity())
        {
            return;
        }

        PlayerIdentity identity = player.GetIdentity();
        AddContextEvent(eventType, identity.GetName(), identity.GetId(), player.GetPosition(), zoneId, zoneName, zoneType, zonePriority, ruleId, warningCount, reason);
    }

    static void RecordPurgeEvent(string eventType, string eventName, int secondsRemaining = 0)
    {
        if (eventType != "purge_warning" && eventType != "purge_started" && eventType != "purge_ended")
        {
            return;
        }

        AddContextEvent(eventType, "", "", "0 0 0", "", "", "", 0, "purge", secondsRemaining, eventName);
    }

    // Native DayZ does not expose durable ownership for vanilla assets. This
    // records only a session-scoped world observation and labels ownership as
    // UNKNOWN. Optional provider adapters may later call RecordAssetOwnerVerified.
    static void RecordAssetObserved(Object asset, string assetKind, PlayerBase observer = null)
    {
        if (!asset || (assetKind != "base" && assetKind != "vehicle"))
        {
            return;
        }

        RecordAssetObservedById(BuildRuntimeAssetId(asset, assetKind), assetKind, asset.GetType(), asset.GetPosition(), observer);
    }

    static void RecordAssetObservedById(string assetId, string assetKind, string assetClass, vector position, PlayerBase observer = null)
    {
        if (assetId == "" || (assetKind != "base" && assetKind != "vehicle"))
        {
            return;
        }

        if (s_ObservedAssetIds.Contains(assetId))
        {
            return;
        }

        s_ObservedAssetIds.Insert(assetId, true);

        string observerName = "";
        string observerId = "";
        if (observer && observer.GetIdentity())
        {
            observerName = observer.GetIdentity().GetName();
            observerId = observer.GetIdentity().GetId();
        }

        AddAssetEvent(assetKind + "_observed", observerName, observerId, position, assetId, assetKind, assetClass, "OBSERVED", "UNKNOWN", "", "", "", "server_world_observation", "world_observation");
    }

    // Reserved for optional integration adapters that have an authoritative
    // ownership API (for example Expansion). Never call this with an inferred
    // or proximity-based owner.
    static void RecordAssetOwnerVerified(Object asset, string assetKind, string ownerId, string ownerName, string ownerSource)
    {
        if (!asset || (assetKind != "base" && assetKind != "vehicle") || ownerId == "" || ownerSource == "")
        {
            return;
        }

        // Only stable index IDs; runtime IDs change every restart.
        string assetId = "";
        SentinelAssetRecord indexed = SentinelAssetIndex.VehicleRecordOf(EntityAI.Cast(asset));
        if (indexed)
        {
            assetId = indexed.id;
        }
        else
        {
            assetId = SentinelAssetIndex.BaseIdOfObject(EntityAI.Cast(asset));
        }
        if (assetId == "")
        {
            return;
        }
        AddAssetEvent(assetKind + "_owner_verified", ownerName, ownerId, asset.GetPosition(), assetId, assetKind, asset.GetType(), "OBSERVED", "VERIFIED", ownerId, ownerName, ownerSource, "provider_owner_api", "provider_owner");
    }

    // Block 1: events for assets tracked by SentinelAssetIndex, using its
    // stable IDs instead of the positional registry.
    static void RecordIndexedAssetEvent(string eventType, PlayerBase actor, SentinelAssetRecord rec, vector position, string evidenceSource, string evidenceType, string removalJson = "")
    {
        if (!rec || rec.id == "")
        {
            return;
        }

        string playerName = "";
        string playerId = "";
        if (actor && actor.GetIdentity())
        {
            playerName = actor.GetIdentity().GetName();
            playerId = actor.GetIdentity().GetId();
        }

        AddAssetEvent(eventType, playerName, playerId, position, rec.id, rec.kind, rec.class_name, rec.state, rec.owner_status, rec.owner_id, rec.owner_name, rec.owner_source, evidenceSource, evidenceType, removalJson == "");
        if (removalJson != "")
        {
            s_EventAssetDetails.Set(s_EventAssetDetails.Count() - 1, removalJson);
            WriteEventsFile();
        }
    }

    // One aggregated damage window (SentinelDamageAggregator).
    static void RecordAssetDamageEvent(string eventType, string attackerName, string attackerId, SentinelAssetRecord rec, vector position, string damageJson)
    {
        if (!rec || rec.id == "")
        {
            return;
        }

        AddAssetEvent(eventType, attackerName, attackerId, position, rec.id, rec.kind, rec.class_name, rec.state, rec.owner_status, rec.owner_id, rec.owner_name, rec.owner_source, "asset_damage_hook", "damage_window", false);
        s_EventAssetDetails.Set(s_EventAssetDetails.Count() - 1, damageJson);
        WriteEventsFile();
    }

    static void RecordVehicleActivity(Transport vehicle, string eventType, PlayerBase player = null)
    {
        if (!vehicle || (eventType != "vehicle_engine_started" && eventType != "vehicle_engine_stopped" && eventType != "vehicle_damaged"))
        {
            return;
        }

        string playerName = "";
        string playerId = "";
        if (player && player.GetIdentity())
        {
            playerName = player.GetIdentity().GetName();
            playerId = player.GetIdentity().GetId();
        }

        if (SentinelAssetIndex.Enabled())
        {
            SentinelAssetRecord indexed = SentinelAssetIndex.VehicleRecordOf(vehicle);
            if (indexed)
            {
                indexed.pos = vehicle.GetPosition();
                RecordIndexedAssetEvent(eventType, player, indexed, indexed.pos, "vehicle_native_hook", "vehicle_activity");
            }
            return;
        }

        SentinelAssetIntelligenceConfig config = SentinelAssetIntelligenceSettings.Get();
        string assetId = SentinelAssetRegistry.Resolve("vehicle", vehicle.GetType(), vehicle.GetPosition(), config.vehicle_id_match_radius_metres);
        AddAssetEvent(eventType, playerName, playerId, vehicle.GetPosition(), assetId, "vehicle", vehicle.GetType(), "ACTIVE", "UNKNOWN", "", "", "", "vehicle_native_hook", "vehicle_activity");
        SentinelAssetRegistry.Flush();
    }

    static void RecordBaseActivity(BaseBuildingBase baseObject, string eventType, PlayerBase player = null)
    {
        if (!baseObject || eventType != "base_damage")
        {
            return;
        }

        string playerName = "";
        string playerId = "";
        if (player && player.GetIdentity())
        {
            playerName = player.GetIdentity().GetName();
            playerId = player.GetIdentity().GetId();
        }

        SentinelAssetIntelligenceConfig config = SentinelAssetIntelligenceSettings.Get();
        string assetId = SentinelAssetRegistry.Resolve("base", "base_cluster", baseObject.GetPosition(), config.base_id_match_radius_metres);
        AddAssetEvent(eventType, playerName, playerId, baseObject.GetPosition(), assetId, "base", "base_cluster", "OBSERVED", "UNKNOWN", "", "", "", "base_native_hook", "base_damage");
        SentinelAssetRegistry.Flush();
    }

    private static string BuildRuntimeAssetId(Object asset, string assetKind)
    {
        int entityId = asset.GetID();
        if (entityId > 0)
        {
            return assetKind + ":runtime:" + s_SessionId + ":" + entityId.ToString();
        }

        // Some engine-created objects do not expose a non-zero script ID.
        // Fall back to a coarse positional observation key, never a durable ID.
        vector position = asset.GetPosition();
        float x = position[0];
        float z = position[2];
        return assetKind + ":positional:" + s_SessionId + ":" + asset.GetType() + ":" + x.ToString() + ":" + z.ToString();
    }

    private static void AddEvent(string eventType, string playerName, string playerId)
    {
        s_EventSequences.Insert(s_NextSequence);
        s_EventTimestamps.Insert(BuildUtcTimestamp());
        s_EventTypes.Insert(eventType);
        s_EventPlayerNames.Insert(playerName);
        s_EventPlayerIds.Insert(playerId);
        s_EventKillerNames.Insert("");
        s_EventKillerIds.Insert("");
        s_EventWeaponClasses.Insert("");
        s_EventWeaponDisplayNames.Insert("");
        s_EventCauses.Insert("");
        s_EventDistances.Insert(0.0);
        s_EventKillerPositions.Insert("0 0 0");
        s_EventVictimPositions.Insert("0 0 0");
        InsertEmptyContext();
        s_NextSequence++;

        EnforceRetentionLimit();
        WriteEventsFile();

        Print(SentinelConstants.LOG_PREFIX + " " + eventType + " = " + playerName + " (" + playerId + ")");
    }

    private static void AddDeathEvent(string victimName, string victimId, string cause, vector victimPosition)
    {
        s_EventSequences.Insert(s_NextSequence);
        s_EventTimestamps.Insert(BuildUtcTimestamp());
        s_EventTypes.Insert("player_died");
        s_EventPlayerNames.Insert(victimName);
        s_EventPlayerIds.Insert(victimId);
        s_EventKillerNames.Insert("");
        s_EventKillerIds.Insert("");
        s_EventWeaponClasses.Insert("");
        s_EventWeaponDisplayNames.Insert("");
        s_EventCauses.Insert(cause);
        s_EventDistances.Insert(0.0);
        s_EventKillerPositions.Insert("0 0 0");
        s_EventVictimPositions.Insert(victimPosition);
        InsertZoneContext(victimPosition);
        s_NextSequence++;

        EnforceRetentionLimit();
        WriteEventsFile();

        Print(SentinelConstants.LOG_PREFIX + " player_died = " + victimName + " (" + victimId + ") cause=" + cause);
    }

    private static void AddKillEvent(string victimName, string victimId, string killerName, string killerId, string weaponClass, string weaponDisplayName, string cause, float distanceMetres, vector killerPosition, vector victimPosition)
    {
        s_EventSequences.Insert(s_NextSequence);
        s_EventTimestamps.Insert(BuildUtcTimestamp());
        s_EventTypes.Insert("player_killed");
        s_EventPlayerNames.Insert(victimName);
        s_EventPlayerIds.Insert(victimId);
        s_EventKillerNames.Insert(killerName);
        s_EventKillerIds.Insert(killerId);
        s_EventWeaponClasses.Insert(weaponClass);
        s_EventWeaponDisplayNames.Insert(weaponDisplayName);
        s_EventCauses.Insert(cause);
        s_EventDistances.Insert(distanceMetres);
        s_EventKillerPositions.Insert(killerPosition);
        s_EventVictimPositions.Insert(victimPosition);
        InsertZoneContext(victimPosition);
        s_NextSequence++;

        EnforceRetentionLimit();
        WriteEventsFile();

        Print(SentinelConstants.LOG_PREFIX + " player_killed = " + killerName + " (" + killerId + ") -> " + victimName + " (" + victimId + ") weapon=" + weaponClass + " distance_m=" + distanceMetres.ToString());
    }

    private static void AddSystemEvent(string eventType, string reason)
    {
        AddContextEvent(eventType, "", "", "0 0 0", "", "", "", 0, "", 0, reason);
    }

    private static void AddContextEvent(string eventType, string playerName, string playerId, vector position, string zoneId, string zoneName, string zoneType, int zonePriority, string ruleId, int warningCount, string reason)
    {
        s_EventSequences.Insert(s_NextSequence);
        s_EventTimestamps.Insert(BuildUtcTimestamp());
        s_EventTypes.Insert(eventType);
        s_EventPlayerNames.Insert(playerName);
        s_EventPlayerIds.Insert(playerId);
        s_EventKillerNames.Insert("");
        s_EventKillerIds.Insert("");
        s_EventWeaponClasses.Insert("");
        s_EventWeaponDisplayNames.Insert("");
        s_EventCauses.Insert("");
        s_EventDistances.Insert(0.0);
        s_EventKillerPositions.Insert("0 0 0");
        s_EventVictimPositions.Insert(position);
        s_EventZoneIds.Insert(zoneId);
        s_EventZoneNames.Insert(zoneName);
        s_EventZoneTypes.Insert(zoneType);
        s_EventZonePriorities.Insert(zonePriority);
        s_EventRuleIds.Insert(ruleId);
        s_EventReasons.Insert(reason);
        s_EventWarningCounts.Insert(warningCount);
        InsertEmptyAsset();
        s_NextSequence++;

        EnforceRetentionLimit();
        WriteEventsFile();
        Print(SentinelConstants.LOG_PREFIX + " event " + eventType + " player=" + playerName + " zone=" + zoneId + " reason=" + reason);
    }

    // Deaths and kills are filed under the zone where the victim died (none outside every zone).
    private static void InsertZoneContext(vector position)
    {
        SentinelZoneDefinition zone = SentinelPvPZoneManager.GetInstance().GetWinningZone(position);

        if (!zone)
        {
            InsertEmptyContext();
            return;
        }

        s_EventZoneIds.Insert(zone.id);
        s_EventZoneNames.Insert(zone.name);
        s_EventZoneTypes.Insert(zone.type);
        s_EventZonePriorities.Insert(zone.priority);
        s_EventRuleIds.Insert("");
        s_EventReasons.Insert("");
        s_EventWarningCounts.Insert(0);
        InsertEmptyAsset();
    }

    private static void InsertEmptyContext()
    {
        s_EventZoneIds.Insert("");
        s_EventZoneNames.Insert("");
        s_EventZoneTypes.Insert("");
        s_EventZonePriorities.Insert(0);
        s_EventRuleIds.Insert("");
        s_EventReasons.Insert("");
        s_EventWarningCounts.Insert(0);
        InsertEmptyAsset();
    }

    private static void AddAssetEvent(string eventType, string playerName, string playerId, vector position, string assetId, string assetKind, string assetClass, string assetState, string ownerState, string ownerId, string ownerName, string ownerSource, string evidenceSource, string evidenceType, bool writeFile = true)
    {
        s_EventSequences.Insert(s_NextSequence);
        s_EventTimestamps.Insert(BuildUtcTimestamp());
        s_EventTypes.Insert(eventType);
        s_EventPlayerNames.Insert(playerName);
        s_EventPlayerIds.Insert(playerId);
        s_EventKillerNames.Insert("");
        s_EventKillerIds.Insert("");
        s_EventWeaponClasses.Insert("");
        s_EventWeaponDisplayNames.Insert("");
        s_EventCauses.Insert("");
        s_EventDistances.Insert(0.0);
        s_EventKillerPositions.Insert("0 0 0");
        s_EventVictimPositions.Insert(position);
        InsertEmptyContext();
        s_EventAssetIds.Set(s_EventAssetIds.Count() - 1, assetId);
        s_EventAssetKinds.Set(s_EventAssetKinds.Count() - 1, assetKind);
        s_EventAssetClasses.Set(s_EventAssetClasses.Count() - 1, assetClass);
        s_EventAssetStates.Set(s_EventAssetStates.Count() - 1, assetState);
        s_EventAssetOwnerStates.Set(s_EventAssetOwnerStates.Count() - 1, ownerState);
        s_EventAssetOwnerIds.Set(s_EventAssetOwnerIds.Count() - 1, ownerId);
        s_EventAssetOwnerNames.Set(s_EventAssetOwnerNames.Count() - 1, ownerName);
        s_EventAssetOwnerSources.Set(s_EventAssetOwnerSources.Count() - 1, ownerSource + "|" + evidenceSource + "|" + evidenceType);
        s_NextSequence++;

        EnforceRetentionLimit();
        if (writeFile)
        {
            WriteEventsFile();
        }
        Print(SentinelConstants.LOG_PREFIX + " asset event " + eventType + " id=" + assetId + " owner_state=" + ownerState);
    }

    private static void InsertEmptyAsset()
    {
        s_EventAssetIds.Insert("");
        s_EventAssetKinds.Insert("");
        s_EventAssetClasses.Insert("");
        s_EventAssetStates.Insert("");
        s_EventAssetOwnerStates.Insert("");
        s_EventAssetOwnerIds.Insert("");
        s_EventAssetOwnerNames.Insert("");
        s_EventAssetOwnerSources.Insert("");
        s_EventAssetDetails.Insert("");
    }

    private static void EnforceRetentionLimit()
    {
        while (s_EventSequences.Count() > SentinelVersion.EVENT_RETENTION_LIMIT)
        {
            s_EventSequences.Remove(0);
            s_EventTimestamps.Remove(0);
            s_EventTypes.Remove(0);
            s_EventPlayerNames.Remove(0);
            s_EventPlayerIds.Remove(0);
            s_EventKillerNames.Remove(0);
            s_EventKillerIds.Remove(0);
            s_EventWeaponClasses.Remove(0);
            s_EventWeaponDisplayNames.Remove(0);
            s_EventCauses.Remove(0);
            s_EventDistances.Remove(0);
            s_EventKillerPositions.Remove(0);
            s_EventVictimPositions.Remove(0);
            s_EventZoneIds.Remove(0);
            s_EventZoneNames.Remove(0);
            s_EventZoneTypes.Remove(0);
            s_EventZonePriorities.Remove(0);
            s_EventRuleIds.Remove(0);
            s_EventReasons.Remove(0);
            s_EventWarningCounts.Remove(0);
            s_EventAssetIds.Remove(0);
            s_EventAssetKinds.Remove(0);
            s_EventAssetClasses.Remove(0);
            s_EventAssetStates.Remove(0);
            s_EventAssetOwnerStates.Remove(0);
            s_EventAssetOwnerIds.Remove(0);
            s_EventAssetOwnerNames.Remove(0);
            s_EventAssetOwnerSources.Remove(0);
            s_EventAssetDetails.Remove(0);
        }
    }

    static string UtcTimestamp()
    {
        return BuildUtcTimestamp();
    }

    private static string BuildUtcTimestamp()
    {
        int year;
        int month;
        int day;
        int hour;
        int minute;
        int second;

        GetYearMonthDayUTC(year, month, day);
        GetHourMinuteSecondUTC(hour, minute, second);

        return year.ToString() + "-" + Pad2(month) + "-" + Pad2(day) + "T" + Pad2(hour) + ":" + Pad2(minute) + ":" + Pad2(second) + "Z";
    }

    private static string Pad2(int value)
    {
        if (value < 10)
        {
            return "0" + value.ToString();
        }

        return value.ToString();
    }

    private static string BuildEventId(int sequence)
    {
        return s_SessionId + "-" + sequence.ToString();
    }

    static string EscapeJsonPublic(string value)
    {
        return EscapeJson(value);
    }

    // Names and reasons are free text; one raw quote, backslash or line break makes the whole file
    // unreadable. Swapped for lookalikes, so nothing needs escaping twice.
    private static string EscapeJson(string value)
    {
        value.Replace("\\", "/");
        value.Replace("\"", "'");
        value.Replace("\n", " ");
        value.Replace("\r", " ");
        value.Replace("\t", " ");
        return value;
    }

    // Zone the kill/death happened in (empty strings when outside every zone); always the event's last field.
    private static void WriteZone(FileHandle file, int i)
    {
        FPrintln(file, "      \"zone\": {");
        FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventZoneIds.Get(i)) + "\",");
        FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventZoneNames.Get(i)) + "\",");
        FPrintln(file, "        \"type\": \"" + EscapeJson(s_EventZoneTypes.Get(i)) + "\",");
        FPrintln(file, "        \"priority\": " + s_EventZonePriorities.Get(i).ToString());
        FPrintln(file, "      }");
    }

    private static void WritePosition(FileHandle file, string fieldName, vector position, bool trailingComma)
    {
        string suffix = "";
        if (trailingComma)
        {
            suffix = ",";
        }

        FPrintln(file, "      \"" + fieldName + "\": {");
        FPrintln(file, "        \"x\": " + position[0].ToString() + ",");
        FPrintln(file, "        \"y\": " + position[1].ToString() + ",");
        FPrintln(file, "        \"z\": " + position[2].ToString());
        FPrintln(file, "      }" + suffix);
    }

    private static void WriteEventsFile()
    {
        FileHandle file = OpenFile(SentinelConstants.EVENTS_FILE, FileMode.WRITE);

        if (file == 0)
        {
            Print(SentinelConstants.LOG_PREFIX + " events.json open failed");
            return;
        }

        int eventCount = s_EventPlayerIds.Count();

        FPrintln(file, "{");
        FPrintln(file, "  \"schema_version\": 2,");
        FPrintln(file, "  \"session_id\": \"" + s_SessionId + "\",");
        FPrintln(file, "  \"retention_limit\": " + SentinelVersion.EVENT_RETENTION_LIMIT.ToString() + ",");
        FPrintln(file, "  \"count\": " + eventCount.ToString() + ",");
        FPrintln(file, "  \"events\": [");

        for (int i = 0; i < eventCount; i++)
        {
            if (i > 0)
            {
                FPrintln(file, "    ,");
            }

            FPrintln(file, "    {");
            FPrintln(file, "      \"event_id\": \"" + BuildEventId(s_EventSequences.Get(i)) + "\",");
            FPrintln(file, "      \"source_event_id\": \"" + BuildEventId(s_EventSequences.Get(i)) + "\",");
            FPrintln(file, "      \"session_id\": \"" + EscapeJson(s_SessionId) + "\",");
            FPrintln(file, "      \"sequence\": " + s_EventSequences.Get(i).ToString() + ",");
            FPrintln(file, "      \"timestamp\": \"" + s_EventTimestamps.Get(i) + "\",");
            FPrintln(file, "      \"type\": \"" + EscapeJson(s_EventTypes.Get(i)) + "\",");

            if (s_EventAssetIds.Get(i) != "")
            {
                ref array<string> evidenceParts = new array<string>();
                s_EventAssetOwnerSources.Get(i).Split("|", evidenceParts);
                string ownerSource = "";
                string evidenceSource = "server_world_observation";
                if (evidenceParts.Count() > 0)
                {
                    ownerSource = evidenceParts.Get(0);
                }
                if (evidenceParts.Count() > 1)
                {
                    evidenceSource = evidenceParts.Get(1);
                }

                string evidenceType = "world_observation";
                if (evidenceParts.Count() > 2 && evidenceParts.Get(2) != "")
                {
                    evidenceType = evidenceParts.Get(2);
                }

                FPrintln(file, "      \"player\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventPlayerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventPlayerIds.Get(i)) + "\"");
                FPrintln(file, "      },");
                WritePosition(file, "position", s_EventVictimPositions.Get(i), true);
                FPrintln(file, "      \"metadata\": {");
                FPrintln(file, "        \"asset\": {");
                FPrintln(file, "          \"id\": \"" + EscapeJson(s_EventAssetIds.Get(i)) + "\",");
                FPrintln(file, "          \"kind\": \"" + EscapeJson(s_EventAssetKinds.Get(i)) + "\",");
                FPrintln(file, "          \"class_name\": \"" + EscapeJson(s_EventAssetClasses.Get(i)) + "\",");
                FPrintln(file, "          \"state\": \"" + EscapeJson(s_EventAssetStates.Get(i)) + "\",");
                string identityScope = SentinelAssetIdentity.ScopeForId(s_EventAssetIds.Get(i));
                FPrintln(file, "          \"identity_scope\": \"" + identityScope + "\",");
                FPrintln(file, "          \"owner_status\": \"" + EscapeJson(s_EventAssetOwnerStates.Get(i)) + "\",");
                FPrintln(file, "          \"owner_player_id\": \"" + EscapeJson(s_EventAssetOwnerIds.Get(i)) + "\",");
                FPrintln(file, "          \"owner_player_name\": \"" + EscapeJson(s_EventAssetOwnerNames.Get(i)) + "\",");
                FPrintln(file, "          \"owner_source\": \"" + EscapeJson(ownerSource) + "\"");
                FPrintln(file, "        },");
                FPrintln(file, "        \"ownership_evidence\": {");
                FPrintln(file, "          \"type\": \"" + evidenceType + "\",");
                FPrintln(file, "          \"source\": \"" + EscapeJson(evidenceSource) + "\"");
                if (s_EventAssetDetails.Get(i) != "")
                {
                    FPrintln(file, "        },");
                    string detailsKey = "damage";
                    if (s_EventTypes.Get(i) == "vehicle_removed")
                    {
                        detailsKey = "removal";
                    }
                    FPrintln(file, "        \"" + detailsKey + "\": " + s_EventAssetDetails.Get(i));
                }
                else
                {
                    FPrintln(file, "        }");
                }
                FPrintln(file, "      }");
            }
            else if (s_EventTypes.Get(i) == "player_killed")
            {
                FPrintln(file, "      \"cause\": \"" + EscapeJson(s_EventCauses.Get(i)) + "\",");
                FPrintln(file, "      \"weapon\": {");
                FPrintln(file, "        \"class\": \"" + EscapeJson(s_EventWeaponClasses.Get(i)) + "\",");
                FPrintln(file, "        \"display_name\": \"" + EscapeJson(s_EventWeaponDisplayNames.Get(i)) + "\"");
                FPrintln(file, "      },");
                FPrintln(file, "      \"distance_m\": " + s_EventDistances.Get(i).ToString() + ",");
                FPrintln(file, "      \"killer\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventKillerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventKillerIds.Get(i)) + "\"");
                FPrintln(file, "      },");
                FPrintln(file, "      \"victim\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventPlayerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventPlayerIds.Get(i)) + "\"");
                FPrintln(file, "      },");
                WritePosition(file, "killer_position", s_EventKillerPositions.Get(i), true);
                WritePosition(file, "victim_position", s_EventVictimPositions.Get(i), true);
                WriteZone(file, i);
            }
            else if (s_EventTypes.Get(i) == "player_died")
            {
                FPrintln(file, "      \"cause\": \"" + EscapeJson(s_EventCauses.Get(i)) + "\",");
                FPrintln(file, "      \"player\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventPlayerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventPlayerIds.Get(i)) + "\"");
                FPrintln(file, "      },");
                WritePosition(file, "victim_position", s_EventVictimPositions.Get(i), true);
                WriteZone(file, i);
            }
            else if (s_EventTypes.Get(i) == "zone_enter" || s_EventTypes.Get(i) == "zone_exit" || s_EventTypes.Get(i) == "rule_warning_1" || s_EventTypes.Get(i) == "rule_warning_2" || s_EventTypes.Get(i) == "rule_kick")
            {
                FPrintln(file, "      \"player\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventPlayerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventPlayerIds.Get(i)) + "\"");
                FPrintln(file, "      },");
                WritePosition(file, "position", s_EventVictimPositions.Get(i), true);
                FPrintln(file, "      \"zone\": {");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventZoneIds.Get(i)) + "\",");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventZoneNames.Get(i)) + "\",");
                FPrintln(file, "        \"type\": \"" + EscapeJson(s_EventZoneTypes.Get(i)) + "\",");
                FPrintln(file, "        \"priority\": " + s_EventZonePriorities.Get(i).ToString());
                FPrintln(file, "      },");
                FPrintln(file, "      \"rule_id\": \"" + EscapeJson(s_EventRuleIds.Get(i)) + "\",");
                FPrintln(file, "      \"warning_count\": " + s_EventWarningCounts.Get(i).ToString() + ",");
                FPrintln(file, "      \"reason\": \"" + EscapeJson(s_EventReasons.Get(i)) + "\"");
            }
            else if (s_EventTypes.Get(i) == "purge_warning" || s_EventTypes.Get(i) == "purge_started" || s_EventTypes.Get(i) == "purge_ended" || s_EventTypes.Get(i) == "server_started")
            {
                FPrintln(file, "      \"reason\": \"" + EscapeJson(s_EventReasons.Get(i)) + "\",");
                FPrintln(file, "      \"metadata\": {");
                FPrintln(file, "        \"seconds_remaining\": " + s_EventWarningCounts.Get(i).ToString());
                FPrintln(file, "      }");
            }
            else
            {
                FPrintln(file, "      \"player\": {");
                FPrintln(file, "        \"name\": \"" + EscapeJson(s_EventPlayerNames.Get(i)) + "\",");
                FPrintln(file, "        \"id\": \"" + EscapeJson(s_EventPlayerIds.Get(i)) + "\"");
                FPrintln(file, "      }");
            }

            FPrintln(file, "    }");
        }

        FPrintln(file, "  ]");
        FPrintln(file, "}");

        CloseFile(file);
    }
}
