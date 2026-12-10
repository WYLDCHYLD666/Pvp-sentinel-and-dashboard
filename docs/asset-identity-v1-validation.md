# Block 1 (asset identity v1): dev-server verification script

Branch `feature/asset-identity-v1`, mod `0.11.0-alpha4`. Nothing in this branch has
been compiled or run yet. This script is that first run. Work through it in order,
fill in the **Result** boxes, and stop at the first FAIL in Parts A–C.

**Rules for this run**
- Use **The Sentinel Development Environment** only. Do not touch production, and do not
  upload anything to `sentineladmin.co.uk` except into the private test folder in Part D.
- Do not paste passwords, tokens or `sentinel-agent.ini` contents into results.
- Every result is a log line, a file excerpt or a count. "Looked fine" does not count.

---

## Part A — Build and back up (about 15 min)

| # | Step | Expected | Result |
|---|------|----------|--------|
| A1 | On the dev server, copy `$profile:Sentinel/` (the whole folder), the current `@Sentinel` PBO and the launch line somewhere safe. | Backup exists with today's date. | |
| A2 | Build the PBO from `sentinel-mod/` (prefix `Sentinel`, from `$PBOPREFIX$`). **Do not** include `sentinel-mod/optional/`. | One PBO built. | |
| A3 | Stop the server (a running server locks the PBO: FTP error 451). Upload it to the dev server only as `/@SentinelServer/Addons/SentinelServer.pbo`, the file the server loads. `/@Sentinel` is not loaded. | | |
| A4 | Edit `$profile:Sentinel/asset_intelligence.json`. Leave the flag **off** for now: `"asset_capture_v1_enabled": false`, `"self_test_on_start": true`. If the new keys are missing, start the server once and they will be written with their defaults. | File has all 5 new keys. | |

## Part B — Flag off: nothing has changed (about 10 min)

| # | Step | Expected | Result |
|---|------|----------|--------|
| B1 | Start the server. Search the script log for `Can't compile`. | No match. **If there is a match, stop and send me the lines around it.** | |
| B2 | Search for `loading`. | `... v0.11.0-alpha4-asset-identity` | |
| B3 | Search for `SELFTEST`. | One `PASS` line per case (22 cases, from `harness` to `killed_then_delete_no_change`), then `SELFTEST DONE failures=0`. Copy any `FAIL` line exactly. | |
| B4 | Search for `asset capture v1`. | **No match** (the flag is off, so the old observer runs). | |
| B5 | Join the server. Enter a PvP zone, leave it, and check that events and the live map still update on the dashboard. | Same as before the update. | |

## Part C — Flag on (about 1.5–2 h)

Set `"asset_capture_v1_enabled": true` and restart.

**C1. Startup**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C1.1 | Script log, `asset capture v1 enabled`. | `... (lifecycle index, tick 60000 ms)` | |
| C1.2 | Wait 3 minutes. Search for `asset index vehicles=`. | One line with your real counts, which then **stops repeating** while nothing changes in-game. Write the numbers down: they are your baseline. | |
| C1.3 | Download `$profile:Sentinel/assets.json` in the first 2 minutes, then again after 3 minutes. | First copy has `"complete": false`; the later copy has `"complete": true`. | |
| C1.4 | Check that the file is valid JSON (paste it into any JSON validator, or run `php -r 'var_dump(json_decode(file_get_contents("assets.json"),true)!==null);'` on the web host). | `bool(true)` | |
| C1.5 | Search `assets.json` for `"id": ""` and for `0-0-0-0`. | No matches (no blank or all-zero IDs). | |

**C2. Identity**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C2.1 | Spawn 2 identical vanilla cars 10 m apart. After 2 minutes, read `assets.json`. | 2 rows, both `vehicle:p:…`, with **different** IDs. | |
| C2.2 | Spawn 1 Expansion MH6, 1 Zodiac and 1 Arma 2 heli. | Write down which ones appear. (Only `CarScript`-based vehicles are indexed. Anything missing is a coverage gap to note, not a failure.) | |
| C2.3 | Drive one car about 2 km and park it. | Same ID, new position. `events.json` has `vehicle_engine_started` / `vehicle_engine_stopped` carrying the driver's name and ID. | |
| C2.4 | Build an Expansion territory flag with 6 walls, a separate BBP wall set, and a lone tent. | Territory base `base:territory:<n>`. BBP set `base:anchor:…`. The tent does **not** appear as a base. | |

**C3. Ownership**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C3.1 | Read the territory base in `assets.json`. | `owner_status` `VERIFIED`, `owner_source` `expansion_territory`, `territory_member_ids` lists the members. | |
| C3.2 | Pair a key to one of the twin cars. Wait 1 minute. | That car is `VERIFIED` / `expansion_vehicle_key`. The other twin stays `UNKNOWN`. One `vehicle_owner_verified` event. | |
| C3.3 | Search the script log for `DEPRECATED`. | No new entries caused by Sentinel. | |
| C3.4 | Confirm the BBP base and the tent area have no owner. | Both `UNKNOWN`. Ownership never comes from proximity. | |

**C4. Restarts (the most important check)**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C4.1 | Note the `asset index` counts. Restart the server normally. | | |
| C4.2 | After the restart, search `events.json` for `vehicle_removed`, `base_removed` and `base_superseded`. | **None** caused by the restart. | |
| C4.3 | Wait 3 minutes and compare the counts and the IDs of the twin cars and both bases. | Same counts, same IDs. | |
| C4.4 | Restart a second time and repeat C4.2–C4.3. | Same again. | |

**C5. Damage and raids**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C5.1 | With player A, shoot a wall of the BBP base about 10 times over 20 s, then hit it with melee. | Within about 30 s, **one** `base_damage` event: player = A's ID; `metadata.damage.hits` ≈ shots + hits; `ammo` lists both sources. | |
| C5.2 | Keep shooting for another 40 s. | At most 1 `base_damage` per 30 s for that base. | |
| C5.3 | Damage a car with a grenade or another explosive. | One `vehicle_damaged`. Attacker blank or filled in, but **never** a guessed player. | |
| C5.4 | Check that `events.json` still has recent kills and zone events (damage must not push them out). | Yes. | |

**C6. Leaving the world**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C6.1 | Destroy a car. | `vehicle_destroyed`. It is in `departed` as `destroyed` once the wreck is deleted. | |
| C6.2 | Destroy one wall. | `base_object_destroyed`; the base itself stays `active`. | |
| C6.3 | Admin-delete a car. | `vehicle_removed`, and `departed` with `removed`. A `departed` entry is in the next snapshot only (within 60 s); after that only the event remains. | |
| C6.4 | Store a car in the Expansion garage. | **Expected for now: `removed`.** The garage hook is held back (see `sentinel-mod/optional/expansion-garage/README.md`). Write down what you see. | TraderPlus garage instead (Expansion parking meter would not accept parts), dev server 2026-12-08, `VehicleMustHaveLock` set to 0 for the test: `vehicle_removed` at the parking spot. |
| C6.5 | Take it back out of the garage. | Write down whether it comes back with the **same** ID. This decides whether the garage hook is worth enabling. | TraderPlus: **new ID**. One OffroadHatchback stored (`vehicle:p:-501137238…`, 19:13:10), taken out and stored again (`vehicle:p:-1355986299…`, 19:14:34). The garage deletes the car and builds a new one, so linking needs a TraderPlus-specific hook. |
| C6.6 | Dismantle the whole BBP base. | One `base_removed`, plus a `departed` entry. | |

**C7. Regression and performance**

| # | Step | Expected | Result |
|---|------|----------|--------|
| C7.1 | Zone HUD cards, in-game zone overlays, 3-strike kick, Purge countdown and siren. | All work as before. | PARTIAL 2026-12-09, dev, flag on (screen recording 17:33, 96 s): zone HUD card (TRADER, "Trader green mount") shown throughout; PURGE ACTIVE / BASE RAIDING ENABLED banner appears ~0:04 and clears by ~0:12; siren played and stopped with the banner (owner). Recording 17:51 (44 s, after the scheduler default profile was changed from `weekend_purge` to `weekday` at 17:49): Purge off; HUD card switches SAFE ZONE → PVP NWAF → SAFE ZONE at the NWAF boundary. Recording 17:55 (49 s): in-game map shows the PvP zone overlay (red hatched area with red border) at the NWAF boundary where the HUD switches. 3-strike kick: a second player punched the owner three times in a safe zone and was kicked on the third (owner report, 2026-12-09). PASS. |
| C7.2 | Server FPS and script time with the flag off (from Part B) and on, plus the asset counts. | Within 5% of each other. | NOT MEASURED 2026-12-09 (owner decision). COT on this server has no server-FPS view and Sentinel logs no scan/snapshot timing. Indirect evidence only: client FPS steady at ~55–60 avg across four dev recordings with the flag on (163 assets); no visible hitching. Follow-up: watch server performance on first production run, or add a snapshot timing print to the RPT. |

---

## Part D — Dashboard code on the web host (about 20 min, nothing goes live)

Upload the branch's `dashboard/event-engine/` to a **private test folder outside the web
root**, for example `~/block1-test/event-engine/`. Do **not** overwrite
`/home/www/sentineladmin.co.uk/dashboard/`. Then, in web SSH:

```
cd ~/block1-test/event-engine
php -v
php -l lib/EventStore.php && php -l lib/AssetSnapshotIngestor.php && php -l tools/retire-legacy-assets.php
php tests/AssetSnapshotTest.php
php tests/AssetProjectionTest.php
php tests/EventIngestorTest.php
php tests/CombatAnalyticsTest.php
```

| # | Expected | Result |
|---|----------|--------|
| D1 | All 3 files: `No syntax errors detected`. | PASS, web5 PHP 8.1.33, 2026-12-09. |
| D2 | `PASS: AssetSnapshotTest` | PASS after fix. First run failed "older snapshot does not restore owner": PDO binds `:sticky_owner` as text and `'1' = 1` is false in SQLite; fixed with `CAST(:sticky_owner AS INTEGER)` in `EventStore::upsertAsset`. |
| D3 | `AssetProjectionTest` and `EventIngestorTest` pass. | PASS after the same fix (first run: AssetProjectionTest failed "later UNKNOWN observation keeps VERIFIED owner"). EventIngestorTest passed both runs. |
| D4 | `CombatAnalyticsTest` fails only on "weapon aggregate". That is a known, pre-existing test bug. | As expected: only `FAIL: weapon aggregate`. |

Ingest a real dev-server snapshot into a **copy** of the database. Put the `assets.json`
from C1.3 into `~/block1-test/` and use the dev server's ID from the dashboard server switcher:

```
cp /path/to/sentinel-events.sqlite ~/block1-test/copy.sqlite
php -r 'require "lib/AssetSnapshotIngestor.php"; $s=new SentinelEventStoreDb($argv[1], "migrations/001_events.sql"); var_dump((new SentinelAssetSnapshotIngestor($s))->ingestFile($argv[2], $argv[3]));' ~/block1-test/copy.sqlite <dev-server-id> ~/block1-test/assets.json
php tools/retire-legacy-assets.php ~/block1-test/copy.sqlite --dry-run
```

| # | Expected | Result |
|---|----------|--------|
| D5 | `assets` equals the C1.2 count; `ignored_legacy` 0. | PASS 2026-12-09. Dev `assets.json` (complete, generated 15:12:42Z) ingested into a copy as `dev-block1`: `assets` 163, `departed` 0, `ignored_legacy` 0; copy then holds vehicle.UNKNOWN 161, base.UNKNOWN 1, base.VERIFIED 1. Web5 SQLite has no `VACUUM INTO`, so the copy was made with `cp`. |
| D6 | The dry run reports about 571 legacy rows on `default`, and the live database is unchanged. | PASS. `legacy_rows` 571 (default.base 551, default.vehicle 20). Live `sentinel-events.sqlite` 2,686,976 bytes, mtime 15:20:07 before and after. |
| D7 | `rm -rf ~/block1-test` when you are done; it holds a database copy. | Done 2026-12-09 (`~/www/block1-test` removed by owner). |

## Part E — Logged-out checks (2 min)

From a private browser window, open each of these. Every one should return 401 or 403:
`players.json`, `config/agent-sync.ini`, `api/tactical.php`, `api/server-connection.php`.

**Result 2026-12-09 (PASS), logged-out `curl`, no cookies, status codes only:**
`/dashboard/` 302 to `login.php`; `config/agent-sync.ini`, `api/tactical.php`, `api/server-connection.php`,
`api/pull-events.php` and all four `event-engine/api/*.php` 403; `dashboard-auth/.private/data/sentinel-events.sqlite`
and `.private/event-source/default/{assets,events}.json` 403; `dashboard/data/players.json` 403.
`/dashboard/players.json` is 404 (not served at that path), as are `/players.json` and `/dashboard/status.json`.
No base, vehicle or player position data is reachable without a login.

---

## Pass criteria and what happens next

Block 1 passes when:
- B1 and B3 are clean;
- C2.1 gives distinct IDs;
- C4 shows no removals and unchanged counts across 2 restarts;
- C5.1 and C5.2 show the attacker and the aggregation;
- C6.1–C6.3 show the right states;
- C7 shows no regression;
- Part D passes.

Send me the filled-in tables, plus any `FAIL` or `Can't compile` lines. I fix what fails
on the branch. Production rollout is a separate step that needs your approval, in this order:

1. Mod with the flag **off**.
2. Dashboard files.
3. `retire-legacy-assets.php --dry-run`, then the real run.
4. Turn the flag **on**.

The dashboard must not go live before the flag is on. It ignores the old IDs, so base and
vehicle records would stop updating.

**Rollback:**
- Mod: put back the A1 PBO and the `Sentinel/` profile folder, or just set
  `asset_capture_v1_enabled` to `false` and restart.
- Dashboard: Part D changes nothing live.
