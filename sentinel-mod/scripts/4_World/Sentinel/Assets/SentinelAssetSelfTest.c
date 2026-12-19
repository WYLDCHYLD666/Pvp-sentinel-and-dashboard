// Start-up self-test for the world-independent asset logic (Block 1).
// Runs only when asset_intelligence.json has "self_test_on_start": true and
// prints one PASS/FAIL line per case to the script log.
class SentinelAssetSelfTest
{
    private static int s_Failures;

    static int Run()
    {
        s_Failures = 0;
        Check("harness", true);

        string scope;
        Check("format_zero_is_pending", SentinelAssetIdentity.FormatPersistent("vehicle:", 0, 0, 0, 0) == "");
        Check("vehicle_ids_distinct", SentinelAssetIdentity.FormatPersistent("vehicle:", 1, 2, 3, 4) != SentinelAssetIdentity.FormatPersistent("vehicle:", 1, 2, 3, 5));
        bool pendingOk = SentinelAssetIdentity.BaseId(SentinelAssetIdentity.NO_TERRITORY, "", scope) == "";
        Check("pending_until_persistent_id", pendingOk && scope == "PENDING");
        Check("territory_wins", SentinelAssetIdentity.BaseId(7, "p:1-2-3-4", scope) == "base:territory:7");
        Check("territory_zero_is_valid", SentinelAssetIdentity.BaseId(0, "p:1-2-3-4", scope) == "base:territory:0");
        Check("no_territory_uses_anchor", SentinelAssetIdentity.BaseId(SentinelAssetIdentity.NO_TERRITORY, "p:1-2-3-4", scope) == "base:anchor:1-2-3-4");
        Check("no_flag_no_territory", SentinelAssetIndex.TerritoryIdOf(null) == SentinelAssetIdentity.NO_TERRITORY);
        array<string> members = {"p:9-9-9-9", "p:1-0-0-0", ""};
        Check("anchor_stable_order", SentinelAssetIdentity.PickAnchor(members) == "p:1-0-0-0");

        Check("scope_from_prefix", SentinelAssetIdentity.ScopeForId("base:anchor:1-2-3-4") == "BASE_ANCHOR" && SentinelAssetIdentity.ScopeForId("vehicle:x:abc") == "EXPANSION_VEHICLE");

        Check("owner_change_detected", SentinelAssetOwnership.OwnerChanged("UNKNOWN", "", "VERIFIED", "76561198000000000"));
        Check("owner_same_no_event", !SentinelAssetOwnership.OwnerChanged("VERIFIED", "a", "VERIFIED", "a"));

        Check("first_hit_opens_window", SentinelDamageAggregator.Add("selftest", "p", "P", "ammo", 10, 0));
        Check("second_hit_same_window", !SentinelDamageAggregator.Add("selftest", "p", "P", "ammo", 5, 1000));
        Check("new_window_after_30s", SentinelDamageAggregator.Add("selftest", "p", "P", "ammo", 5, 31000));
        SentinelDamageAggregator.Reset();
        Check("part_kind_gate_before_wall", SentinelPartHits.PartKind("Wall_Gate") == "gate");
        Check("part_kind_wall", SentinelPartHits.PartKind("wall_metal_up") == "wall" && SentinelPartHits.PartKind("level_1_wall_2_wood_down") == "wall");
        Check("part_kind_door", SentinelPartHits.PartKind("bbp_door_wood") == "door");
        Check("part_kind_other", SentinelPartHits.PartKind("level_1_roof") == "other");
        SentinelPartHits.Remember(-626262, "Wall_Gate", "p:1", "P1", "Bullet_556x45", 0);
        Check("last_hit_found_within_60s", SentinelPartHits.TakeRecent(-626262, "wall_gate", 30000) != null);
        Check("last_hit_used_once", SentinelPartHits.TakeRecent(-626262, "wall_gate", 30000) == null);
        SentinelPartHits.Remember(-626262, "wall_gate", "p:1", "P1", "", 0);
        Check("last_hit_too_old", SentinelPartHits.TakeRecent(-626262, "wall_gate", 61000) == null);
        SentinelPartHits.Remember(-626262, "wall_gate", "", "", "", 0);
        Check("unidentified_hit_not_remembered", SentinelPartHits.TakeRecent(-626262, "wall_gate", 1000) == null);
        SentinelPartHits.Reset();
        Check("zero_damage_not_reported", !SentinelDamageAggregator.Reportable(0) && SentinelDamageAggregator.Reportable(0.5));
        bool firstKill = SentinelAssetIndex.MarkKilled(-525252);
        bool repeatKill = SentinelAssetIndex.MarkKilled(-525252);
        SentinelAssetIndex.ForgetKilled(-525252);
        Check("repeat_kill_ignored", firstKill && !repeatKill);
        SentinelAssetIndex.MarkPendingStoreId(-424242);
        SentinelAssetIndex.ClearPendingStoreId(-424242);
        Check("garage_store_failed_clears_flag", SentinelAssetIndex.NextStateOnDelete(false, SentinelAssetIndex.IsPendingStoreId(-424242), false) == "removed");

        Check("shutdown_delete_ignored", SentinelAssetIndex.NextStateOnDelete(true, false, false) == "");
        Check("store_beats_remove", SentinelAssetIndex.NextStateOnDelete(false, true, false) == "stored");
        Check("plain_delete_removed", SentinelAssetIndex.NextStateOnDelete(false, false, false) == "removed");
        Check("killed_then_delete_no_change", SentinelAssetIndex.NextStateOnDelete(false, false, true) == "");

        // Covered Expansion vehicles keep their Sentinel ID (2026-12-13).
        Check("alias_wins", SentinelVehicleAliases.Pick("vehicle:p:1-2-3-4", "vehicle:p:9-9-9-9") == "vehicle:p:1-2-3-4");
        Check("no_alias_uses_engine", SentinelVehicleAliases.Pick("", "vehicle:p:9-9-9-9") == "vehicle:p:9-9-9-9");
        Check("nothing_saved_never_stored", !SentinelVehicleAliases.IsBeingStored(null));
        SentinelVehicleAliases.Remember("", "vehicle:p:1-2-3-4");
        Check("empty_gid_not_remembered", SentinelVehicleAliases.Lookup("") == "");

        // Key holders and unsafe names (2026-12-15).
        array<string> nobody = {};
        array<string> bothKeys = {"p1", "p2"};
        Check("no_key_keeps_holder", !SentinelAssetOwnership.HolderChanged("p1", nobody));
        Check("second_key_no_flip", !SentinelAssetOwnership.HolderChanged("p2", bothKeys));
        Check("new_holder_detected", SentinelAssetOwnership.HolderChanged("p3", bothKeys) && SentinelAssetOwnership.HolderChanged("", bothKeys));
        Check("json_unsafe_name", SentinelEventStore.EscapeJsonPublic("a\"b\\c\nd") == "a'b/c d");
        // PvP per zone (2026-12-15).
        string zoneJson = "{\"schema\":1,\"revision\":1,\"zones\":[{\"id\":\"a\",\"type\":\"event\",\"shape\":\"circle\",\"enabled\":true,\"pvp_enabled\":true,\"centre\":[100,100],\"radius\":50},{\"id\":\"b\",\"type\":\"event\",\"shape\":\"circle\",\"enabled\":true,\"centre\":[300,100],\"radius\":50},{\"id\":\"c\",\"type\":\"pvp\",\"shape\":\"circle\",\"enabled\":true,\"centre\":[500,100],\"radius\":50}]}";
        SentinelPvPZoneManager zones = new SentinelPvPZoneManager();
        Check("zone_test_loads", zones.LoadForSelfTest(zoneJson));
        Check("event_zone_pvp_on", zones.ArePositionsInSamePvPZone("90 0 100", "110 0 100") && zones.IsPositionInPvPZone("100 0 100"));
        Check("event_zone_default_off", !zones.ArePositionsInSamePvPZone("290 0 100", "310 0 100"));
        Check("pvp_zone_still_on", zones.ArePositionsInSamePvPZone("490 0 100", "510 0 100"));
        Check("pvp_needs_same_zone", !zones.ArePositionsInSamePvPZone("100 0 100", "500 0 100") && !zones.ArePositionsInSamePvPZone("100 0 100", "200 0 100"));
        Check("json_plain_name_unchanged", SentinelEventStore.EscapeJsonPublic("O'Neil [TAG]") == "O'Neil [TAG]");
        // Kill feed names (2026-12-16).
        Check("ai_prefix_dropped", SentinelKillFeedNames.WithoutAiPrefix("AI Cyril (Svetloyarsk)") == "Cyril (Svetloyarsk)");
        Check("other_names_kept", SentinelKillFeedNames.WithoutAiPrefix("Aidan") == "Aidan" && SentinelKillFeedNames.WithoutAiPrefix("AI ") == "AI " && SentinelKillFeedNames.WithoutAiPrefix("") == "");
        // Why a vehicle went (2026-12-17).
        Check("removal_with_player", SentinelAssetIndex.RemovalJson(96.6, 3888000, -1, "p1", "A\"b", 7.4) == "{\"health_percent\": 97, \"lifetime_before_s\": 3888000, \"lifetime_s\": -1, \"nearest_player\": {\"id\": \"p1\", \"name\": \"A'b\", \"distance_m\": 7}}");
        Check("removal_nobody_online", SentinelAssetIndex.RemovalJson(0, -1, -1, "", "", -1) == "{\"health_percent\": 0, \"lifetime_before_s\": -1, \"lifetime_s\": -1, \"nearest_player\": null}");
        // Vanilla boats and motorbikes (2026-12-18): the game's own classes reach our hooks.
        Check("boat_is_tracked", GetGame().IsKindOf("Boat_01_Orange", "BoatScript"));
        Check("motorbikes_are_tracked", GetGame().IsKindOf("Motorbike_01_Red", "MotorbikeScript") && GetGame().IsKindOf("Motorbike_02_Red", "MotorbikeScript"));
        // Zombies are removed from trader zones only (2026-12-19).
        string traderJson = "{\"schema\":1,\"revision\":1,\"zones\":[{\"id\":\"t\",\"type\":\"trader\",\"shape\":\"circle\",\"enabled\":true,\"priority\":100,\"centre\":[100,100],\"radius\":50},{\"id\":\"p\",\"type\":\"pvp\",\"shape\":\"circle\",\"enabled\":true,\"priority\":200,\"centre\":[140,100],\"radius\":20},{\"id\":\"off\",\"type\":\"trader\",\"shape\":\"circle\",\"enabled\":false,\"centre\":[500,100],\"radius\":50}]}";
        SentinelPvPZoneManager traderZones = new SentinelPvPZoneManager();
        Check("trader_zone_test_loads", traderZones.LoadForSelfTest(traderJson));
        Check("trader_zone_clears_zombies", traderZones.IsInTraderZone("100 0 100"));
        Check("other_places_keep_zombies", !traderZones.IsInTraderZone("200 0 100") && !traderZones.IsInTraderZone("500 0 100") && !zones.IsInTraderZone("100 0 100"));
        Check("higher_priority_zone_keeps_zombies", !traderZones.IsInTraderZone("140 0 100"));
        return s_Failures;
    }

    static void Check(string name, bool ok)
    {
        if (ok)
        {
            Print(SentinelConstants.LOG_PREFIX + " SELFTEST PASS " + name);
            return;
        }

        s_Failures++;
        Print(SentinelConstants.LOG_PREFIX + " SELFTEST FAIL " + name);
    }
}
