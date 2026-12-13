# Sentinel Inventory Reskin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** SentinelUI restyles DayZ's inventory screen, quickbar and status panel in the Sentinel colours, on by default, with a server switch to turn it off.

**Architecture:** Restyled copies of DayZ's inventory layouts ship in SentinelUI. Each inventory class's `SetLayoutName()` is modded to pass its vanilla path through one mapper, `SentinelUISkin.Map()`. The mapper returns our copy only when the skin is on, the path is in our shipped list, and the startup load check passed; otherwise it returns the vanilla path. The quickbar and status panel are recoloured at runtime from a modded `IngameHud`. The server reads `inventory_skin_disabled` from its SentinelUI config and tells each player on join through a new RPC.

**Tech Stack:** DayZ Enforce Script, `.layout` files, `tools/pack-pbo.ps1`. There is no unit-test runner: checks are in-game self-checks that print a line to the script log, as in `SentinelUIRestartWarning.SelfCheck()`.

**Spec:** `docs/superpowers/specs/2026-12-13-sentinel-inventory-reskin-design.md`

## Global Constraints

- Branch `feat/sentinel-inventory-skin`, cut from `main` (not from `feat/covered-vehicle-identity`).
- Palette: panel `0.1 0.02 0.02` (keep vanilla alpha), accent `1 0.62 0.08`, hover `1 0.72 0.22`, warning `0.95 0.06 0.08` / `1 0.28 0.28`, text white.
- Layout copies come from the DayZ client in `C:\Program Files (x86)\Steam\steamapps\common\DayZ\dta\gui.pbo` (game 1.30). Copy only PC files (`narrow`, `medium`, `wide` and shared); no `xbox`.
- Our copies live under `SentinelUI/gui/layouts/inventory/`, keeping vanilla's relative path under `gui/layouts/inventory_new/`.
- Nothing about inventory behaviour changes: no widget may be renamed, removed or re-parented in a copy, because the scripts find widgets by name.
- RPC id for the switch: `RPC_SKIN_STATE = 781951` in `SentinelUIZoneProtocol`.
- Config field: `bool inventory_skin_disabled` in `SentinelUIScheduleConfig`. A missing field reads as `false`, which means the skin is on.
- Version `0.6.0-sentinel-ui` in `sentinel-ui/src/SentinelUI/config.cpp` and `sentinel-ui/mod.cpp`.
- Enforce gotcha (project memory): no multi-line `+` string concatenation.
- DEV first. Nothing goes to The Crazies or the Workshop without the user's approval.

## Review Focus

1. **A copied layout loads but is missing a widget the script expects** (for example the restyle dropped `"Render"` or a header text). The inventory must not crash: the per-file load check alone won't catch it, so Task 3 diff-checks widget names against vanilla.
2. **A DayZ update adds a new inventory layout or class.** Anything not in our list must stay vanilla. Task 1's self-check covers an unknown path.
3. **The skin is turned off while a player is online.** The inventory already built keeps its look until rebuilt; the next build is vanilla, with no crash. Covered in Task 4's DEV check.
4. **The window is resized across the narrow/medium/wide breakpoints while the inventory is open.** DayZ rebuilds the areas, and each size must map to its own copy. Covered in Task 4's DEV check.
5. **Status icons must keep the game's level colours** (white → yellow → red show how bad a stat is). Only frames and backgrounds take the palette. Covered in Task 5.

---

### Task 1: Skin mapper, switch state and self-check

**Files:**
- Create: `sentinel-ui/src/SentinelUI/scripts/3_Game/SentinelUI/SentinelUISkin.c`
- Modify: `sentinel-ui/src/SentinelUI/scripts/4_World/SentinelUI/SentinelUIScheduleBridge.c` (call the self-check from `Init()`, next to `SentinelUIRestartWarning.SelfCheck()`)

**Interfaces:**
- Produces: `class SentinelUISkin` with
  - `static const string VANILLA_ROOT = "gui/layouts/inventory_new/";`
  - `static const string SKIN_ROOT = "SentinelUI/gui/layouts/inventory/";`
  - `static ref TStringArray SKINNED` (relative paths such as `"wide/left_area.layout"`, filled in Task 3)
  - `static void SetEnabled(bool on)`, `static bool IsEnabled()` (default `true`)
  - `static void SetLoadable(bool ok)` (default `true`, set by Task 3's load check)
  - `static string Map(string vanillaPath)`
  - `static void SelfCheck()`

- [ ] **Step 1: Write `SelfCheck()` first.** It sets `SKINNED` to `{"wide/left_area.layout"}` for the duration of the check and restores it afterwards. Failures are counted, and the method prints `[SentinelUI] skin self-check failures=N`:
  - `Map("gui/layouts/inventory_new/wide/left_area.layout") == "SentinelUI/gui/layouts/inventory/wide/left_area.layout"`
  - `Map("gui/layouts/inventory_new/wide/right_area.layout")` returns its input (not in the list)
  - `Map("gui/layouts/day_z_hud.layout")` returns its input (outside `VANILLA_ROOT`)
  - `Map("")` returns `""`
  - after `SetEnabled(false)`, the first case returns its input; restore with `SetEnabled(true)`
  - after `SetLoadable(false)`, the first case returns its input; restore with `SetLoadable(true)`
- [ ] **Step 2: Implement `Map` as a stub that returns its input.** Wire `SelfCheck()` into `SentinelUIScheduleBridge.Init()`.
- [ ] **Step 3: Pack and confirm the check runs and fails.** Run `powershell -ExecutionPolicy Bypass -File tools\pack-pbo.ps1 -Source sentinel-ui\src\SentinelUI -OutDir build\@SentinelUI-skin -Folders scripts,gui,sounds`. Expected: the pack succeeds. The check's result is read at the DEV run in Task 4, where the stub would print `failures=1`. Note the expected `failures=1` in the commit message, so the RED state is on record.
- [ ] **Step 4: Implement `Map`.** Strip `VANILLA_ROOT`, check membership in `SKINNED`, and return `SKIN_ROOT + rest` only if `IsEnabled()` and the loadable flag are both true.
- [ ] **Step 5: Commit** `feat(sentinel-ui): skin path mapper with self-check`.

### Task 2: Server switch reaches the client

**Files:**
- Modify: `sentinel-ui/src/SentinelUI/scripts/4_World/SentinelUI/SentinelUIScheduleBridge.c`: add `bool inventory_skin_disabled;` to `SentinelUIScheduleConfig`, store it next to `m_RestartWarnings`, and add `void SendSkinToPlayer(PlayerBase player)`, which sends `Param1<bool>(!m_InventorySkinDisabled)` on `RPC_SKIN_STATE`.
- Modify: `sentinel-ui/src/SentinelUI/scripts/4_World/SentinelUI/SentinelUIZoneState.c`: add `static const int RPC_SKIN_STATE = 781951;`. In the `RPC_RULE_REQUEST` handler, call `SentinelUIScheduleBridge.GetInstance().SendSkinToPlayer(this)` beside `SendStateToPlayer`. On the client, handle `RPC_SKIN_STATE` by reading `Param1<bool>` and calling `SentinelUISkin.SetEnabled(param1)`. Log `[SentinelUI] inventory skin enabled=<bool>` on both sides.

**Interfaces:**
- Consumes: `SentinelUISkin.SetEnabled(bool)` from Task 1.
- Produces: the client's `SentinelUISkin.IsEnabled()` follows the server's config.

- [ ] **Step 1:** Add the field, the RPC id, the send call and the client handler as above. A failed `ctx.Read` logs `[SentinelUI] unable to read skin RPC` and returns, as the welcome handler does.
- [ ] **Step 2:** Pack (same command as Task 1). Expected: succeeds.
- [ ] **Step 3: Commit** `feat(sentinel-ui): server switch for the inventory skin`.

### Task 3: Restyled inventory layouts, the modded classes and the load check

**Files:**
- Create: `sentinel-ui/src/SentinelUI/gui/layouts/inventory/**`. These are copies of every PC path listed in DayZ's `3_Game/GUI/WidgetLayoutName.c` under `gui/layouts/inventory_new/` (21 size-specific files under `narrow/`, `medium/` and `wide/`, plus the shared ones). Extract them from the DayZ client's `gui.pbo`.
- Create: `sentinel-ui/src/SentinelUI/scripts/5_Mission/SentinelUI/SentinelUIInventorySkin.c`
- Modify: `SentinelUISkin.c`: fill `SKINNED` with exactly the relative paths copied, and add `static void CheckLoadable()`.
- Create: `tools/check-layout-names.ps1`

**Interfaces:**
- Consumes: `SentinelUISkin.Map`, `SKINNED`, `SetLoadable` from Task 1.
- Produces: `SentinelUISkin.CheckLoadable()`. On the client at mission start it tries `GetGame().GetWorkspace().CreateWidgets(SKIN_ROOT + p)` for every `p` in `SKINNED`, then unlinks each result. If any comes back null it calls `SetLoadable(false)` and logs the failing path. It ends with `[SentinelUI] skin layouts loadable=<bool> count=<n>`.

- [ ] **Step 1: Write `tools/check-layout-names.ps1 -Vanilla <dir> -Skin <dir>` first.** For each file in the skin dir it compares the set of `Name "..."` values with the vanilla file of the same relative path. It prints `MISSING <file> <name>` for each name that is in vanilla but not in ours, and exits non-zero if any are missing. Run it against an empty skin dir: expected exit 0 with nothing to compare. Then run it on one deliberately broken copy (a `Name` line removed): expected `MISSING` and a non-zero exit.
- [ ] **Step 2: Copy the vanilla layouts unchanged and run the checker.** Expected: exit 0.
- [ ] **Step 3: Restyle the copies to the palette.** Change only `color`, `image`/`imageTexture`, border and font properties; never `Name`, widget class, nesting or size and position. Re-run the checker: expected exit 0.
- [ ] **Step 4: Write `SentinelUIInventorySkin.c`.** It holds one `modded class` per class that overrides `SetLayoutName()` in DayZ 1.30: `Inventory`, `LeftArea`, `RightArea`, `HandsArea`, `Container`, `ClosableContainer`, `CollapsibleContainer`, `AttachmentsGroupContainer`, `HandsContainer`, `CargoContainer`, `CargoContainerRow`, `Icon`, `GenericIcon`, `SlotsContainer`, `SlotsIconBase`, `HandsPreview`, `ClosableHeader`, `CollapsibleHeader`, `HandsHeader`, `ActionInfoGrids`, `ActionInfoPanels`, `AttachmentCategoriesSlotsContainer` and `VicinitySlotsContainer`. Each one is `override void SetLayoutName() { super.SetLayoutName(); m_LayoutName = SentinelUISkin.Map(m_LayoutName); }`. Call `SentinelUISkin.CheckLoadable()` once from a `modded class MissionGameplay` `OnInit()` after `super`.
- [ ] **Step 5:** Pack. Expected: succeeds, and the PBO lists the `gui/layouts/inventory/` files.
- [ ] **Step 6: Commit** `feat(sentinel-ui): Sentinel-styled inventory layouts`.

### Task 4: DEV run (Tasks 1–3)

- [ ] **Step 1:** Back up the DEV server's SentinelUI PBO, then ask the user to stop DEV. Upload the packed `SentinelUI.pbo` to the dev mod folder and verify its md5. The user also loads the same PBO locally, since it's a client mod: either a local `-mod` path or a manual Workshop upload to 3850821796 after approval.
- [ ] **Step 2: Server log** (`config/script_*.log` on DEV). Expected lines:
  - `[SentinelUI] skin self-check failures=0`
  - `[SentinelUI] restart warning self-check failures=0`
  - no `Can't compile`
- [ ] **Step 3: Client log** (`%LOCALAPPDATA%\DayZ\script_*.log`). Expected lines:
  - `[SentinelUI] inventory skin enabled=true`
  - `[SentinelUI] skin layouts loadable=true count=<number of copies>`
- [ ] **Step 4: In game**, the user checks:
  - every inventory area at narrow, medium and wide window widths;
  - a window resize while the inventory is open;
  - drag, drop, swap, split, combine, quickbar assign and context menus;
  - vehicle and tent cargo and a corpse;
  - TraderPlus, COT, BaseBuildingPlus and the Expansion GPS minimap still work.
- [ ] **Step 5: Off switch.** Set `"inventory_skin_disabled": true` in DEV's `config/SentinelUI/schedule.json` (back it up first). After the next poll, reconnect. Expected:
  - the client log shows `enabled=false`;
  - the inventory is stock DayZ;
  - no script errors.

  Then restore the file.

### Task 5: Quickbar and status panel recolour

**Files:**
- Create: `sentinel-ui/src/SentinelUI/scripts/5_Mission/SentinelUI/SentinelUIHudSkin.c`

**Interfaces:**
- Consumes: `SentinelUISkin.IsEnabled()`.
- Produces: `modded class IngameHud`. After `super.Init(hud_panel_widget)`, when the skin is on, it finds `QuickbarGrid` and `BadgesPanel` under `hud_panel_widget` and the status icon frames' parent panels (`IconHealth`, `IconBlood`, `IconTemperature`, `IconHungry`, `IconThirsty`, `IconBacteria`). It sets panel and frame widgets to the palette, and quickbar slot frames to accent `1 0.62 0.08`.

- [ ] **Step 1:** Implement it. It must **not** call `SetColor` on the status icon images themselves: vanilla recolours them by level every update.
- [ ] **Step 2:** Quickbar slot widgets are created by `InventoryQuickbar` after `Init`. Apply the slot colours from a `modded class InventoryQuickbar` after its rebuild method (`UpdateItems`) calls `super`.
- [ ] **Step 3:** Pack, then a DEV run as in Task 4, steps 1–3. Expected in game:
  - quickbar frames are orange;
  - the status panel background is Sentinel dark;
  - stat icons still turn yellow and red as stats drop (starve briefly or bleed to confirm);
  - Expansion's GPS minimap and compass still show.
- [ ] **Step 4: Commit** `feat(sentinel-ui): Sentinel quickbar and status panel colours`.

### Task 6: Version and release notes

**Files:**
- Modify: `sentinel-ui/src/SentinelUI/config.cpp` and `sentinel-ui/mod.cpp`: version `0.6.0-sentinel-ui`.
- Modify: `sentinel-ui/README.md`: a short section covering the skin, the `inventory_skin_disabled` switch, and "layouts copied from DayZ 1.30; recopy after DayZ inventory updates".

- [ ] **Step 1:** Make the edits. Pack. Expected: succeeds, and the client log shows the new version at a DEV run.
- [ ] **Step 2: Commit** `chore(sentinel-ui): 0.6.0 inventory skin`.
- [ ] **Step 3:** Stop. A live rollout (The Crazies server PBO plus the Workshop update) needs the user's approval.
