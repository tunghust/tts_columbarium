# Doc data/daata.xlsx va tao docs/data.js cho trang web.
# Chi dua len web nhung nguoi da qua doi (cot GHI CHU co dau thanh gia, hoac de trong nhung co ngay mat).
# Nhung dong danh dau ">" (dat cho, co the con song) KHONG duoc dua len web.
param(
  [string]$Xlsx,
  [string]$Out,
  [string]$Report
)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
if (-not $Xlsx)   { $Xlsx   = Join-Path $root 'data\daata.xlsx' }
if (-not $Out)    { $Out    = Join-Path $root 'docs\data.js' }
if (-not $Report) { $Report = Join-Path $root 'data\can-kiem-tra.csv' }

Add-Type -AssemblyName System.IO.Compression
$fs  = [IO.File]::Open($Xlsx, 'Open', 'Read', 'ReadWrite')
$zip = New-Object IO.Compression.ZipArchive($fs, [IO.Compression.ZipArchiveMode]::Read)
function Read-Part([string]$name) {
  $r = New-Object IO.StreamReader($zip.GetEntry($name).Open(), [Text.Encoding]::UTF8)
  try { $r.ReadToEnd() } finally { $r.Dispose() }
}

$vi     = [Globalization.CultureInfo]::GetCultureInfo('vi-VN')
$cross  = [string][char]0x271E
$saints = 'MARIA GIOAN GIUSE PHÊRÔ ĐAMINH ANNA VINHSƠN TÊRÊSA PHAOLÔ ANTÔN MATTA MARTINÔ GIACÔBÊ PHANXICÔ MICAE TÔMA STÊPHANÔ ROSA AUGUSTINÔ ANÊ VIINHSƠN URSELA TAĐÊÔ ROSE PHILÔMÊNA PHILOMENA MARTHA MARCÔ MAARIA LÊÔ LÊO LUCA LOUIS LORENZÔ ISAVE INÊ HENRY GRÊGÔRIÔ GIÚUSE GIÚUE GIUUSE GIOAKIM GIAON GIAN CÊCILIA CATARINA CATARIA BÊNÊĐICTÔ BÊNÊDICTÔ ANNÊ ANGELUS BT BT. BAOTIXITA X X.'.Split(' ')
$thisYear = (Get-Date).Year

function Format-Name([string]$s) {
  $words = foreach ($w in $s.Split(' ')) {
    if ($w -match '^BT\.?$') { 'BT.' }
    elseif ($w -match '^X\.?$') { 'X.' }
    else {
      $l = $w.ToLower($vi)
      $i = 0
      while ($i -lt $l.Length -and -not [char]::IsLetter($l[$i])) { $i++ }
      if ($i -lt $l.Length) { $l.Substring(0, $i) + $l.Substring($i, 1).ToUpper($vi) + $l.Substring($i + 1) } else { $l }
    }
  }
  $words -join ' '
}

# Tra ve: t = chu hien thi, y = nam, d/m = ngay thang, bad = can kiem tra
function Read-Date([string]$s) {
  $r = @{ t = ''; y = 0; d = 0; m = 0; bad = $false }
  $s = $s.Trim()
  if (-not $s) { return $r }
  if ($s -match '^(\d{4})$') { $y = [int]$Matches[1]; $d = 0; $m = 0 }
  elseif ($s -match '^(\d{1,2})\.(\d{4})$') { $d = 0; $m = [int]$Matches[1]; $y = [int]$Matches[2] }
  elseif ($s -match '^(\d{1,2})\.(\d{1,2})\.(\d+)$') { $d = [int]$Matches[1]; $m = [int]$Matches[2]; $y = [int]$Matches[3] }
  elseif ($s -match '^\d+\.\d{1,2}\.(\d{4})$') { $r.t = $Matches[1]; $r.y = [int]$Matches[1]; $r.bad = $true; return $r }
  elseif ($s -match '^\d+$' -or $s -match '^\(') { $r.bad = $true; return $r }
  else { $r.t = Format-Name $s; $r.bad = $true; return $r }

  $okYear = $y -ge 1800 -and $y -le $thisYear
  $okDay  = $d -ge 1 -and $d -le 31 -and $m -ge 1 -and $m -le 12
  if ($okYear) { $r.y = $y } else { $r.bad = $true }
  if ($okDay) { $r.d = $d; $r.m = $m }
  if ($okYear) { $r.t = $s }
  elseif ($okDay -and $y -lt 100) { $r.t = $s }          # nam ghi 2 chu so: giu nguyen nhu trong so
  elseif ($okDay) { $r.t = '{0:00}.{1:00}' -f $d, $m }   # nam ghi sai: chi giu ngay thang
  $r
}

[xml]$ss = Read-Part 'xl/sharedStrings.xml'
$str = @($ss.sst.si | ForEach-Object { $_.InnerText })
[xml]$wb   = Read-Part 'xl/workbook.xml'
[xml]$rels = Read-Part 'xl/_rels/workbook.xml.rels'
[xml]$core = Read-Part 'docProps/core.xml'
$updated = ([datetime]$core.coreProperties.modified.InnerText).ToString('yyyy-MM-dd')

$people = New-Object Collections.ArrayList
$rows   = New-Object Collections.ArrayList
$issues = New-Object Collections.ArrayList
function Add-Issue($code, $name, $why) {
  [void]$issues.Add([pscustomobject]@{ 'Vị trí' = $code; 'Họ tên' = $name; 'Cần kiểm tra' = $why })
}

foreach ($sheet in $wb.workbook.sheets.sheet) {
  $area = $sheet.name -replace '^DÃY\s+', ''
  $target = ($rels.Relationships.Relationship | Where-Object { $_.Id -eq $sheet.GetAttribute('r:id') }).Target
  [xml]$ws = Read-Part "xl/$target"

  # O gop trong cot ten: mot nguoi chiem nhieu o
  $span = @{}; $covered = @{}
  foreach ($mc in @($ws.worksheet.mergeCells.mergeCell)) {
    if ($mc.ref -match '^B(\d+):B(\d+)$') {
      $from = [int]$Matches[1]; $to = [int]$Matches[2]
      $span[$from] = $to
      ($from + 1)..$to | ForEach-Object { $covered[$_] = $true }
    }
  }

  $row = $null
  foreach ($r in $ws.worksheet.sheetData.row) {
    $c = @{}
    foreach ($cell in $r.c) {
      if ($null -eq $cell.v) { continue }
      $v = [string]$cell.v
      if ($cell.t -eq 's') { $v = $str[[int]$v] }
      elseif ($v -match '^\d+\.\d+$') { $v = ([double]::Parse($v, [Globalization.CultureInfo]::InvariantCulture)).ToString('F4', [Globalization.CultureInfo]::InvariantCulture) }
      $c[($cell.r -replace '\d', '')] = $v.Normalize([Text.NormalizationForm]::FormC).Trim()
    }
    $head = @($c.Values | Where-Object { $_ -match '^DÃY\s' })
    if ($head) {
      $row = [ordered]@{ id = ($head[0] -replace '^DÃY\s+', '').Trim(); area = $area; place = 'Tầng hầm'; size = 0 }
      [void]$rows.Add($row)
      continue
    }
    if (-not $row) { continue }
    if ($c.A -notmatch '^\d+$') {
      if ($c.B -and $c.A -and $c.A -notmatch '^SỐ') { Add-Issue "$($row.id) / $($c.A)" $c.B 'Số thứ tự không hợp lệ (có thể là dòng lặp), không đưa lên web' }
      continue
    }
    $no = [int]$c.A
    $row.size = [Math]::Max($row.size, $no)
    $code = "$($row.id)-$no"
    $name = ([string]$c.B -replace '"', '' -replace '[ \t]+', ' ').Trim()
    $note = [string]$c.E

    if (-not $name) {
      if ($note -eq $cross -and -not $covered[[int]$r.r]) { Add-Issue $code '' 'Có dấu ✞ nhưng chưa có tên' }
      continue
    }
    if ($note -ne $cross) {
      if ($note -or -not $c.D) {
        $why = if ($note) { 'Đánh dấu ">" (đặt chỗ?), không đưa lên web' } else { 'Không có dấu ✞ và không có ngày mất, không đưa lên web' }
        if ($note -and $c.D -match '\d{4}') { $why += '; nhưng có ngày mất ' + $c.D }
        Add-Issue $code $name $why
        continue
      }
      Add-Issue $code $name 'Có ngày mất nhưng thiếu dấu ✞ (vẫn đưa lên web)'
    }
    foreach ($k in $c.Keys) { if ($k -notin 'A','B','C','D','E') { Add-Issue $code $name "Ghi chú thêm trong Excel: $($c[$k])" } }

    $noEnd = $no
    $rn = [int]$r.r
    if ($span.ContainsKey($rn)) { $noEnd = $no + $span[$rn] - $rn }

    # Mot o co nhieu nguoi: cac dong noi bang "&"
    $names  = @($name -split '\s*\n\s*&\s*')
    $births = @(([string]$c.C) -split '\s*\n\s*&\s*')
    $deaths = @(([string]$c.D) -split '\s*\n\s*&\s*')
    for ($i = 0; $i -lt $names.Count; $i++) {
      $n = $names[$i].Trim()
      $b = Read-Date $(if ($i -lt $births.Count) { $births[$i] } else { '' })
      $d = Read-Date $(if ($i -lt $deaths.Count) { $deaths[$i] } else { '' })
      if ($b.bad) { Add-Issue $code $n "Năm sinh ghi: $($births[$i])" }
      if ($d.bad) { Add-Issue $code $n "Năm mất ghi: $($deaths[$i])" }
      if (-not $c.D) { Add-Issue $code $n 'Chưa có năm mất' }
      if ($b.y -and $d.y -and ($d.y -lt $b.y -or $d.y - $b.y -gt 115)) { Add-Issue $code $n "Năm sinh/năm mất không khớp: $($b.t) - $($d.t)" }

      $w = $n.Split(' ')
      $k = 0
      while ($k -lt $w.Count - 1 -and $saints -ccontains $w[$k]) { $k++ }
      $saint = if ($k) { Format-Name ($w[0..($k - 1)] -join ' ') } else { '' }
      $rest  = Format-Name ($w[$k..($w.Count - 1)] -join ' ')
      [void]$people.Add([ordered]@{
        s = $saint; n = $rest; b = $b.t; by = $b.y; d = $d.t; dy = $d.y; dd = $d.d; dm = $d.m
        r = $row.id; o = $no; e = $noEnd
      })
    }
  }
}
$zip.Dispose(); $fs.Dispose()

$people | Group-Object { "$($_.s)|$($_.n)|$($_.b)|$($_.d)" } | Where-Object { $_.Count -gt 1 -and $_.Group[0].d } | ForEach-Object {
  $g = $_.Group
  Add-Issue (($g | ForEach-Object { "$($_.r)-$($_.o)" }) -join ' và ') "$($g[0].s) $($g[0].n)" 'Cùng một người ghi ở hai vị trí'
}

$json = [ordered]@{ updated = $updated; rows = $rows; people = $people } | ConvertTo-Json -Depth 5 -Compress
$utf8 = New-Object Text.UTF8Encoding $false
[IO.File]::WriteAllText($Out, "window.COLUMBARIUM = $json;`n", $utf8)
$issues | Export-Csv $Report -NoTypeInformation -Encoding UTF8
"Da ghi $($people.Count) nguoi, $($rows.Count) day vao $Out"
"Co $($issues.Count) muc can kiem tra: $Report"
