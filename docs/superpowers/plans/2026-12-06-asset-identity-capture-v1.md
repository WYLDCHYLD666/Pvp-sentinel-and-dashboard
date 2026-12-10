# Block 1 — Asset Identity & Capture V1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give every base and vehicle one stable ID that survives restarts and movement, and record verified owners, destruction, garage storage and attackers. The live dashboard stops showing 551 duplicate bases and shows the real ones.

**Architecture:**
- **Mod: index instead of scan.** The mod drops the 60-second player-radius scan and the position-matching registry, which caused the duplicates. In their place it keeps an in-memory index fed by engine lifecycle hooks (`EEInit`, `EEKilled`, `EEDelete`).
- **Mod: ID sources.** Vehicle IDs come from the engine's persistent ID, or from Expansion's persistent ID where Expansion is loaded. Base IDs come from the Expansion territory, or else from a clustered anchor object's persistent ID.
- **Mod: outputs.** A 60-second `assets.json` snapshot carries the full inventory. `events.json` only carries changes: destroyed, stored, removed, aggregated damage, engine start/stop and owner verified.
- **Dashboard.** The dashboard ingests the snapshot next to the events and ignores the legacy registry IDs.

**Tech Stack:** DayZ Enforce Script (server mod `Sentinel`), DayZ Expansion scripts (optional, `#ifdef`-guarded), PHP 8.1 + SQLite (dashboard Event Engine).

**Spec:** `docs/base-vehicle-raid-audit-2026-12-06.md` (§3 data reliability, §4 vehicle coverage, §5 known bugs, §7 "Block 1", §8 live validation procedure).

## Global Constraints

**Source and versioning**
- Mod source of truth: `sentinel-mod/`, imported from the v0.10.1 bundle in Task 0. Bump the version to `0.11.0-alpha1` in `config.cpp`, `mod.cpp` and `SentinelVersion.c`.
- All work happens on branch `feature/asset-identity-v1`. Nothing is deployed to production. The live test is on **The Sentinel Development Environment** only (audit §8).

**Feature flag and coexistence**
- Feature flag: `asset_capture_v1_enabled` in `$profile:Sentinel/asset_intelligence.json`, **default `false`**.
- When it is false, behaviour is byte-for-byte v0.10.1. When it is true, `SentinelAssetObserver` scanning and `SentinelAssetRegistry.Resolve` are not called at all.

**Ownership and identity**
- Ownership values are only `VERIFIED`, `ASSOCIATED` or `UNKNOWN`. This block emits only `VERIFIED` or `UNKNOWN`. Never infer an owner from proximity.
- `owner_source` values: `expansion_territory`, `expansion_vehicle_key`.
- `identity_scope` values emitted by v0.11: `ENGINE_PERSISTENT`, `EXPANSION_VEHICLE`, `EXPANSION_TERRITORY`, `BASE_ANCHOR`, `PENDING`.
- Legacy scopes are `PERSISTED_SENTINEL_REGISTRY` and `SESSION_RUNTIME_OR_POSITIONAL`. The dashboard ignores them after this block.
- ID formats:
  - `vehicle:p:<b1>-<b2>-<b3>-<b4>`
  - `vehicle:x:<expansion id string>`
  - `base:territory:<territoryId>`
  - `base:anchor:<b1>-<b2>-<b3>-<b4>`

**Asset states**
- States: `active`, `destroyed` (only from `EEKilled`), `stored` (Expansion garage), `removed` (`EEDelete` without kill/store).
- A delete during server shutdown changes nothing.

**Expansion integration**
- All Expansion references go inside `#ifdef EXPANSIONMODVEHICLE`, `#ifdef EXPANSIONMODBASEBUILDING` or `#ifdef EXPANSIONMODGARAGE`. The mod must compile and run with no Expansion loaded.
- Verified Expansion API (from `G:\Dev stable\DayZ-Expansion-Scripts-experimental.zip`):
  - `CarScript.GetVehiclePersistentIDString()`, `CarScript.Expansion_GetOwnerUID()`, `Expansion_GetOwnerName()`
  - `ExpansionTerritoryModule.s_Instance.GetFlagAtPosition3D(vector position, float territorySize = -1)` returning `TerritoryFlag`
  - `TerritoryFlag.GetTerritoryID()`, `TerritoryFlag.GetTerritory()`
  - `ExpansionTerritory.GetOwnerID()`, `GetTerritoryMemberIDs()`
  - `ExpansionGarageModule.StoreVehicle(ExpansionGarageVehicleData, EntityAI)` (protected, returns bool)

**Event and file limits**
- Damage is aggregated to at most 1 `*_damaged` event per asset per **30 s**.
- The snapshot is written every **60 s** (`snapshot_interval_ms = 60000`) to `$profile:Sentinel/assets.json`, through `assets.json.tmp` then copy.
- Do not change the `events.json` 1000-event ring, nor the kill and zone events.

**Tests**
- The mod has no unit-test harness. Mod logic that can be tested without the world lives in pure static functions. Those are checked by `SentinelAssetSelfTest.Run()`, which runs at mission start when `self_test_on_start` is true and prints `[Sentinel] SELFTEST PASS <name>` / `[Sentinel] SELFTEST FAIL <name>` to the script log.
- Dashboard tests are PHP CLI scripts in `dashboard/event-engine/tests/`, run with `php tests/<Name>Test.php` and expected to print `PASS: …`.

## Review Focus

1. **Server shutdown deletes every entity.** `EEDelete` fires for all bases and vehicles when the mission ends, and must not mark them `removed`. Test: `SentinelAssetSelfTest` case `shutdown_delete_ignored` (Task 3).
2. **Persistent ID is zero in `EEInit` for entities loaded from storage.** Such an asset must stay `PENDING` and be re-resolved later, never given a throwaway ID. Test: `pending_until_persistent_id` (Task 2).
3. **A snapshot taken before the world has finished loading looks like mass disappearance.** The snapshot carries `complete:false` until `snapshot_settle_seconds` (120) after mission start. The dashboard never changes state because an asset is missing from a snapshot. Test: `AssetSnapshotTest` case "absent asset keeps state" (Task 7).
4. **Twin vehicles of the same class parked side by side** must get different IDs, because the IDs come from persistent IDs, not positions. Test: `vehicle_ids_distinct` (Task 2).
5. **A failed garage store** (`StoreVehicle` returns false) must not leave the vehicle marked `stored`. Test: `garage_store_failed_clears_flag` (Task 5).

---

### Task 0: Put the real source under version control

**Files:**
- Replace: `sentinel-mod/**` with the contents of `Downloads/Sentinel-UI-Bridge-v0.10.1/Sentinel-UI-Bridge-v0.10.1/Sentinel/` (keep `$PBOPREFIX$`)
- Create: `dashboard/event-engine/{lib,tests,tools,migrations}/` from the live server copies (`Sentinel-Upload-2026-12-06/STEP-5-asset-intelligence-fix/…` for `lib/`, `tests/`, `tools/`; snapshot `site1206/…/dashboard/event-engine/migrations/` for `migrations/`)

- [ ] **Step 1:** `git switch -c feature/asset-identity-v1`
- [ ] **Step 2:** Copy the v0.10.1 mod over `sentinel-mod/`. Run `git diff --stat`. Expected: only the files listed in the audit §1 diff (asset files added; config, constants, event store and others changed).
- [ ] **Step 3:** Copy the Event Engine files. Check that `grep -c "function nullable" dashboard/event-engine/lib/EventStore.php` prints `1`.
- [ ] **Step 4:** Commit: `chore: import live Sentinel v0.10.1 mod and Event Engine source`.

**Precondition:** before Task 1, ask the owner to confirm that v0.10.1 is the build running on the live server (audit §9).

### Task 1: Config flag and self-test harness

**Files:**
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Events/SentinelAssetIntelligenceSettings.c`
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetSelfTest.c`
- Modify: `sentinel-mod/scripts/5_Mission/Sentinel/ModdedMissionServer.c`

**Interfaces:**
- Produces:
  - `SentinelAssetIntelligenceConfig` new fields: `bool asset_capture_v1_enabled = false;`, `bool self_test_on_start = false;`, `int snapshot_interval_ms = 60000;`, `int snapshot_settle_seconds = 120;`, `int damage_aggregate_ms = 30000;`
  - `class SentinelAssetSelfTest { static int Run(); static void Check(string name, bool ok); }`. `Run()` returns the failure count. Later tasks add their cases inside `Run()`.

- [ ] **Step 1:** Add the fields. An existing `asset_intelligence.json` without them must load with the defaults: the loader keeps unset members, so check that `SentinelJsonFileLoader` does not wipe defaults.
- [ ] **Step 2:** In `ModdedMissionServer.OnInit`: if `self_test_on_start`, call `SentinelAssetSelfTest.Run()` and print `[Sentinel] SELFTEST DONE failures=<n>`. If `asset_capture_v1_enabled`, start `SentinelAssetIndex` (Task 3); otherwise start `SentinelAssetObserver` exactly as today.
- [ ] **Step 3:** Add one trivial case, `Check("harness", true)`.
- [ ] **Step 4:** Commit: `feat(mod): asset capture v1 flag and self-test harness`.

### Task 2: Identity resolution

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetIdentity.c`

**Interfaces:**
- Produces:
  - `static string FormatPersistent(string prefix, int b1, int b2, int b3, int b4)` returns `prefix + "p:" + b1-b2-b3-b4`, or `""` when all four are 0.
  - `static string VehicleId(CarScript car, out string scope)`. Under `EXPANSIONMODVEHICLE`, a non-empty `GetVehiclePersistentIDString()` gives `"vehicle:x:" + id` with scope `EXPANSION_VEHICLE`. Otherwise vanilla `GetPersistentID(b1,b2,b3,b4)` gives `"vehicle:p:…"` with scope `ENGINE_PERSISTENT`. If both are empty, it returns `""` with scope `PENDING`.
  - `static string BaseObjectKey(BaseBuildingBase obj)` returns `"p:b1-b2-b3-b4"` or `""`.
  - `static string BaseId(int territoryId, string anchorKey, out string scope)`. `territoryId > 0` gives `"base:territory:<id>"` with scope `EXPANSION_TERRITORY`. A non-empty `anchorKey` gives `"base:anchor:" + anchorKey without the "p:"` with scope `BASE_ANCHOR`. Otherwise `""` with scope `PENDING`.
  - `static string PickAnchor(array<string> memberKeys)` returns the lexicographically smallest non-empty key. It is stable while that member exists.

- [ ] **Step 1: Self-test cases** in `SentinelAssetSelfTest.Run()`:
  - `Check("format_zero_is_pending", FormatPersistent("vehicle:", 0,0,0,0) == "")`
  - `Check("vehicle_ids_distinct", FormatPersistent("vehicle:",1,2,3,4) != FormatPersistent("vehicle:",1,2,3,5))`
  - `Check("pending_until_persistent_id", BaseId(0, "", scope) == "" && scope == "PENDING")`
  - `Check("territory_wins", BaseId(7, "p:1-2-3-4", scope) == "base:territory:7")`
  - `Check("anchor_stable_order", PickAnchor({"p:9-9-9-9","p:1-0-0-0",""}) == "p:1-0-0-0")`
- [ ] **Step 2:** Implement. Run the dev server with `self_test_on_start=true`. Expected log: 6 `PASS` lines, `failures=0`, and no `Can't compile`.
- [ ] **Step 3:** Commit: `feat(mod): stable asset identity from persistent and Expansion IDs`.

### Task 3: Lifecycle index (replaces the scan)

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetIndex.c`
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Vehicles/SentinelVehicleBase.c`, `sentinel-mod/scripts/4_World/Sentinel/Bases/SentinelBaseBuildingBase.c` (add `EEInit`, `EEKilled`, `EEDelete` overrides that call the index only when the flag is on)
- Modify: `sentinel-mod/scripts/5_Mission/Sentinel/ModdedMissionServer.c` (`OnMissionFinish`: call `SentinelAssetIndex.BeginShutdown()` before `super`)

**Interfaces:**
- Consumes: Task 2 `SentinelAssetIdentity.*`.
- Produces:
  - `class SentinelAssetRecord { string id; string kind; string class_name; string scope; string state; vector pos; string owner_status; string owner_id; string owner_name; string owner_source; }`
  - `SentinelAssetIndex` statics:
    - `Start()`
    - `OnVehicleInit(CarScript)`, `OnBaseInit(BaseBuildingBase)`
    - `OnKilled(EntityAI)`, `OnDeleted(EntityAI)`
    - `MarkPendingStore(EntityAI)`, `ClearPendingStore(EntityAI)`
    - `BeginShutdown()`
    - `static string NextStateOnDelete(bool shuttingDown, bool pendingStore, bool killed)`: a pure function returning `""` (no change), `"stored"` or `"removed"`.
    - `array<ref SentinelAssetRecord> Records()`
    - `ResolvePending()`: called each snapshot tick; re-tries `PENDING` IDs and re-clusters bases.
- Base clustering: base objects within `base_cluster_radius_metres` (60) of each other form one base. The territory ID comes from `GetFlagAtPosition3D(centroid)` under `EXPANSIONMODBASEBUILDING`. The anchor comes from `PickAnchor` over the members' `BaseObjectKey`. The centroid is the mean of member positions (fixes audit bug 3).
- Records are kept by `EntityAI` id in a `map<int, ref SentinelAssetRecord>`. On delete the record is moved to a `departed` list that is written once in the next snapshot, then dropped.

- [ ] **Step 1: Self-test cases:**
  - `Check("shutdown_delete_ignored", NextStateOnDelete(true,false,false) == "")`
  - `Check("store_beats_remove", NextStateOnDelete(false,true,false) == "stored")`
  - `Check("plain_delete_removed", NextStateOnDelete(false,false,false) == "removed")`
  - `Check("killed_then_delete_no_change", NextStateOnDelete(false,false,true) == "")`
- [ ] **Step 2:** Implement. `EEInit` defers registration by 1 s (`CallLater`) so the persistent ID is loaded. Assets still `PENDING` are retried by `ResolvePending()`. `OnKilled` sets `destroyed` and emits `vehicle_destroyed` / `base_object_destroyed` through `SentinelEventStore.AddAssetEvent` with the resolved ID.
- [ ] **Step 3:** Dev server with the flag on. Expected log line: `[Sentinel] asset index vehicles=<n> bases=<m>` after 120 s. It must not repeat with growing counts across 3 snapshot ticks while nothing changes in-game.
- [ ] **Step 4:** Commit: `feat(mod): lifecycle-driven asset index replaces radius scan`.

### Task 4: Ownership (VERIFIED only from Expansion)

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetOwnership.c`

**Interfaces:**
- Consumes: `SentinelAssetRecord` (Task 3).
- Produces:
  - `static void ApplyVehicleOwner(CarScript car, SentinelAssetRecord rec)`: under `EXPANSIONMODVEHICLE`, a non-empty `Expansion_GetOwnerUID()` gives `VERIFIED` / `expansion_vehicle_key`; otherwise `UNKNOWN` with empty id and name.
  - `static void ApplyTerritoryOwner(TerritoryFlag flag, SentinelAssetRecord rec, out array<string> memberIds)`: `GetTerritory().GetOwnerID()` gives `VERIFIED` / `expansion_territory`. `memberIds` comes from `GetTerritoryMemberIDs()` and is written to the snapshot as `territory_member_ids`.
  - `static bool OwnerChanged(string oldStatus, string oldId, string newStatus, string newId)`: pure.
- When `OwnerChanged` is true, emit one `<kind>_owner_verified` event via the existing `AddAssetEvent` signature (`evidenceSource = "provider_owner_api"`). Replace the runtime-ID path in `RecordAssetOwnerVerified` (audit bug 8).

- [ ] **Step 1: Self-test:** `Check("owner_change_detected", OwnerChanged("UNKNOWN","", "VERIFIED","76561…") )` and `Check("owner_same_no_event", !OwnerChanged("VERIFIED","a","VERIFIED","a"))`.
- [ ] **Step 2:** Implement. Ownership is re-read in `ResolvePending()` each snapshot tick, not per frame.
- [ ] **Step 3:** Commit: `feat(mod): verified ownership from Expansion keys and territories`.

### Task 5: Attacker, damage aggregation, garage storage

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelDamageAggregator.c`
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelGarageHook.c` (whole file inside `#ifdef EXPANSIONMODGARAGE`)
- Modify: `SentinelVehicleBase.c`, `SentinelBaseBuildingBase.c` (`EEHitBy`)

**Interfaces:**
- Produces:
  - `class SentinelDamageAggregator { static bool Add(string assetId, string attackerId, string attackerName, string ammo, float damage, int nowMs); static void FlushDue(int nowMs); }`. `Add` returns true when this hit opens a new 30 s window; the window's single event is emitted in `FlushDue`, called every snapshot tick and at window end, with `metadata.damage = {hits, total, attackers[], ammo[]}`.
  - `static PlayerBase AttackerOf(EntityAI source)` returns `PlayerBase.Cast(source.GetHierarchyRootPlayer())`, or null (fixes audit bug 4).
  - `modded class ExpansionGarageModule { override protected bool StoreVehicle(ExpansionGarageVehicleData d, EntityAI v) }`: call `SentinelAssetIndex.MarkPendingStore(v)`, then `super`. If the result is false, call `ClearPendingStore(v)`.
- When the flag is on, `EEHitBy` stops calling `RecordBaseActivity` / `RecordVehicleActivity` directly (removes per-hit file writes, audit bug 5).

- [ ] **Step 1: Self-test:**
  - `Check("first_hit_opens_window", Add("a","p","P","ammo",10,0))`
  - `Check("second_hit_same_window", !Add("a","p","P","ammo",5,1000))`
  - `Check("new_window_after_30s", Add("a","p","P","ammo",5,31000))`
  - `Check("garage_store_failed_clears_flag", …)`: after `MarkPendingStore(x); ClearPendingStore(x)`, `NextStateOnDelete(false, IsPendingStore(x), false) == "removed"`. Expose `static bool IsPendingStore(EntityAI)`.
- [ ] **Step 2:** Implement.
- [ ] **Step 3:** Commit: `feat(mod): attacker capture, 30s damage aggregation, garage storage state`.

### Task 6: Snapshot writer `assets.json`

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetSnapshot.c`
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Core/SentinelConstants.c` (`ASSETS_FILE = "$profile:Sentinel/assets.json"`)
- Modify: `SentinelVersion.c`, `config.cpp`, `mod.cpp` → `0.11.0-alpha1`

**Interfaces:**
- Produces: the file schema consumed by Task 7.

```json
{ "schema_version": 1, "session_id": "…", "generated_at": "2026-12-06T12:00:00Z", "complete": false,
  "assets": [ { "id": "vehicle:p:1-2-3-4", "kind": "vehicle", "class_name": "OffroadHatchback",
                "identity_scope": "ENGINE_PERSISTENT", "state": "active",
                "position": {"x":0,"y":0,"z":0},
                "owner_status": "UNKNOWN", "owner_player_id": "", "owner_player_name": "", "owner_source": "",
                "territory_member_ids": [] } ],
  "departed": [ { "id": "…", "kind": "vehicle", "state": "stored" } ] }
```

- `complete` becomes true once `snapshot_settle_seconds` have passed since mission start. Write the `.tmp` file, then `CopyFile` it over `assets.json`, then delete the `.tmp`.
- [ ] **Step 1:** Implement. Write the file every `snapshot_interval_ms`, using the existing call queue.
- [ ] **Step 2:** Dev server: download `assets.json` and check it with `php -r 'var_dump(json_decode(file_get_contents("assets.json"),true)!==null);'` → `bool(true)`.
- [ ] **Step 3:** Commit: `feat(mod): 60s assets.json snapshot, version 0.11.0-alpha1`.

### Task 7: Dashboard ingests the snapshot and drops legacy IDs

**Files:**
- Modify: `dashboard/event-engine/lib/EventStore.php`
- Create: `dashboard/event-engine/lib/AssetSnapshotIngestor.php`
- Modify: `dashboard/api/pull-events.php` (also download `assets.json` next to `events.json`; a missing remote file is not an error)
- Create: `dashboard/event-engine/tests/AssetSnapshotTest.php`
- Create: `dashboard/event-engine/tools/retire-legacy-assets.php` (CLI only; `--dry-run`; deletes `intelligence_*` rows whose `metadata_json` `identity_scope` is a legacy scope)

**Interfaces:**
- Consumes: Task 6 schema.
- Produces:
  - `EventStore::projectAssetSnapshotRow(string $serverId, array $asset, string $observedAtUtc): void`: same upsert and VERIFIED-protection rules as `projectAssetEvent`, never touches `last_activity_at`.
  - `EventStore::markAssetDeparted(string $serverId, string $assetId, string $state, string $atUtc): void`: only `destroyed|stored|removed`.
  - `SentinelAssetSnapshotIngestor::ingestFile(string $serverId, string $file): array` returns `['assets'=>int,'departed'=>int,'complete'=>bool,'ignored_legacy'=>int]`.
  - `projectAssetEvent` returns early when `asset.identity_scope` is `PERSISTED_SENTINEL_REGISTRY` or `SESSION_RUNTIME_OR_POSITIONAL`.

- [ ] **Step 1: Write `AssetSnapshotTest.php`** with a fixture of 2 vehicles (same class, 5 m apart, different IDs), 1 territory base VERIFIED, 1 departed `stored`. Assertions:
  - `count(listAssets('server-a','vehicle')) === 2`
  - the territory base has `owner_status === 'VERIFIED'` and `owner_source === 'expansion_territory'`
  - the departed asset has `state === 'stored'`
  - **"absent asset keeps state":** ingest a second snapshot without vehicle 2 → vehicle 2 `state` is still `active`
  - re-ingesting the same file changes no counts
  - `server-b` sees nothing
  - a `projectAssetEvent` call with `identity_scope = 'PERSISTED_SENTINEL_REGISTRY'` creates no row
- [ ] **Step 2:** Run `php tests/AssetSnapshotTest.php`. Expected: FAIL (class not found).
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run all four tests. Expected: `AssetSnapshotTest`, `AssetProjectionTest` and `EventIngestorTest` print PASS. `CombatAnalyticsTest` "weapon aggregate" fails before and after; that is a pre-existing test bug and out of scope.
- [ ] **Step 5:** Commit: `feat(dashboard): ingest assets.json snapshot, ignore legacy asset IDs`.

### Task 8: Dev-server validation and handover

- [ ] **Step 1:** Build the PBO from `sentinel-mod/` and deploy it to **The Sentinel Development Environment** only, after backing up `$profile:Sentinel/` and the current PBO.
- [ ] **Step 2:** Run audit §8 steps 3–12 with `asset_capture_v1_enabled=true` and `self_test_on_start=true`. Record each result (pass/fail plus a log line or file excerpt) in `docs/asset-identity-v1-validation.md`.
- [ ] **Step 3:** Pass criteria:
  - `SELFTEST DONE failures=0`
  - twin cars have different IDs
  - the asset count is unchanged across 2 restarts
  - a garaged car shows `stored`, a destroyed one `destroyed`, an admin-deleted one `removed`
  - a server restart produces no `removed`
  - attacker ID is present on wall damage
  - at most 1 damage event per 30 s per asset
  - zone HUD, overlays, 3-strike kick and Purge countdown/siren still work
  - server FPS within 5% of baseline
- [ ] **Step 4:** Commit the validation doc. Only then, with the owner's approval, deploy the dashboard part (Task 7 files plus `retire-legacy-assets.php --dry-run`, then the real run) and enable the flag on production.
