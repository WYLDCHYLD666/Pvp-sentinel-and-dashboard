# Sentinel — Base / Vehicle / Raid Intelligence Audit

Date: 6 December 2026. Audit only: no code changed, nothing deployed, nothing committed.
- Revision 2: adds `G:\Dev stable`, live API checks and the mod list.
- Revision 3: adds the live-site snapshot `Downloads\sentineladmin.co.uk.zip` (6 Dec 14:13) and `sentinel-private.zip`. See §0a, which supersedes earlier "unknown — source not available" entries.

## 0a. Revision 3 — what the current site source shows

**Dashboard-side base/vehicle intelligence exists, but its data path is broken. It has never shown real data.**

| Component | File (live snapshot) | Status |
|---|---|---|
| Asset tables (`intelligence_assets`, `_evidence`, `_activity`, `intelligence_vehicle_positions`, `intelligence_base_raids`) | `dashboard/event-engine/migrations/002_base_vehicle_intelligence.sql` (+ a second, overlapping `002_intelligence_assets.sql`) | IMPLEMENTED, auto-applied by `SentinelEventStoreDb` |
| Projection of `metadata.asset` events into those tables | `dashboard/event-engine/lib/EventStore.php::projectAssetEvent()` (9 Oct) | IMPLEMENTED, **never called** |
| Ingestor that calls the projection | `dashboard/event-engine/dashboard-event-engine/lib/EventIngestor.php` | **Unpacked into the wrong folder.** The package (`sentinel-base-vehicle-intelligence-v0.1.0.zip`, 2 Oct) was extracted with its `dashboard-event-engine/` prefix intact. |
| Ingestor actually used by cron | `dashboard/api/pull-events.php` → `dashboard/event-engine/lib/EventIngestor.php` (18 Sep) | Inserts events only; **no asset projection** |
| Second puller | `dashboard-bridge/pull_events.php` → `/dashboard-event-engine/lib/EventIngestor.php` at the site root | **Path does not exist**, so this puller cannot run |
| Intelligence API | `dashboard/event-engine/api/intelligence.php` (`list`/`detail`/`activity`, `events.read`) | IMPLEMENTED, auth correct (403 logged out) |
| Map layer | `dashboard/assets/js/intelligence-tactical-layer.js` | IMPLEMENTED. Uses its **own linear coordinate conversion** (`x / 15360`) instead of the World Engine, which breaks the "no duplicate coordinate systems" rule. |
| Map side panel "Asset Intelligence" | `dashboard/assets/js/intelligence-panel.js` | IMPLEMENTED. **Field-name bug:** reads `last_x`/`last_z`, but the API returns `x`/`z`, so it always shows "Position unavailable". |
| Base / Vehicle / Raid Intelligence pages | — | NOT IMPLEMENTED (no views in `index.html`) |
| Raid grouping | `intelligence_base_raids` table only | NOT IMPLEMENTED (no writer) |
| Vehicle position history | `intelligence_vehicle_positions` table only | NOT IMPLEMENTED (no writer) |
| "Last activity" | `projectAssetEvent` sets `last_activity_at = now` on **every** event, including `*_observed` | **Defect:** a player walking past counts as activity, which falsifies last-used and any abandonment logic |

**Effect:** the asset tables stay empty even though asset events did reach the database.
- The events DB already holds base/vehicle events for server `default` (sessions of 5 Dec 2026). A raw-file scan without SQLite found about 580 `metadata.asset` payloads; the type-string counts (1,238 base, 62 vehicle) include index copies, so the exact number is unconfirmed.
- The cron ingestor never projects them. That is the break.
- Today's session (6 Dec, 13:04–13:25 UTC) emitted no asset events. That only reflects today's short session; it is not a second break.
- The fix is in the upload package `Documents\Sentinel-Upload-2026-12-06\STEP-5-asset-intelligence-fix`. It projects on ingest, adds a backfill of stored events, only moves `last_activity_at` on real activity, and fixes the panel's field names. It has not been uploaded or run yet.

**Auth and servers.** `dashboard-auth` is live (`/home/www/sentineladmin.co.uk/dashboard-auth`, session cookie, CSRF on login, roles owner/admin/operator/viewer; permissions `events.read`, `server.manage`, `members.manage`).
- **Membership gap:** it has exactly **one membership: owner on `default`**. The dashboard has three servers (`default`, `srv-1786651891729`, `srv-1792845814958`), so the Event Engine APIs already deny the other two.
- **Database location:** both SQLite databases live under the web root in `dashboard-auth/.private/data/`, protected only by `.htaccess`.

**Write endpoints.** None of the 27 `dashboard/api/*.php` files checks login. That includes the write endpoints: zones, schedule, server connection, invites, maps, world generator. The lockdown package (`dashboard-security/lockdown-2026-12-06/`, revision 2) addresses this.

**Tests present.** None were run: there is no PHP or Node on this PC.
- PHP: `event-engine/tests/EventIngestorTest.php`, `CombatAnalyticsTest.php`; `dashboard-auth/tests/AuthStoreTest.php`; `dashboard-bridge/tests/EventSourcePullerTest.php`.
- JS: `dashboard/tests/analytics-client.test.js`, `heatmap-layer.test.js`.
- **No test covers asset projection or the intelligence API.**

**Hosting.** Web PHP 8.1.33 `cgi-fcgi` with `pdo_sqlite` (from `hosting-php-capability-probe.php`); cron PHP documented as 7.3.

## 0. Urgent security findings (live site, checked logged-out, status codes / field names only)

| URL (under `https://sentineladmin.co.uk/dashboard/`) | Result | Exposure |
|---|---|---|
| `config/agent-sync.ini` | **200** | A real 64-character agent bearer token (not the placeholder). It authenticates `api/agent-zones.php`. |
| `api/server-connection.php` | **200** | FTP host, port, username, remote path, pairing key, game IP/ports, sync health. The password is not returned (`hasPassword:true`). |
| `data/servers/default/players.json` | **200** | Live player names, Steam IDs, positions, health. |
| `data/servers/default/events.json`, `zones.json`, `status.json`, `build_info.json`, `config/zones.json` | **200** | Player IDs, zone activity, zone design. |
| `api/tactical.php`, `api/snapshot.php`, `api/map-data.php`, `api/zones.php`, `api/team-invitations.php` | **200** | Same telemetry through the APIs. No login check. |
| `event-engine/README.md`, `event-engine/migrations/001_events.sql` | 200 | Internal docs and schema. |
| `event-engine/api/events.php` | 403 | Correct: fails closed. |
| `api/storage/`, `api/storage/.connection.key` | 403 | Correct. |

The 12 Sep dashboard source (below) confirms the cause. No file in `api/` calls `session_start`, checks `$_SESSION`, or calls any authorisation function. `serverId` comes from the browser's `localStorage` and is only character-sanitised.

**Recommended immediate actions (each needs your approval; nothing has been done):**
1. Rotate the agent token in `config/agent-sync.ini` and on the agent host.
2. Deny web access to `dashboard/config/` and `dashboard/data/` (e.g. `.htaccess` `Require all denied`).
3. Put the existing `dashboard-auth` check in front of every `api/*.php` (the Event Engine already does this).
4. Consider rotating the FTP password and pairing key. The username and host are public, and it is unknown whether `server-connection.php` POST is also unauthenticated. I did not test any write request.

No base or vehicle telemetry should be emitted until (2) and (3) are done.

## 1. Sources inspected

| Source | Location | State |
|---|---|---|
| Git repo | `Documents/GitHub/Pvp-sentinel-and-dashboard` | `main` @ `9e2d7d4` (18 Sep 2026) = `origin/main`. All 10 branches and PRs #1/#2/#4/#6 checked: none has newer mod, dashboard or Event Engine code. |
| Newest mod source | `Downloads/Sentinel-UI-Bridge-v0.10.1/Sentinel-UI-Bridge-v0.10.1/` (also zipped in `G:\Dev stable`) | **not in Git** |
| Built PBOs | `Desktop/@Sentinel`, `Downloads/.../SERVERMOD-FIX/@SentinelServer` | v0.10.1-alpha1, include the asset code |
| Build archive | `G:\Dev stable` | ~100 historical mod/dashboard builds, server RPTs (14–31 Aug), Expansion scripts source |
| Newest dashboard source | `G:\Dev stable\sentineladmin.co.uk (1).zip` (full-site backup, files to **12 Sep**) | **Predates** Event Engine V1, Combat Analytics and `dashboard-auth`. The current live source is still not on this PC. |
| Event puller | `G:\Dev stable\sentinel-event-puller-v0.1.0.zip` (28 Sep) | CLI only; reads the encrypted connection record and `dashboard-auth/.private/web-env.php` |
| Live telemetry | `.../data/servers/default/*.json` | See §0 |

Versions:
- Git `sentinel-mod` `0.9.3-alpha7`; Git `sentinel-ui` `0.3.0-purge-scheduler-alpha19`.
- Live server: Sentinel `0.10.1-alpha1` (`v0.10.1-alpha1-sentinelui-bridge`), SentinelUI `0.4.2-sentinel-ui`. Live `build_info.json` session started `2026-12-06T13:04:49Z`.
- Dashboard: no version string available for the live build. The 12 Sep backup corresponds to "Dev14.2p + file bridge".

## 2. Feature status

Legend: CT = complete and tested, IU = implemented but untested, PI = partially implemented, NI = not implemented, UK = unknown, source not available.

| Feature | Status | Evidence |
|---|---|---|
| Base discovery | PI | `Events/SentinelAssetObserver.c` scans `BaseBuildingBase` within 250 m of online players every 60 s. Tents, barrels, crates and Expansion safes are not included. |
| Persistent base IDs | PI (defective) | `Events/SentinelAssetRegistry.c`: position-matched (100 m), stored in `asset_registry.json`. See §5. |
| Base ownership / associated players | NI | Always `UNKNOWN`. `RecordAssetOwnerVerified` is never called. No ASSOCIATED tier. |
| Construction tracking | NI | No build/dismantle hooks. |
| Base activity / last used | NI | `last_seen_at` = "a player was within 250 m". |
| Storage tracking | NI | — |
| Abandonment detection | NI | Thresholds are defined in `SentinelAssetIntelligenceSettings.c` and unused. |
| Base damage | IU | `Bases/SentinelBaseBuildingBase.c` `EEHitBy` → `base_damage`. Attacker usually blank. |
| Gate/wall destruction | NI | — |
| Raid grouping / history | NI | `raid_inactivity_seconds` unused. |
| Vehicle discovery | PI | `CarScript` within 250 m of a player. |
| Persistent vehicle IDs | PI (defective) | Position match within 80 m. Expansion's persistent vehicle ID is available but unused (§3). |
| Vehicle ownership | NI | Always `UNKNOWN`. Expansion owner UID is available but unused (§3). |
| Last driver / last used | PI | `OnEngineStart/Stop` with `CrewMember(0)`. |
| Movement history | NI | — |
| Vehicle damage | IU | `CarScript.EEHitBy` → `vehicle_damaged`, every hit. |
| Vehicle destruction / condition | NI | — |
| Vehicle-to-base association | NI | — |
| SQLite persistence (events) | IU (rev 3) | Live `sentinel-events.sqlite` (updated 6 Dec 14:13), ingested via `api/pull-events.php`. `UNIQUE(server_id, source_event_id)` confirmed. Tests exist but were not run here. |
| Event Engine integration (assets) | PI — broken (rev 3) | The mod writes `metadata.asset`; the dashboard has the tables and projection, but the active ingestor never calls the projection (§0a). The live session also has 0 asset events. |
| Base/vehicle APIs | IU (rev 3) | `event-engine/api/intelligence.php` exists and is auth-protected; returns nothing because the asset tables are never filled (§0a). |
| **Live Map vehicle layer** | **PI — UI only, no data** | `api/tactical.php` reads `vehicles.json`/`snapshot.json`, and `tactical-view.js` `updateVehicles()` draws them. **No mod version writes either file** (`SentinelConstants.c`), and live `vehicles.json` is 404. The layer has never had real data. |
| Live Map base/vehicle intelligence layer | PI (rev 3) | `intelligence-tactical-layer.js` + `intelligence-panel.js`. No data (§0a), own coordinate conversion, panel field-name bug. |
| Base / Vehicle / Raid Intelligence pages | NI (confirmed rev 3) | No such views in the live `index.html`. Only the Live Map side panel exists. |
| Auth / server isolation | **Failing** | See §0. Only `event-engine/api/events.php` enforces it. |

Nothing in scope is COMPLETE AND TESTED.

## 3. Data reliability and ownership sources

Installed mods per the server RPT of 31 Aug 2026 (re-confirm against the current launch line). Ownership-relevant mods: DayZ-Expansion (Bundle, Licensed, Core: territories, groups, garage, market, code locks, vehicles), BaseBuildingPlus, Code_Lock, TraderPlus (CarLock, Garage, SafeZone), Underground_Bases, Arma_2_Helicopters_Remastered, ArmA2_Trucks, MBM_ApocalypseTruck, The_Crazies_Mod_Pack (`DestructableWalls`), FoXyNoFlyZone, COT.

Verified from `G:\Dev stable\DayZ-Expansion-Scripts-experimental.zip` (30 Aug snapshot; confirm the live version matches):

| Need | Source | Classification |
|---|---|---|
| Base ownership | `ExpansionTerritory.GetOwnerID()`, `GetTerritoryMemberIDs()`, `GetTerritoryID()`, `GetPosition()`, `GetTerritoryLevel()` (`BaseBuilding/.../Territory/ExpansionTerritory.c`) | **VERIFIED** owner + members, with an authoritative territory boundary |
| Base identity | `ExpansionTerritory.GetTerritoryID()`; vanilla `EntityAI.GetPersistentID` for each object | Stable across restarts (to be confirmed live) |
| Vehicle ownership | `CarScript.Expansion_GetOwnerUID()` / `Expansion_GetOwnerName()`. This is set when a key is paired (`ExpansionCarKey.c`, `ExpansionKeyChainBase.c`). | **VERIFIED** when a key is paired; otherwise empty → UNKNOWN |
| Vehicle identity | `CarScript.GetPersistentIDA..D()` / `GetVehiclePersistentIDString()` (Expansion Vehicles) | Stable, persistent |
| Vehicle lock state | `CarScript.IsLocked()` | Evidence |
| Garage storage | `ExpansionGarageData.m_OwnerUID`; `ExpansionGarageVehicle` placeholder | A vehicle stored in a garage leaves the world. It must be marked `stored`, **not** destroyed. |
| TraderPlus CarLock / Garage, Code_Lock, BBP | PBOs not available here | Needs their scripts or a server-side check. TraderPlus Garage also removes vehicles from the world (same false-destruction risk). |

- Discovery of existing assets: an `EEInit` hook would register every persisted object as storage loads, with no world scan needed.
- Missing telemetry vs destruction: only `EEKilled` means destroyed. `EEDelete` without a kill can be garage storage, cleanup or admin deletion, and must be recorded as `removed`/`stored`.

## 4. Vehicle coverage

| Class | Base class (verified) | Covered by current hooks? |
|---|---|---|
| Vanilla cars, V3S | `CarScript` | Yes |
| Expansion Merlin, MH6, UH1H, Gyrocopter | `ExpansionHelicopterScript : CarScript` | Yes (hooks fire; helicopter-specific state not read) |
| Expansion Utility boat, Zodiac, LHD, Vodnik | `ExpansionBoatScript : CarScript` | Yes |
| Expansion Bus, Tractor | `CarScript` | Yes |
| Expansion `ExpansionVehicleBase` family (newer non-CarScript helis/planes/boats) | not `CarScript` | **No.** None of the installed classes found use it, but any that do are missed. |
| Expansion An-2, C-130J | no script class found | Unknown (may be static/config-only) |
| Vanilla 1.28 `BoatScript` | not `CarScript` | No |
| Arma 2 Helicopters Remastered (AH-64D, CH-47, Mi-24, UH-60M, etc.) | not verified | Unknown. Needs the mod's `Scripts.pbo`. |
| ArmA2 Trucks, MBM Apocalypse Truck | not verified (almost certainly `CarScript`) | Probably |

## 5. Known bugs in the v0.10.1 asset code

1. **ID explosion.** `SentinelAssetRegistry.Resolve` creates a new entry whenever `matchCount != 1`. Overlapping same-class vehicles (80 m) or neighbouring bases (100 m) grow the registry on every scan and every hit.
2. **Silent merging.** A different vehicle of the same class parked in the same spot inherits the old ID.
3. **Unstable base centre.** The first object returned is used as the centre, not a centroid.
4. **Attacker usually missing.** `PlayerBase.Cast(source)` in `EEHitBy` gives null for weapon/explosive sources. Needs `GetHierarchyRootPlayer()`.
5. **I/O per hit.** Every hit rewrites all of `events.json` and `asset_registry.json` on the main thread.
6. **Event eviction.** Unthrottled damage events can push kills out of the 1,000-event ring before sync.
7. **Non-atomic `events.json` write.**
8. **Inconsistent ID schemes.** `RecordAssetOwnerVerified` uses session runtime IDs while the rest use registry IDs.
9. **Linear scan cost.** O(players × objects × registry) every minute.
10. **Dashboard/mod mismatch.** The dashboard expects `vehicles.json`, which the mod never writes.

## 6. Tests

- Repo: none. Event Engine: `tests/EventIngestorTest.php` per README, not on this PC. Mod: no harness; the bundle README says v0.10.1 was not compiled or tested.
- **Nothing could be executed here** (no PHP, no DayZ tools).
- Live evidence: today's session (6 events, 13:04–13:25 UTC) has no asset events.

## 7. Recommended order

**P0, security and source control (small, separate, needs your approval):**
- a. The four items in §0.
- b. Commit the v0.10.1 Sentinel/SentinelUI source to a Git branch.
- c. Download the *current* `/dashboard/` (including `event-engine/` and `dashboard-auth/`, excluding `data/`, `config/*.ini` and `.private/`) and commit it.

**Block 0.5, "Reconnect the asset pipeline" (dashboard only, small; added in revision 3):**
1. Make the ingestor used by `api/pull-events.php` call `projectAssetEvent()` after a successful insert. Bring `lib/EventIngestor.php` in line with the packaged version. Then delete the stray `event-engine/dashboard-event-engine/` copy, and either fix or retire `dashboard-bridge/pull_events.php`.
2. Merge the two `002_*` migrations into one.
3. Only set `last_activity_at` for real activity events, never for `*_observed`.
4. Fix `intelligence-panel.js` to read `x`/`z`. Route `intelligence-tactical-layer.js` through the World Engine coordinate functions.
5. Add a PHP test: ingest a fixture `events.json` with `vehicle_observed` + `base_damage`. Assert the asset rows, the activity rows, idempotent re-ingest, server isolation, and that UNKNOWN ownership is never upgraded without `VERIFIED` input.

Do this after the lockdown. Without Block 1 it only proves the pipe works with fixture data. Live data still depends on the mod fixes.

**Block 1, "Asset Identity & Capture V1" (mod only, behind a config flag, default off):**
1. Identity: Expansion `GetVehiclePersistentIDString()` for vehicles. Vanilla `GetPersistentID` for base objects, with `ExpansionTerritory.GetTerritoryID()` as the base key where a territory exists. Fall back to the registry only when no ID exists, labelled via `identity_scope`.
2. `EEInit`/`EEDelete`/`EEKilled` on `CarScript` and `BaseBuildingBase` → an incremental in-memory index, with no player-radius scan. Destroyed, removed and stored are kept distinct.
3. Attacker via `GetHierarchyRootPlayer()`; `null` when unknown.
4. Damage aggregated to one event per asset per 30 s.
5. A batched `assets.json` (60 s, temp-file swap), written in the shape `api/tactical.php` already reads (`vehicles` key), so the existing map layer gets real data without a UI rewrite.
6. Ownership in this block: territory owner/members → VERIFIED (`expansion_territory`); vehicle `Expansion_GetOwnerUID` → VERIFIED (`expansion_vehicle_key`); otherwise UNKNOWN. ASSOCIATED (action hooks) comes in Block 2.

Later blocks: 2 = activity/ASSOCIATED evidence; 3 = raids; 4 = ingestion + authenticated APIs; 5 = dashboard pages.

## 8. Live-server validation procedure (dev server only)

1. Back up `$profile:Sentinel/`, the current PBOs and the launch line.
2. Deploy to **The Sentinel Development Environment** only.
3. Script log: `loading ... <build>`, asset index count line, no `Can't compile`.
4. Spawn 2 identical vanilla cars 10 m apart, 1 Expansion MH6, 1 Zodiac, 1 Arma 2 heli. Build an Expansion territory flag + 6 walls, a BBP wall set and a lone tent.
5. Download `events.json` + `assets.json`. Expect distinct IDs for the twin cars, the MH6 and Zodiac present (Arma 2 heli result recorded), territory base with owner VERIFIED, and no base from the tent.
6. Pair a key to one car. Expect owner VERIFIED with source `expansion_vehicle_key`. The other car stays UNKNOWN.
7. Drive 2 km and park. Same ID, plus engine start/stop events with the driver.
8. Restart twice. IDs unchanged, no growth in the asset count.
9. Shoot a wall, then hit it with melee. Attacker ID present, events aggregated.
10. Destroy a gate and a car → `destroyed`. Garage a car (Expansion and TraderPlus) → `stored`. Admin-delete → `removed`.
11. Regression: zone HUD, map overlays, 3-strike kick, Purge countdown/siren.
12. Record server FPS/script time before and after, with the asset count.
13. Logged-out: `players.json`, `config/agent-sync.ini`, `api/tactical.php`, `api/server-connection.php` all return 401/403.

## 9. Still needed from you

- The **current** live dashboard folder (the 12 Sep backup is too old), incl. `event-engine/` and `dashboard-auth/`.
- The current server launch line (the RPT mod list is from 31 Aug).
- The Arma 2 Helicopters Remastered, TraderPlus and BaseBuildingPlus script PBOs, or confirmation they are unchanged on Workshop.
- A current script log + RPT from a v0.10.1 session.
- Which server `default` is.
