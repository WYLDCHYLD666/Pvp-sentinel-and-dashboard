# Covered Vehicle Identity Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When an Expansion vehicle is covered, Sentinel records it as `stored` (not `removed`). When it is uncovered, it comes back under the same Sentinel ID with its history intact.

**Architecture:**
- **Detecting a cover.** Expansion covers a car by saving it to a storage file named after its Expansion GlobalID, then deleting the car. The file is written before the delete (`ExpansionEntityStorageModule.SaveToFileAndReplace`). So in Sentinel's existing `OnDeleted` hook, a vehicle whose storage file exists is being covered → state `stored`. No `modded class` of Expansion is needed, so this avoids the load-order problem that holds back the garage hook.
- **Keeping the ID.** At that moment Sentinel saves `GlobalID hex → Sentinel ID` to a small alias file. When any vehicle registers, Sentinel checks the alias file first. Expansion restores the GlobalID on uncover, so the car gets its old Sentinel ID back.
- **Dashboard.** No change. It already stores `stored` (garage), and a later snapshot row with the same ID makes the car active again.

**Tech Stack:** DayZ Enforce Script (`sentinel-mod`, `#ifdef EXPANSIONMODVEHICLE`), Expansion 1.9.86 Core/Vehicles.

**Spec:** this session's finding. The Land Rover covered at 19:24 UTC on The Crazies was recorded as `vehicle_removed`. Expansion code read: `ExpansionVehicle.CoverEx`, `ExpansionEntityStoragePlaceholder.Expansion_StoreEntityAndReplace`, `ExpansionEntityStorageModule.SaveToFileAndReplace` / `GetFileName`, and the placeholder's restore (deletes the file).

## Global Constraints

- Never mark a vehicle `stored` without evidence. The only evidence is the Expansion storage file existing for that GlobalID at delete time. Everything else keeps today's rules (killed → destroyed, otherwise removed).
- A zero GlobalID (`IsZero()`) never makes an alias and never matches one.
- Alias file: `$profile:Sentinel/vehicle_aliases.json`, format `{"<globalIdHex>": "<sentinel vehicle id>"}`.
  - Read once at start; write on every change.
  - Entries are removed when that vehicle is destroyed or removed (not when it is stored).
- Engine-ID vehicles with no alias keep their current IDs. Existing dashboard history must not change.
- Version `0.11.0-alpha8` in `config.cpp`, `mod.cpp` and `SentinelVersion.c`. If the key-holder plan ships first, use the next number.
- No `meta.cpp` in `@SentinelServer`.
- Dev server first. The Crazies only with the user's yes, for the upload and then the restart.
- Branch `feat/covered-vehicle-identity`.

## Review Focus

1. **The car stays covered across a restart.** Expected: it stays `stored` on the dashboard. After a later uncover it returns with its old ID, because the alias file persists.
2. **The car is destroyed after being uncovered.** Expected: `destroyed` under the old ID, and the alias entry is removed.
3. **A normal admin delete (COT) of an Expansion car that was never covered.** Expected: `removed`, exactly as today (no storage file exists).
4. **Shutdown.** Expected: deletes during shutdown still record nothing (existing `s_ShuttingDown` rule) and the alias file is untouched.
5. **The engine ID does not change on uncover after all.** Expected: the alias lookup returns the same ID anyway, so nothing breaks.

---

### Task 0: Confirm the split on the dev server (no code)

- [ ] **Step 1:** On DEV, spawn an Expansion car and wait 60 s. Note its `id` in `config/Sentinel/assets.json`.
- [ ] **Step 2:** Cover it, wait 60 s, uncover it, wait 60 s. Note the new `id`.
  - Expected: different IDs (this confirms the bug), plus one `vehicle_removed` event.
  - **If the IDs are the same,** only Task 1 Steps 2–3 (the stored state) are needed. Record this ruling in the ledger and skip the alias parts.

### Task 1: Mod records covers as stored and keeps the ID on uncover

**Files:**
- Create: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelVehicleAliases.c`
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetIndex.c`
  - `RegisterVehicle`, about lines 105–126.
  - `OnDeleted`, about lines 207–236.
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetSelfTest.c`
- Modify: the version strings in the three files above.

**Interfaces (new class `SentinelVehicleAliases`, all static):**
- `static string GlobalIdHex(CarScript car)`
  - Under `#ifdef EXPANSIONMODVEHICLE`: `car.GetExpansionVehicle().GetGlobalID()`. Return `""` if it is null or `IsZero()`, else `IDToHex()`.
  - Without Expansion: return `""`.
- `static bool IsBeingStored(string gidHex)`: `gidHex != ""` and `FileExist(ExpansionEntityStorageModule.GetFileName(gidHex))`. Without Expansion: `false`.
- `static string Lookup(string gidHex)`: the Sentinel ID, or `""`.
- `static void Remember(string gidHex, string sentinelId)` and `static void Forget(string gidHex)`: update the map and write the file.
- `static string Pick(string aliasId, string engineId)`: pure. Returns `aliasId` if it is set, else `engineId`.

- [ ] **Step 1: Write the failing self-tests** in `SentinelAssetSelfTest.Run()`:
  - `Check("alias_wins", SentinelVehicleAliases.Pick("vehicle:p:1-2-3-4", "vehicle:p:9-9-9-9") == "vehicle:p:1-2-3-4");`
  - `Check("no_alias_uses_engine", SentinelVehicleAliases.Pick("", "vehicle:p:9-9-9-9") == "vehicle:p:9-9-9-9");`
  - `Check("stored_on_cover", SentinelAssetIndex.NextStateOnDelete(false, true, false) == "stored");`
  - `Check("empty_gid_never_stored", !SentinelVehicleAliases.IsBeingStored(""));`

  The class doesn't exist yet, so the dev-server script log shows a compile error. That is the expected failing run for Enforce. No local compiler exists, so the compile check happens in Step 5.

- [ ] **Step 2: Create `SentinelVehicleAliases.c`** with the interface above. Use `JsonFileLoader<map<string,string>>` for load and save. Load lazily on first use. Write only single-line string concatenations (multi-line `+` strings break the Enforce compile).

- [ ] **Step 3: Wire it into `SentinelAssetIndex`:**
  - **`RegisterVehicle`:** after `VehicleId(car, scope)`, set `rec.id = SentinelVehicleAliases.Pick(SentinelVehicleAliases.Lookup(SentinelVehicleAliases.GlobalIdHex(car)), rec.id)`. A registered car whose GlobalID is still zero (not loaded yet) keeps its engine ID. This is acceptable because `ResolvePending` re-checks pending records.
  - **`OnDeleted`, vehicle branch, before `NextStateOnDelete`:**
    - Compute `gid` with `GlobalIdHex` on the cast car.
    - `bool covering = SentinelVehicleAliases.IsBeingStored(gid);`
    - Pass `pendingStore || covering` to `NextStateOnDelete`.
    - If `next == "stored" && gid != ""`, call `Remember(gid, rec.id)`.
    - If `next` is `removed` or `destroyed`, call `Forget(gid)`.
  - **`OnKilled`:** a destroyed car is later deleted with `killed`, and `next` returns `""`. Call `Forget(gid)` there as well.

- [ ] **Step 4: Bump the versions and build**
  - Run: `powershell -File tools/pack-pbo.ps1`, with the same arguments as the alpha7 build.
  - Expected: `build/@Sentinel/addons/Sentinel.pbo`, and no `meta.cpp`.

- [ ] **Step 5: Dev-server check**
  1. Upload and restart. Expected: no `Can't compile` in the script log. The self-test line reports 0 failures.
  2. Repeat Task 0. Expected:
     - one `vehicle_stored` event at cover;
     - `vehicle_aliases.json` holds one entry;
     - after uncover, `assets.json` shows the **original** ID.
  3. Cover again and restart while it is covered. Uncover after the restart. Expected: the original ID again.
  4. Delete a never-covered Expansion car with COT. Expected: `vehicle_removed`, and no alias entry.
  5. Destroy the uncovered car. Expected: `vehicle_destroyed` under the original ID, and its alias entry is gone.

- [ ] **Step 6: Commit**
  `git add sentinel-mod && git commit -m "feat(sentinel-mod): covered Expansion vehicles are stored and keep their ID"`

## Live rollout (each step needs the user's yes)

1. Back up the live `@Sentinel` (to `build/backup-crazies-@Sentinel-<date>`), then upload the new PBO.
2. The user restarts The Crazies.
3. Cover a car. Within a minute, the Bases & Vehicles list shows it as stored. Uncover it, and it shows as active again under the same entry, with its earlier activity still listed.

**Known limit:** the Land Rover covered at 19:24 UTC was covered before this change. After uncovering it will still appear as a new vehicle; its old record stays `removed`.
