# Sentinel inventory reskin: design

Date: 2026-12-13. Status: draft for approval.

## Intent

Players on The Crazies should open their inventory and see the Sentinel look they already know from SentinelUI's zone cards and restart/purge banners, instead of stock DayZ. The user saw FellersUI (Workshop 3825014800), a custom inventory and HUD for another server, and wants something in that spirit for Sentinel. This first step is a **reskin**: same DayZ inventory layout, Sentinel styling. A FellersUI-style rearranged layout and animated status icons may follow later as a separate step.

## Goals

- The inventory screen (Vicinity column, hands area, gear column, containers, headers, item slots) uses the Sentinel style.
- The quickbar uses the Sentinel style.
- The vanilla status icons (health, blood, food, water, temperature and so on) are recoloured into the Sentinel palette.
- Every server running SentinelUI gets it, on by default, with a server-side switch to turn it off.

## Non-goals

- No change to where things are in the inventory or how it works (drag, drop, swap, splitting, context menus).
- No new animated status icons (the FellersUI-style blood bag, apple and so on). That is the later step.
- No console (Xbox/PS) layouts: SentinelUI is a PC mod.
- No reuse of FellersUI's art. Everything is ours.

## Anti-goals (a failure even if it works)

- Any inventory action breaking or behaving differently from vanilla.
- Items, slots or text that become hard to read (contrast, tiny fonts).
- Breaking Expansion's HUD (it mods `IngameHud`), TraderPlus menus, COT or BaseBuildingPlus screens.
- A missing or broken Sentinel layout leaving a player with no inventory. It must always fall back to the vanilla layout.

## The Sentinel style

Taken from SentinelUI's existing layouts (`sentinel-ui/src/SentinelUI/gui/layouts/*.layout`):

- Panels: near-black with a dark red tint (layouts use `color 0.1 0.02 0.02 1`), semi-transparent where vanilla is.
- Accent: Sentinel orange `1 0.62 0.08` for headers, borders and highlighted slots. Lighter orange `1 0.72 0.22` for hover.
- Warning/critical: Sentinel red `0.95 0.06 0.08` / `1 0.28 0.28`.
- Text: white.

## How DayZ builds the inventory (from the game's own scripts)

- Every part of the inventory is a `LayoutHolder` subclass. Its constructor calls the virtual `SetLayoutName()`, which sets `m_LayoutName` to a path from `WidgetLayoutName` (`3_Game/GUI/WidgetLayoutName.c`), then loads that layout.
- 23 classes override `SetLayoutName()`: `Inventory`, `LeftArea`, `RightArea`, `HandsArea`, `Container`, `ClosableContainer`, `CollapsibleContainer`, `AttachmentsGroupContainer`, `HandsContainer`, `CargoContainer`, `CargoContainerRow`, `Icon`, `GenericIcon`, `SlotsContainer`, `SlotsIconBase`, `HandsPreview`, `ClosableHeader`, `CollapsibleHeader`, `HandsHeader`, `ActionInfoGrids`, `ActionInfoPanels`, `AttachmentCategoriesSlotsContainer` and `VicinitySlotsContainer`.
- PC has three size variants chosen by screen width (`narrow`, `medium`, `wide`), each with its own `day_z_inventory_new`, `left_area`, `right_area`, `cargo_container`, `cargo_container_row`, `icon` and `inventory_slots_container` layouts. The rest are shared.
- The quickbar and status icons live in `gui/layouts/day_z_hud.layout`, one 5,468-line file for the whole HUD. Expansion mods `IngameHud`. Expansion does not touch any inventory class or layout (checked in the server's Expansion Bundle PBOs).

## Approaches

1. **Restyled copies of DayZ's layouts (picked by the user).** Copy the inventory layouts into SentinelUI, restyle them, and make each class load our copy. Full control over frames, borders, headers and spacing. Cost: a DayZ update that changes a vanilla layout leaves our copy stale until we update it.
2. Recolour at runtime. Load vanilla layouts and repaint widgets after they open. Survives DayZ updates, but can only change colours, so it would look like "DayZ in orange".

The user picked approach 1.

**My call, for the user to check:** the quickbar and status icons use approach 2 (runtime recolour), not a copy of `day_z_hud.layout`. That file is the entire HUD and Expansion already mods the class that owns it. Copying it would risk breaking Expansion's HUD on every update for little visual gain. Recolouring the quickbar slots and status icons from a `modded class IngameHud` keeps Expansion's changes intact.

## Design

- **Layout copies** go in `sentinel-ui/src/SentinelUI/gui/layouts/inventory/` with the same file names and `narrow/medium/wide` folders as vanilla. They are copied from the DayZ version on the server (currently 1.30, build 27117878) and restyled to the palette above.
- **Path swap.** One small helper maps a vanilla layout path to the Sentinel copy (for example `gui/layouts/inventory_new/wide/left_area.layout` to `SentinelUI/gui/layouts/inventory/wide/left_area.layout`). It returns the vanilla path when the skin is off or no copy exists. Each of the 23 classes gets a `modded class` whose `SetLayoutName()` calls `super` and then passes `m_LayoutName` through the helper.
- **Fallback.** If a Sentinel layout fails to load, the vanilla one is used, so the inventory always opens.
- **Quickbar and status icons.** A `modded class IngameHud` recolours the quickbar slot frames and the status icon widgets to the palette after the HUD is built. Widget names (for example `QuickbarGrid`, `BadgesPanel`) are taken from `day_z_hud.layout`.
- **Server switch.** On by default. A server can turn it off with a new `inventory_skin` setting in the server's SentinelUI config (`$profile:SentinelUI/schedule.json`, next to `restart_warnings`). That config is only read on the server today, so the server must send the value to each player when they connect. My call: add it to the existing welcome message (`RPC_WELCOME`, already sent on connect) if its payload can carry it, otherwise a new RPC id after `781950`. The client uses the Sentinel look until told otherwise, and a change applies the next time the inventory is built.
- **Versioning.** SentinelUI minor version bump and a Workshop update (3850821796). Release notes say which DayZ version the layouts were copied from.

## Testing

- Open the inventory at the three PC sizes (narrow, medium, wide window widths) and check every area: Vicinity, hands, gear, nested containers, collapsible and closable headers, attachments, vehicle and tent cargo, and corpses.
- Drag, drop, swap, split, combine, quickbar assign and context menus all behave as vanilla.
- With the skin turned off by the server, the inventory is stock DayZ.
- Expansion HUD elements (GPS minimap, compass, party HUD), TraderPlus menus, COT and BaseBuildingPlus screens still look and work as before.
- Test on DEV first. The Crazies only after approval.

## Left to the builder

- Exact widget-by-widget styling inside each copied layout, within the palette above.
- Whether tooltips (`day_z_inventory_new_tooltip*.layout`, loaded directly rather than through `SetLayoutName`) are included. Include them if they can be swapped the same way, otherwise leave them vanilla.
- How to detect "a Sentinel layout failed to load" for the fallback.

## Changed during DEV testing (2026-12-13)

- **Layout swap method.** Hooking each inventory class's `SetLayoutName` broke the gear column in-game (RightArea could not find `SlotsHeader`). At the user's request it now uses the approach Harks Custom Inventory UI uses, written fresh: a `modded class WidgetLayoutName` points DayZ's 30 PC inventory layouts at our copies.
- **No automatic fallback, narrower off-switch.** The restyled inventory is always on. `inventory_skin_disabled` now only turns off the quickbar colours and the status-icon % and colours.
- **Quickbar** is modded from `3_Game`; the client will not compile a modded `InventoryGrid` from `5_Mission`.
- **Added at the user's request:** our own metal panel art and Sentinel logo (`tools/make-skin-art.ps1`), health/blood/water/food %, and those icons fading green to red.
