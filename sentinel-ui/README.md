# SentinelUI v0.3.0 Purge scheduler alpha 9 - Enforce Script compile fix

All C-style ternary expressions introduced with the extended zone cards have been replaced with explicit Enforce Script conditionals so the server can compile the mod during startup.

Trader, Admin, Event, Radiation, and Raid transitions retain their zone type instead of falling back to Safe. Their HUD cards use the supplied transparent `_ca.paa` assets and the matching dashboard palette.

The purge siren uses a validated 44.1 kHz, mono, 16-bit PCM WAV with DayZ's non-spatial sound configuration. Runtime logging now verifies both the sound set and sound shader before requesting playback.

This build preserves the confirmed-working v0.2.8 hatched Expansion-map zones and adds the first read-only Rule Scheduler bridge for Purge presentation.

Alpha 4 replaces the WAV that DayZ failed to start with a validated 18-second mono Ogg Vorbis file. It also mirrors the dashboard's exact type palette for PvP, safe, trader, event, radiation, admin, raid, and custom zones instead of showing every non-PvP/non-safe zone as yellow.

## Behaviour

- The server-side part of SentinelUI polls `https://sentineladmin.co.uk/dashboard/api/schedule.php` every 10 seconds.
- A schedule profile is treated as Purge only when its `pvp_mode` is exactly `WHOLE_MAP_KOS`.
- The server calculates the dashboard's timezone-qualified `next_transition.at` against UTC.
- At ten seconds before a Purge start, all connected clients receive authoritative `10` through `1` countdown events.
- At the transition, clients receive one Purge-start event, display a centre-screen warning, play the bundled 18-second original siren, and change the lower HUD card to `PURGE / WHOLE MAP PVP`.
- At the Purge end, the normal SAFE/PVP zone card is restored.
- Players joining while Purge is already active receive a silent state sync, so the siren is not replayed on every login.
- If the dashboard endpoint is temporarily unavailable, SentinelUI keeps its last accepted state and throttles failure messages in the server RPT.

## Scope boundary

This alpha links scheduler state to player-facing UI only. It does not change Sentinel core and does not yet implement server-side damage, raiding, or punishment enforcement from scheduler profiles.

The siren is an original generated asset. The supplied YouTube clip was used only as a tonal reference and is not included or redistributed.

## Expected RPT markers

- `[SentinelUI] Purge scheduler bridge started endpoint=...`
- `[SentinelUI] Purge scheduler initial state active=...`
- `[SentinelUI] next Purge transition=...`
- `[SentinelUI] Purge countdown 10` through `1`
- `[SentinelUI] Purge started at scheduled transition event=...`
- Client: `[SentinelUI] Purge siren requested on local player effect channel`
- Client: `[SentinelUI] Purge siren playback confirmed`

Rollback baseline: `SentinelUI-v0.2.8-hatched-zones.zip`.

## Sentinel inventory skin (0.6.0)

- The inventory screen uses restyled copies of DayZ's inventory layouts (`gui/layouts/inventory/`), copied from DayZ 1.30. After a DayZ update that changes inventory layouts, recopy them from `dta/gui.pbo` and re-run the colour pass; `tools/check-layout-names.ps1` confirms no widget name was lost.
- Quickbar tiles get Sentinel colours. Health, blood, water and food show a % under their icons (the server sends the numbers every 2 seconds), and those icons fade green (100%) to red (0%).
- The restyled inventory is always on (`WidgetLayoutName` points DayZ at our copies). `"inventory_skin_disabled": true` in `$profile:SentinelUI/schedule.json` only turns off the quickbar colours and the %.
- Panel art: `tools/make-skin-art.ps1` generates it; textures live in `gui/textures/skin/`.

Expected client log line: `[SentinelUI] inventory skin enabled=true`.
Expected server log lines: `[SentinelUI] skin self-check failures=0`, `[SentinelUI] stats self-check failures=0`.

## Sentinel territory flag (0.6.2)

- `Sentinel_Flag` in `config.cpp` shows up as "Sentinel" in Expansion's territory flag menu. No script or server setting is involved.
- Art: `tools/make-flag-art.ps1`; texture: `gui/textures/flag/sentinel_flag_co.paa`. Placed flags save that path, so do not move or rename it.
