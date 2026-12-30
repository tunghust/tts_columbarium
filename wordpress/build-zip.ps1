# Lay du lieu tu docs/data.js va dong goi plugin thanh wordpress/dist/nha-cho-phuc-sinh.zip
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$src  = Join-Path $PSScriptRoot 'nha-cho-phuc-sinh'
$dist = Join-Path $PSScriptRoot 'dist'
$utf8 = New-Object Text.UTF8Encoding $false

$js = [IO.File]::ReadAllText((Join-Path $root 'docs\data.js'), $utf8)
$json = $js.Trim() -replace '^window\.COLUMBARIUM\s*=\s*', '' -replace ';$', ''
[void]($json | ConvertFrom-Json)
[void](New-Item -ItemType Directory -Force (Join-Path $src 'data'), $dist)
[IO.File]::WriteAllText((Join-Path $src 'data\seed.json'), $json, $utf8)

# Compress-Archive cua PowerShell 5.1 ghi dau \ trong ten file, may chu Linux giai nen sai
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$zipPath = Join-Path $dist 'nha-cho-phuc-sinh.zip'
$fs  = [IO.File]::Open($zipPath, 'Create')
$zip = New-Object IO.Compression.ZipArchive($fs, [IO.Compression.ZipArchiveMode]::Create)
Get-ChildItem $src -Recurse -File | ForEach-Object {
  $name = 'nha-cho-phuc-sinh/' + $_.FullName.Substring($src.Length + 1).Replace('\', '/')
  [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $name)
}
$zip.Dispose(); $fs.Dispose()
"Da tao $zipPath"
