# Vehicle Key Holder Association Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When Expansion has no owner for a vehicle, show the player who carries a key paired to it as an **associated** player ("Associated: NAME (key holder)"), without ever marking them verified.

**Architecture:**
- **Mod.** Every 60-second asset tick, `SentinelAssetOwnership.ApplyVehicleOwner` already asks Expansion for the verified owner. It will also ask Expansion for the keys paired to that vehicle (`ExpansionCarKey.GetKeysForVehicle`). For any key carried by an online player, the mod records that player as the vehicle's key holder.
- **Mod events.** When a vehicle's key holder changes, the mod writes one `vehicle_key_holder_seen` event. It is not written every tick.
- **Dashboard ingest.** The dashboard stores that event as an ownership-evidence row with state `ASSOCIATED` and source `expansion_paired_key`.
- **API.** It adds the latest key holder to each vehicle row as `associated_player_*` fields.
- **UI.** The UI shows the key holder only when the owner is not verified.
- **What stays the same.** The asset's own `owner_status` keeps reflecting Expansion only. Evidence rows live in the database, so the association survives restarts and offline players.

**Tech Stack:** DayZ Enforce Script (server mod `Sentinel`, `#ifdef EXPANSIONMODVEHICLE`), PHP 8.1 + SQLite (Event Engine), plain JS (dashboard).

**Spec:** this session's agreed change plus `CLAUDE.md` §3 ("Distinguish VERIFIED ownership / ASSOCIATED players / UNKNOWN ownership. Do not infer ownership solely from proximity.").
- **Why it's needed:** on The Crazies, a trader-bought `Expansion_Landrover` has a paired, working key, but Expansion recorded no owner, even after a restart and a login with the key.
- **Why holding a key isn't ownership:** the key was also used by a second player, so a key holder can only ever be ASSOCIATED.

## Global Constraints

- Ownership values stay `VERIFIED`, `ASSOCIATED`, `UNKNOWN`.
- A key holder is **never** written to `owner_status`, `owner_player_id`, `owner_player_name` or `owner_source`, in the mod or in the database.
- Evidence source string: `expansion_paired_key`. Evidence type string: `key_holder`. Event type: `vehicle_key_holder_seen`.
- A key counts only if it is paired to the vehicle and its hierarchy root is a `PlayerBase` with an identity. Keys on the ground, in containers or in vehicles count for nobody.
- Damage events never create ownership evidence (existing rule in `EventStore::projectAssetEvent`, unchanged).
- Mod version `0.11.0-alpha9` in `sentinel-mod/config.cpp`, `sentinel-mod/mod.cpp` and `SentinelVersion.c`. Build with `tools/pack-pbo.ps1`. No `meta.cpp` in `@SentinelServer` (it kicks every player).
- **Deploy order:** dev server first. The Crazies only after the user approves each step: dashboard upload, then mod upload, then restart.
- Work on branch `feat/vehicle-key-holder`. The front-end lives in `dashboard-security/` (never committed): back it up there with `.bak-<date>-keyholder` copies.

## Review Focus

1. **Two players carry keys to one car at once.** The mod must not flip between them every tick, writing an event each minute. Expected: the first holder found stays until no listed holder carries a key, so at most one event per change.
2. **The owner is verified and someone else holds a key** (a key lent to a friend). Expected: the UI shows "Verified: OWNER" only, and the key holder appears nowhere as owner. The evidence row is still stored, with state VERIFIED, so it is never mistaken for ASSOCIATED.
3. **A vehicle has had several key holders over time.** Expected: the API shows the most recent `observed_at`, with the asset id as tie-break so the result is deterministic.
4. **Same asset id on two servers.** Expected: evidence never crosses `server_id`.
5. **Event ingested twice** (pull retried). Expected: exactly one evidence row (the existing `INSERT OR IGNORE` on `source_event_id`).

---

### Task 1: Dashboard ingest marks key-holder evidence ASSOCIATED, and the API returns it

**Files:**
- Modify: `dashboard/event-engine/lib/EventStore.php`
  - `projectAssetEvent`, evidence insert, about lines 130–151.
  - `listAssets` and `asset`, about lines 487–537 (pass rows through a new `withKeyHolder`).
- Test: `dashboard/event-engine/tests/KeyHolderTest.php` (new, same style as `OwnerNameTest.php`)

**Interfaces:**
- Consumes: the event shape the mod already writes. `metadata.asset{...}` plus `metadata.ownership_evidence{type, source}`; the player is in the event's `player_id` / `player_name`.
- Produces: each row from `listAssets()` and `asset()` gains three keys: `associated_player_id`, `associated_player_name` and `associated_at` (strings, or `null`).

- [ ] **Step 1: Write the failing test** `KeyHolderTest.php`. Use the `OwnerNameTest.php` helpers. Ingest through `SentinelEventIngestor` / `$store->projectAssetEvent` with events whose `metadata_json` carries an asset plus `ownership_evidence {type:'key_holder', source:'expansion_paired_key'}`. Assertions:
  - **Key holder recorded:** vehicle `vehicle:p:1`, owner UNKNOWN, holder `P1/Alice` at `T1`.
    - `associated_player_name === 'Alice'`.
    - `owner_status === 'UNKNOWN'`.
    - `owner_player_id` is null or empty.
  - **Newest holder wins:** a later event on the same vehicle with holder `P2/Bob` at `T2 > T1` gives `associated_player_name === 'Bob'`.
  - **Verified owner keeps the key holder hidden:** vehicle `vehicle:p:2` with owner VERIFIED `P9/Owner` and holder `P2/Bob`.
    - `associated_player_name` is null.
    - The evidence row has `ownership_state === 'VERIFIED'`.
  - **No evidence:** vehicle `vehicle:p:3` with no key events has `associated_player_name === null`.
  - **No leak across servers:** the same `vehicle:p:1` on `server-b` with no events has `associated_player_name === null`.
  - **Damage never counts:** a `vehicle_damaged` event with key-holder evidence adds no evidence row.
  - **Retries don't duplicate:** ingesting the first event twice leaves `SELECT COUNT(*) FROM intelligence_asset_evidence WHERE source='expansion_paired_key'` unchanged.
  - **Normal evidence is untouched:** a `vehicle_engine_started` event with the normal `vehicle_activity` evidence keeps `ownership_state === 'UNKNOWN'`.

- [ ] **Step 2: Run it and see it fail**
  Run: `php dashboard/event-engine/tests/KeyHolderTest.php`
  Expected: `FAIL: ...` naming the missing `associated_player_name` (exit 1).

- [ ] **Step 3: Implement the evidence state and `withKeyHolder(array $asset): array` in `EventStore.php`**
  - **Evidence state.** In the evidence insert, compute `ownership_state`:
    - `'ASSOCIATED'` when `($evidence['source'] ?? '') === 'expansion_paired_key'` and `$ownerStatus !== 'VERIFIED'`.
    - `$ownerStatus` otherwise.
  - **`withKeyHolder`.**
    - For VERIFIED rows, set the three keys to null.
    - Otherwise run `SELECT player_id, player_name, observed_at FROM intelligence_asset_evidence WHERE server_id=? AND asset_id=? AND source='expansion_paired_key' AND ownership_state='ASSOCIATED' ORDER BY observed_at DESC, id DESC LIMIT 1`.
  - **Where to apply it.** In `listAssets` and `asset`, after `withOwnerName`.
  - **Speed.** One query per row is fine at the 200-row cap; add a comment saying so.

- [ ] **Step 4: Run the new test and every existing test**
  Run, in a loop: `for t in dashboard/event-engine/tests/*Test.php; do php "$t" || echo "FAILED $t"; done`
  Expected: every file prints `PASS`, and no `FAILED` lines.

- [ ] **Step 5: Commit**
  `git add dashboard/event-engine/lib/EventStore.php dashboard/event-engine/tests/KeyHolderTest.php && git commit -m "feat(event-engine): record vehicle key holders as associated evidence"`

### Task 2: Mod records the key holder each tick and writes an event on change

**Files:**
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetIndex.c:3-18`. Add the record fields `string key_holder_id; string key_holder_name;`.
- Modify: `sentinel-mod/scripts/4_World/Sentinel/Assets/SentinelAssetOwnership.c`. Changes go in `ApplyVehicleOwner`, inside the existing `#ifdef EXPANSIONMODVEHICLE`.
- Modify: version strings in `sentinel-mod/config.cpp`, `sentinel-mod/mod.cpp` and `SentinelVersion.c`, to `0.11.0-alpha9`.

**Interfaces:**
- Consumes: `ExpansionCarKey.GetKeysForVehicle(Object obj, inout array<ExpansionCarKey> keys)`. It is in Expansion Vehicles 1.9.86 and only returns keys that are loaded, so offline players' keys are not included.
- Consumes: `SentinelEventStore.RecordIndexedAssetEvent(string eventType, PlayerBase actor, SentinelAssetRecord rec, vector position, string evidenceSource, string evidenceType)`.
- Produces: event `vehicle_key_holder_seen`, with `player` set to the holder and `ownership_evidence {type:"key_holder", source:"expansion_paired_key"}`. Task 1 consumes it.

- [ ] **Step 1: Add `static void ApplyKeyHolder(CarScript car, SentinelAssetRecord rec)` to `SentinelAssetOwnership` and call it at the end of `ApplyVehicleOwner`.** Rules:
  - **Collect holders.** Collect the paired keys. Keep a key only if `PlayerBase.Cast(key.GetHierarchyRootPlayer())` has a `GetIdentity()`.
  - **Keep the current holder while it lasts.** If `rec.key_holder_id` is among the holders, do nothing (Review Focus 1).
  - **Switch to a new holder.** Otherwise, if any holder exists, take the first one:
    - set `rec.key_holder_id` and `rec.key_holder_name`;
    - call `SentinelEventStore.RecordIndexedAssetEvent("vehicle_key_holder_seen", holder, rec, rec.pos, "expansion_paired_key", "key_holder")`.
  - **No holder in sight.** Leave the fields unchanged. Holders who go offline are not erased; the dashboard keeps history anyway.
  - **Wording.** Use only single-line string concatenation (memory: multi-line `+` strings break the Enforce compile).

- [ ] **Step 2: Bump the versions** to `0.11.0-alpha9` in the three files above.

- [ ] **Step 3: Build the PBO**
  Run: `powershell -File tools/pack-pbo.ps1` (same arguments as the last alpha7 build in `build/@Sentinel`).
  Expected: `build/@Sentinel/addons/Sentinel.pbo` is written and has no `meta.cpp`.

- [ ] **Step 4: Dev-server compile and behaviour check** (G-Portal DEV):
  1. Upload the PBO and restart. Expected:
     - the script log has `loading Sentinel Event Engine V1 v0.11.0-alpha9`;
     - it has no `Can't compile`;
     - it shows `asset index vehicles=` as before.
  2. Buy a vehicle from an Expansion trader while holding the key. Within 60 s, `events.json` has one `vehicle_key_holder_seen` with that player.
  3. Wait 3 more minutes. Expected: still exactly one such event (no repeat while the holder is unchanged).
  4. Drop the key on the ground, then pick it up with a second character. Expected: one new event naming the second character.

- [ ] **Step 5: Commit**
  `git add sentinel-mod && git commit -m "feat(sentinel-mod): 0.11.0-alpha9 record Expansion key holders as associated evidence"`

### Task 3: Dashboard shows the key holder

**Files:**
- Modify: `dashboard-security/beta-registration-2026-12-10/new/dashboard/assets/js/intelligence-panel.js:7-13` (`ownerLabel`)
- Modify: the `dashboard-security/.../index.html` Bases & Vehicles intro line, so it no longer says only Expansion owners are shown.
- Modify: `dashboard-security/.../app.js`. Add `vehicle_key_holder_seen:'Vehicle key holder seen'` to `EVENT_LABELS`, so the Timeline names the new event.

**Interfaces:**
- Consumes: the `associated_player_name` key from Task 1.
- Produces: `ownerLabel(asset)`. Its return values:
  - `'Verified: NAME'` or `'Verified owner'`, unchanged;
  - `'Associated: NAME (key holder)'` when not verified and `associated_player_name` is set;
  - the existing ASSOCIATED and UNKNOWN labels otherwise.

- [ ] **Step 1: Write the failing check.** In a throwaway `build/keyholder-label-test.html` (git-ignored), load `intelligence-panel.js` and assert these four cases. Open it in the browser pane.
  - `ownerLabel({owner_status:'UNKNOWN', associated_player_name:'Alice'}) === 'Associated: Alice (key holder)'`
  - `ownerLabel({owner_status:'VERIFIED', owner_player_name:'Owner', associated_player_name:'Alice'}) === 'Verified: Owner'`
  - `ownerLabel({owner_status:'UNKNOWN'}) === 'Owner unknown'`
  - `ownerLabel({owner_status:'UNKNOWN', associated_player_name:'<b>x</b>'})` returns the raw text. The callers already pass it through `esc()`; confirm the assets view (`assets-view.js:21`) does too.

  Expected first run: the first assertion fails.

- [ ] **Step 2: Implement it** in `ownerLabel`: when not VERIFIED and `String(asset?.associated_player_name || '').trim()` is set, return `'Associated: ' + name + ' (key holder)'`.
- [ ] **Step 3: Update the intro line** in `index.html`: "An owner is verified only when Expansion confirms it. A player carrying the vehicle's key is shown as associated, never as owner."
- [ ] **Step 4: Re-run the check page.** Expected: all four cases pass. Then delete `build/keyholder-label-test.html`.
- [ ] **Step 5: Back up** both files as `.bak-20261213-keyholder` next to them (not committed; this folder is never committed).

## Live rollout (each step needs the user's yes)

1. **Dashboard.**
   - Back up `EventStore.php`, `intelligence-panel.js`, `app.js` and `index.html` to `~/sentinel-backups/<date>-keyholder` on web5.
   - Upload, compare md5s, and run `php -l` with `/usr/local/php8.1/bin/php`.
   - Check that `pull-events-errors.log` stays quiet for 2 minutes.
   - Safe on its own: with no key events yet, nothing changes on screen.
2. **Mod on The Crazies.**
   - Back up the live `@Sentinel` folder first.
   - Upload the alpha9 PBO only; do not upload `meta.cpp`.
   - The user restarts the server.
3. **Validation on The Crazies.**
   - VIRUS logs in carrying the Land Rover key. Within 60 s, Bases & Vehicles shows `Expansion_Landrover — Associated: VIRUS (key holder)`, and the badge still reads UNKNOWN.
   - The Timeline shows "Vehicle key holder seen".
