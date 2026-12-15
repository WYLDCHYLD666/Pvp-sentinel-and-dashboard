<#
  Checks that restyled layout copies kept every widget name of the vanilla layout they came from.
  DayZ's inventory scripts find widgets by name, so a missing name can break the inventory.

    powershell -ExecutionPolicy Bypass -File tools\check-layout-names.ps1 -Vanilla <dir> -Skin <dir>

  For each .layout under -Skin, compares it with the file at the same relative path under -Vanilla.
  Prints "MISSING <file> <name>" per lost name and exits 1 if any are missing.
#>
param(
    [Parameter(Mandatory)][string]$Vanilla,
    [Parameter(Mandatory)][string]$Skin
)
$ErrorActionPreference = 'Stop'

function Get-WidgetNames([string]$path) {
    $names = New-Object System.Collections.Generic.HashSet[string]
    foreach ($line in Get-Content $path) {
        # Two forms: `PanelWidgetClass Header {` and `Name "Header"` (layouts saved with GUIDs).
        if ($line -match '^\s*\w+WidgetClass\s+([^\s{"]+)\s*\{') { [void]$names.Add($Matches[1]) }
        elseif ($line -match '^\s*Name\s+"([^"]+)"') { [void]$names.Add($Matches[1]) }
    }
    return ,$names
}

$Vanilla = (Resolve-Path $Vanilla).Path
$Skin = (Resolve-Path $Skin).Path
$missing = 0
$checked = 0
foreach ($file in Get-ChildItem $Skin -Recurse -Filter *.layout) {
    $rel = $file.FullName.Substring($Skin.Length).TrimStart('\', '/')
    $orig = Join-Path $Vanilla $rel
    if (-not (Test-Path $orig)) { Write-Output "NOVANILLA $rel"; $missing++; continue }
    $want = Get-WidgetNames $orig
    $have = Get-WidgetNames $file.FullName
    foreach ($n in $want) { if (-not $have.Contains($n)) { Write-Output "MISSING $rel $n"; $missing++ } }
    $checked++
}
Write-Output "checked=$checked missing=$missing"
if ($missing -gt 0) { exit 1 }
exit 0
