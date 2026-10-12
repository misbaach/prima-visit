<#
.SYNOPSIS
  Backup harian database Prima Field: mysqldump terkompresi (.sql.gz) + rotasi.

.DESCRIPTION
  - Memakai akun MySQL baca-saja `prima_backup` dari file opsi (dibuat oleh install-backup.ps1);
    kata sandi tidak pernah tertulis di skrip atau command line.
  - --single-transaction: salinan konsisten tanpa mengunci tabel (aplikasi tetap bisa dipakai).
  - Dump diperiksa lengkap (baris penutup "-- Dump completed") sebelum dikompresi.
  - Satu backup per hari: bila hari ini sudah ada backup, skrip selesai tanpa membuat lagi (kecuali -Force).
  - Rotasi: hapus backup lebih tua dari -KeepDays hari, tetapi -KeepMin backup terbaru selalu disimpan.
  - Log di <BackupDir>\backup.log. Kode keluar 0 = berhasil / sudah ada, 1 = gagal (terlihat di Task Scheduler).

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\backup-db.ps1 -Force
#>
[CmdletBinding()]
param(
	[string]$Database   = 'offline_primaderma',
	[string]$BackupDir  = 'C:\laragon\backup\offline_primaderma',
	[string]$ConfigFile = '',
	[string]$MySqlDump  = '',
	[int]$KeepDays      = 14,
	[int]$KeepMin       = 7,
	[switch]$Force
)
$ErrorActionPreference = 'Stop'
if (-not $ConfigFile) { $ConfigFile = Join-Path $BackupDir '.backup.cnf' }
$LogFile = Join-Path $BackupDir 'backup.log'

function Write-Log([string]$Message) {
	$line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Message
	Add-Content -Path $LogFile -Value $line -Encoding UTF8
	Write-Output $line
}

function Find-MySqlDump {
	if ($MySqlDump) { return $MySqlDump }
	$found = Get-ChildItem 'C:\laragon\bin\mysql\mysql-8*\bin\mysqldump.exe' -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
	if (-not $found) { throw 'mysqldump.exe tidak ditemukan — isi parameter -MySqlDump' }
	return $found.FullName
}

function Test-BackupToday {
	$today = (Get-Date).Date
	return [bool](Get-ChildItem $BackupDir -Filter "$Database`_*.sql.gz" | Where-Object { $_.LastWriteTime -ge $today -and $_.Length -gt 0 })
}

function Invoke-Dump([string]$SqlFile) {
	$dump = Find-MySqlDump
	$dumpArgs = @("--defaults-extra-file=$ConfigFile", '--single-transaction', '--quick', '--no-tablespaces',
		'--default-character-set=utf8mb4', '--hex-blob', "--result-file=$SqlFile", $Database)
	# Peringatan mysqldump di stderr tidak boleh dianggap error PowerShell; kode keluar yang menentukan
	$ErrorActionPreference = 'Continue'
	$err = (& $dump @dumpArgs 2>&1 | ForEach-Object { "$_" }) -join ' '
	if ($LASTEXITCODE -ne 0) { throw "mysqldump gagal (kode $LASTEXITCODE): $($err.Trim())" }
	$tail = Get-Content $SqlFile -Tail 1
	if ($tail -notmatch '^-- Dump completed') { throw 'dump tidak lengkap (baris penutup "-- Dump completed" tidak ada)' }
}

function Compress-Gzip([string]$Source, [string]$Target) {
	$in = [IO.File]::OpenRead($Source)
	$out = [IO.File]::Create($Target)
	$gzip = New-Object IO.Compression.GZipStream($out, [IO.Compression.CompressionLevel]::Optimal)
	try { $in.CopyTo($gzip) } finally { $gzip.Dispose(); $out.Dispose(); $in.Dispose() }
}

function Remove-OldBackups {
	$all = Get-ChildItem $BackupDir -Filter "$Database`_*.sql.gz" | Sort-Object LastWriteTime -Descending
	$limit = (Get-Date).AddDays(-$KeepDays)
	$old = $all | Select-Object -Skip $KeepMin | Where-Object { $_.LastWriteTime -lt $limit }
	foreach ($file in $old) { Remove-Item $file.FullName; Write-Log "dihapus (lebih dari $KeepDays hari): $($file.Name)" }
}

try {
	New-Item -ItemType Directory -Force -Path $BackupDir | Out-Null
	if (-not (Test-Path $ConfigFile)) { throw "file opsi $ConfigFile tidak ada — jalankan tools\backup\install-backup.ps1" }
	if (-not $Force -and (Test-BackupToday)) { Write-Output 'Backup hari ini sudah ada.'; exit 0 }

	$stamp = Get-Date -Format 'yyyy-MM-dd_HHmm'
	$sql = Join-Path $BackupDir "$Database`_$stamp.sql"
	$gz = "$sql.gz"
	try {
		Invoke-Dump $sql
		Compress-Gzip $sql $gz
	} finally {
		if (Test-Path $sql) { Remove-Item $sql }
	}
	Write-Log ('berhasil: {0} ({1:N0} KB)' -f (Split-Path $gz -Leaf), ((Get-Item $gz).Length / 1KB))
	Remove-OldBackups
	exit 0
} catch {
	if ($gz -and (Test-Path $gz)) { Remove-Item $gz }
	Write-Log "GAGAL: $($_.Exception.Message)"
	exit 1
}
