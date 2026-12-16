<#
.SYNOPSIS
  Uji pemulihan backup Prima Field: buktikan file backup benar-benar bisa dipulihkan & dipakai kode terbaru.

.DESCRIPTION
  Database (.sql.gz) - backup laptop (offline_primaderma_*.sql.gz) maupun backup server cPanel (db-*.sql.gz, MariaDB):
    1. File utuh: gzip terbaca & dump lengkap (baris penutup "-- Dump completed").
    2. Dipulihkan ke database SEMENTARA <Database> (wajib berakhiran _test; database aplikasi tidak pernah disentuh).
    3. Versi migrasi & jumlah baris tabel utama dicatat (hanya angka, tanpa isi data).
    4. Dinaikkan ke versi kode sekarang (php index.php migrate) - sama seperti saat memasang update di server.
    5. Struktur (tabel, kolom, tipe, indeks) dibandingkan dengan database acuan <Reference> yang dibuat dari nol
       (php index.php migrate fresh). Harus identik.
    6. Kedua database sementara dihapus (kecuali -Keep). File SQL sementara selalu dihapus.
  Foto (.tar.gz, backup foto server foto-*.tar.gz): arsip dibaca utuh & jumlah file dihitung.
  Hasil dicatat di <BackupDir>\uji-pulihkan.log. Kode keluar 0 = lulus, 1 = gagal.

  Catatan: server memakai MariaDB, laptop MySQL 8. Baris "sandbox mode" khas mariadb-dump (tidak dikenal klien MySQL)
  dilewati; selebihnya dump dipulihkan apa adanya. Memulihkan di server sungguhan: docs/OPERASIONAL.md (Pemulihan).

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\uji-pulihkan.ps1
  (backup laptop terbaru)

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\uji-pulihkan.ps1 -File "G:\My Drive\Backup Prima Field - Server\db-2026-12-14.sql.gz"
#>
[CmdletBinding()]
param(
	[string]$File      = '',
	[string]$BackupDir = 'C:\laragon\backup\offline_primaderma',
	[string]$Database  = 'offline_primaderma_pulih_test',
	[string]$Reference = 'offline_primaderma_acuan_test',
	[string]$MySql     = '',
	[string]$Php       = '',
	[switch]$Keep
)
$ErrorActionPreference = 'Stop'
$Root    = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$LogFile = Join-Path $BackupDir 'uji-pulihkan.log'
$Tables  = @('users', 'stores', 'customers', 'logbooks', 'stock_movements', 'stock_requests', 'jubelio_orders')

function Write-Log([string]$Message) {
	$line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Message
	Add-Content -Path $LogFile -Value $line -Encoding UTF8
	Write-Output $line
}

function Find-Binary([string]$Given, [string]$Pattern, [string]$Name) {
	if ($Given) { return $Given }
	$found = Get-ChildItem $Pattern -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
	if (-not $found) { throw "$Name tidak ditemukan - isi parameter -$Name" }
	return $found.FullName
}

# Perintah SQL lewat klien mysql (root lokal Laragon); hasil = baris teks tanpa judul kolom. --unbuffered: tanpa itu mysql.exe
# sesekali keluar normal tanpa menulis output (hasil tampak kosong) - lihat tools/tests/lib/env.js
function Invoke-Sql([string]$Sql, [string]$Db = '') {
	$a = @('-u', 'root', '-h', '127.0.0.1', '-N', '-B', '--unbuffered', '--default-character-set=utf8mb4', '-e', $Sql)
	if ($Db) { $a += $Db }
	$ErrorActionPreference = 'Continue'
	$out = & $script:MySqlExe @a 2>&1 | ForEach-Object { "$_" }
	if ($LASTEXITCODE -ne 0) { throw "mysql gagal: $(($out -join ' ').Trim())" }
	return $out
}

# php index.php <perintah> terhadap database $Db. Env menimpa database.local.php & database.migrate.local.php; lewat
# ProcessStartInfo karena PowerShell menghapus variabel yang diisi kosong (DB_PASS root Laragon memang kosong)
function Invoke-App([string]$Db, [string[]]$Command) {
	$psi = New-Object Diagnostics.ProcessStartInfo($script:PhpExe, ('index.php ' + ($Command -join ' ')))
	$psi.WorkingDirectory = $Root; $psi.UseShellExecute = $false
	$psi.RedirectStandardOutput = $true; $psi.RedirectStandardError = $true
	foreach ($kv in @{ DB_NAME = $Db; DB_USER = 'root'; DB_PASS = ''; DB_HOST = '127.0.0.1' }.GetEnumerator()) { $psi.EnvironmentVariables[$kv.Key] = $kv.Value }
	$p = [Diagnostics.Process]::Start($psi)
	$out = ($p.StandardOutput.ReadToEnd() + $p.StandardError.ReadToEnd()).Trim() -split "`r?`n"
	$p.WaitForExit()
	if ($p.ExitCode -ne 0) { throw "php index.php $($Command -join ' ') gagal: $(($out | Select-Object -Last 3) -join ' ')" }
	return ($out | Select-Object -Last 1)
}

function Reset-Database([string]$Db) {
	if ($Db -notmatch '_test$') { throw "nama database harus berakhiran _test: $Db" }
	Invoke-Sql "DROP DATABASE IF EXISTS ``$Db``; CREATE DATABASE ``$Db`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" | Out-Null
}

# .sql.gz -> .sql sementara; gagal bila gzip rusak / dump tidak lengkap. Baris sandbox mariadb-dump dilewati.
function Expand-Dump([string]$Gz, [string]$Sql) {
	$in = [IO.File]::OpenRead($Gz)
	$gzip = New-Object IO.Compression.GZipStream($in, [IO.Compression.CompressionMode]::Decompress)
	$reader = New-Object IO.StreamReader($gzip, [Text.Encoding]::UTF8)
	$writer = New-Object IO.StreamWriter($Sql, $false, (New-Object Text.UTF8Encoding($false)))
	$last = ''
	try {
		while ($null -ne ($line = $reader.ReadLine())) {
			if ($line -notmatch '^/\*M!999999\\- enable the sandbox mode') { $writer.WriteLine($line) }
			if ($line.Trim()) { $last = $line }
		}
	} finally { $writer.Dispose(); $reader.Dispose(); $gzip.Dispose(); $in.Dispose() }
	if ($last -notmatch '^-- Dump completed') { throw 'dump tidak lengkap (baris penutup "-- Dump completed" tidak ada)' }
}

function Restore-Dump([string]$Sql, [string]$Db) {
	try { Invoke-Sql "source $($Sql -replace '\\', '/')" $Db | Out-Null }
	catch { throw "pemulihan gagal: $($_.Exception.Message)" }
}

# Ringkasan angka saja: versi migrasi, jumlah tabel, jumlah baris tabel utama yang ada
function Get-Summary([string]$Db) {
	$have = Invoke-Sql "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$Db'"
	$parts = @("versi $(Invoke-Sql 'SELECT version FROM migrations' $Db)", "$(@($have).Count) tabel")
	foreach ($t in $Tables) {
		if ($have -notcontains $t) { continue }
		$n = Invoke-Sql "SELECT COUNT(*) FROM ``$t``" $Db
		$parts += "$t $n"
	}
	return $parts -join ', '
}

# Struktur sebagai baris teks: kolom (tipe, null) & indeks (kolom berurutan, unik)
function Get-Schema([string]$Db) {
	$cols = Invoke-Sql "SELECT CONCAT_WS('|', 'kolom', TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE) FROM information_schema.COLUMNS
		WHERE TABLE_SCHEMA = '$Db' ORDER BY TABLE_NAME, COLUMN_NAME"
	$idx = Invoke-Sql "SELECT CONCAT_WS('|', 'indeks', TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX))
		FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '$Db' GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE ORDER BY TABLE_NAME, INDEX_NAME"
	return @($cols) + @($idx)
}

function Compare-Schema {
	$diff = Compare-Object (Get-Schema $Database) (Get-Schema $Reference)
	if (-not $diff) { return 'struktur identik dengan database yang dibuat dari nol' }
	$lines = $diff | Select-Object -First 10 | ForEach-Object { '{0} {1}' -f $(if ($_.SideIndicator -eq '<=') { 'hanya-backup' } else { 'hanya-acuan' }), $_.InputObject }
	throw "struktur berbeda ($(@($diff).Count) baris): $($lines -join '; ')"
}

function Test-Photos([string]$Archive) {
	$tar = Join-Path $env:SystemRoot 'System32\tar.exe'
	$ErrorActionPreference = 'Continue'
	$list = & $tar -tzf $Archive 2>&1 | ForEach-Object { "$_" }
	if ($LASTEXITCODE -ne 0) { throw "arsip foto rusak: $(($list | Select-Object -Last 2) -join ' ')" }
	$files = @($list | Where-Object { $_ -notmatch '/$' }).Count
	Write-Log "LULUS foto $(Split-Path $Archive -Leaf): arsip utuh, $files file"
}

function Test-Database([string]$Gz) {
	$sql = Join-Path $env:TEMP "pf-uji-pulihkan-$PID.sql"
	try {
		Expand-Dump $Gz $sql
		Reset-Database $Database
		Restore-Dump $sql $Database
	} finally { if (Test-Path $sql) { Remove-Item $sql } }
	$before = Get-Summary $Database
	Invoke-App $Database @('migrate') | Out-Null
	Reset-Database $Reference
	Invoke-App $Reference @('migrate', 'fresh') | Out-Null
	$result = Compare-Schema
	Write-Log "LULUS $(Split-Path $Gz -Leaf): dipulihkan ($before); naik ke versi $(Invoke-Sql 'SELECT version FROM migrations' $Database); $result"
}

try {
	New-Item -ItemType Directory -Force -Path $BackupDir | Out-Null
	if (-not $File) {
		$latest = Get-ChildItem $BackupDir -Filter '*.sql.gz' | Sort-Object LastWriteTime -Descending | Select-Object -First 1
		if (-not $latest) { throw "tidak ada backup *.sql.gz di $BackupDir" }
		$File = $latest.FullName
	}
	if (-not (Test-Path $File)) { throw "file tidak ada: $File" }
	if ($File -like '*.tar.gz') { Test-Photos $File; exit 0 }
	$script:MySqlExe = Find-Binary $MySql 'C:\laragon\bin\mysql\mysql-8*\bin\mysql.exe' 'MySql'
	$script:PhpExe   = Find-Binary $Php 'C:\laragon\bin\php\php-8.3*\php.exe' 'Php'
	Test-Database $File
	exit 0
} catch {
	Write-Log "GAGAL $(if ($File) { Split-Path $File -Leaf }): $($_.Exception.Message)"
	exit 1
} finally {
	if (-not $Keep) { foreach ($db in @($Database, $Reference)) { if ($db -match '_test$') { try { Invoke-Sql "DROP DATABASE IF EXISTS ``$db``" | Out-Null } catch {} } } }
}
