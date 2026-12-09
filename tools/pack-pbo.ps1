<#
  Packs sentinel-mod/ into an uncompressed PBO (no P: drive or Addon Builder needed).

    powershell -ExecutionPolicy Bypass -File tools\pack-pbo.ps1
    -> build\@Sentinel\Addons\Sentinel.pbo, build\@Sentinel\mod.cpp, build\@Sentinel\meta.cpp

  PBO layout: a "Vers" header entry carrying prefix=<$PBOPREFIX$>, one entry per file
  (name, method 0 = stored, sizes, timestamp), an empty terminator entry, the file data
  in the same order, then a 0x00 byte and the SHA-1 of everything before it.
  Packed: config.cpp and scripts\**. Not packed: $PBOPREFIX$, mod.cpp, meta.cpp, optional\.
#>
param(
    [string]$Source = (Join-Path $PSScriptRoot '..\sentinel-mod'),
    [string]$OutDir = (Join-Path $PSScriptRoot '..\build\@Sentinel'),
    # SentinelUI also needs gui and sounds: -Folders scripts,gui,sounds
    [string[]]$Folders = @('scripts')
)
$ErrorActionPreference = 'Stop'
$Source = (Resolve-Path $Source).Path
$prefix = (Get-Content -Raw (Join-Path $Source '$PBOPREFIX$')).Trim()
if (-not $prefix) { throw 'Empty $PBOPREFIX$' }

$files = @(Get-Item (Join-Path $Source 'config.cpp')) +
         @($Folders | ForEach-Object { Get-ChildItem (Join-Path $Source $_) -Recurse -File } | Sort-Object FullName)

$addons = Join-Path $OutDir 'Addons'
New-Item -ItemType Directory -Force $addons | Out-Null
$pboPath = Join-Path $addons "$prefix.pbo"

$ms = New-Object System.IO.MemoryStream
$w = New-Object System.IO.BinaryWriter($ms)
$ascii = [System.Text.Encoding]::ASCII
function Write-Z([string]$s) { $w.Write($ascii.GetBytes($s)); $w.Write([byte]0) }

# Header entry with the prefix property.
Write-Z ''
$w.Write([uint32]0x56657273); $w.Write([uint32]0); $w.Write([uint32]0); $w.Write([uint32]0); $w.Write([uint32]0)
Write-Z 'prefix'; Write-Z $prefix
Write-Z ''

$epoch = [DateTime]'1970-01-01Z'
$blobs = @()
foreach ($f in $files) {
    $rel = $f.FullName.Substring($Source.Length).TrimStart('\', '/') -replace '/', '\'
    if ($rel -match '[^\x20-\x7E]') { throw "Non-ASCII path: $rel" }
    $bytes = [System.IO.File]::ReadAllBytes($f.FullName)
    $stamp = [uint32][Math]::Floor(($f.LastWriteTimeUtc - $epoch).TotalSeconds)
    Write-Z $rel
    $w.Write([uint32]0); $w.Write([uint32]$bytes.Length); $w.Write([uint32]0); $w.Write([uint32]$stamp); $w.Write([uint32]$bytes.Length)
    $blobs += ,$bytes
}
# Terminator entry.
Write-Z ''
1..5 | ForEach-Object { $w.Write([uint32]0) }
foreach ($b in $blobs) { $w.Write($b) }
$w.Flush()

$body = $ms.ToArray()
$sha = [System.Security.Cryptography.SHA1]::Create().ComputeHash($body)
$out = New-Object byte[] ($body.Length + 21)
[Array]::Copy($body, $out, $body.Length)
$out[$body.Length] = 0
[Array]::Copy($sha, 0, $out, $body.Length + 1, 20)
[System.IO.File]::WriteAllBytes($pboPath, $out)

@('mod.cpp', 'meta.cpp') | ForEach-Object { Join-Path $Source $_ } | Where-Object { Test-Path $_ } | Copy-Item -Destination $OutDir -Force
Write-Output ("{0}  {1} files  {2} bytes  sha1 {3}" -f $pboPath, $files.Count, $out.Length, (($sha | ForEach-Object { $_.ToString('x2') }) -join ''))
