# Optional: Expansion Garage "stored" state

`SentinelGarageHook.c` marks a vehicle as `stored` (instead of `removed`) when
Expansion's garage stores and deletes it. It is **not** compiled into the main
Sentinel PBO: `modded class ExpansionGarageModule` only compiles when Expansion
Garage's scripts load first, and the main mod must not hard-depend on Expansion.

To enable it, either ship it in a separate small addon whose `CfgPatches`
`requiredAddons` names Expansion Garage's script patch, or copy it into
`scripts/4_World/Sentinel/Assets/` after confirming on the dev server that
Sentinel loads after Expansion Garage (no `Can't compile` in the script log).
