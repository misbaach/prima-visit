<#
.SYNOPSIS
  Pasang backup harian database Prima Field (sekali saja; aman dijalankan ulang).

.DESCRIPTION
  1. Folder backup dibuat dan aksesnya dibatasi ke akun Windows ini (+ SYSTEM, Administrators):
     dump berisi data pribadi customer.
  2. Akun MySQL baca-saja `prima_backup` (SELECT, LOCK TABLES, SHOW VIEW, TRIGGER hanya di database aplikasi)
     dibuat / kata sandinya diganti. Kata sandi acak disimpan di <BackupDir>\.backup.cnf yang hanya bisa dibaca
     akun Windows ini — tidak ditampilkan dan tidak tersimpan di skrip.
  3. Task Scheduler "Prima Field - Backup Database": tiap hari pukul 12:00 dan 16:00 (berjalan saat laptop
     menyala kembali bila jadwal terlewat); backup-db.ps1 hanya membuat satu backup per hari.
  4. Backup pertama langsung dibuat.

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\install-backup.ps1
  # bila akun root MySQL sudah berkata sandi:
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\install-backup.ps1 -PromptAdminPassword
#>
[CmdletBinding()]
param(
	[string]$Database    = 'offline_primaderma',
	[string]$BackupDir   = 'C:\laragon\backup\offline_primaderma',
	[string]$AdminUser   = 'root',
	[switch]$PromptAdminPassword,
	[string]$MySql       = '',
	[string]$TaskName    = 'Prima Field - Backup Database',
	[string[]]$Times     = @('12:00', '16:00')
)
$ErrorActionPreference = 'Stop'
$BackupScript = Join-Path $PSScriptRoot 'backup-db.ps1'
$ConfigFile   = Join-Path $BackupDir '.backup.cnf'
$BackupUser   = 'prima_backup'

function Find-MySql {
	if ($MySql) { return $MySql }
	$found = Get-ChildItem 'C:\laragon\bin\mysql\mysql-8*\bin\mysql.exe' -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
	if (-not $found) { throw 'mysql.exe tidak ditemukan — isi parameter -MySql' }
	return $found.FullName
}

function New-RandomPassword([int]$Length = 32) {
	$chars = [char[]]'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
	$bytes = New-Object byte[] $Length
	[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
	return -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}

# Hapus warisan hak akses; folder: akun ini + SYSTEM + Administrators, berkas -OwnerOnly: hanya akun ini
function Protect-Path([string]$Path, [switch]$OwnerOnly) {
	$me = "${env:USERDOMAIN}\${env:USERNAME}"
	$grants = if ($OwnerOnly) { @("${me}:F") } else { @("${me}:(OI)(CI)F", '*S-1-5-18:(OI)(CI)F', '*S-1-5-32-544:(OI)(CI)F') }
	$icaclsArgs = @($Path, '/inheritance:r') + ($grants | ForEach-Object { '/grant:r', $_ })
	& icacls.exe @icaclsArgs | Out-Null
	if ($LASTEXITCODE -ne 0) { throw "gagal mengatur hak akses $Path" }
}

function Set-BackupAccount([string]$Password) {
	$adminPassword = ''
	if ($PromptAdminPassword) {
		$secure = Read-Host "Kata sandi MySQL $AdminUser" -AsSecureString
		$adminPassword = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
	}
	$sql = foreach ($hostName in 'localhost', '127.0.0.1') {
		"CREATE USER IF NOT EXISTS '$BackupUser'@'$hostName' IDENTIFIED BY '$Password';"
		"ALTER USER '$BackupUser'@'$hostName' IDENTIFIED BY '$Password';"
		"GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER ON ``$Database``.* TO '$BackupUser'@'$hostName';"
	}
	$env:MYSQL_PWD = $adminPassword
	try {
		# SQL lewat stdin: kata sandi tidak muncul di daftar proses
		($sql -join "`n") | & (Find-MySql) "--user=$AdminUser" '--host=127.0.0.1'
		if ($LASTEXITCODE -ne 0) { throw "gagal membuat akun MySQL $BackupUser (akun admin: $AdminUser)" }
	} finally { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }
}

function Write-OptionFile([string]$Password) {
	if (Test-Path $ConfigFile) { Remove-Item $ConfigFile -Force }
	$content = "[client]`r`nuser=$BackupUser`r`npassword=$Password`r`nhost=127.0.0.1`r`n"
	[IO.File]::WriteAllText($ConfigFile, $content, (New-Object Text.ASCIIEncoding))
	Protect-Path $ConfigFile -OwnerOnly
}

function Register-BackupTask {
	$action = New-ScheduledTaskAction -Execute 'powershell.exe' `
		-Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$BackupScript`" -Database $Database -BackupDir `"$BackupDir`""
	$triggers = $Times | ForEach-Object { New-ScheduledTaskTrigger -Daily -At $_ }
	$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
		-ExecutionTimeLimit (New-TimeSpan -Minutes 30) -MultipleInstances IgnoreNew
	Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
	Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $triggers -Settings $settings `
		-Description "Backup harian database $Database ke $BackupDir (tools\backup\backup-db.ps1)" | Out-Null
}

New-Item -ItemType Directory -Force -Path $BackupDir | Out-Null
Protect-Path $BackupDir
Write-Output "1/4 Folder backup: $BackupDir (hanya akun ini, SYSTEM, Administrators)"

$password = New-RandomPassword
Set-BackupAccount $password
Write-OptionFile $password
$password = $null
Write-Output "2/4 Akun MySQL $BackupUser (baca-saja di $Database) + file opsi pribadi $ConfigFile"

Register-BackupTask
Write-Output "3/4 Task Scheduler '$TaskName': tiap hari $($Times -join ' & ') (menyusul bila laptop mati saat jadwal)"

& $BackupScript -Database $Database -BackupDir $BackupDir -Force
if ($LASTEXITCODE -ne 0) { throw 'backup pertama gagal — lihat backup.log' }
Write-Output '4/4 Backup pertama selesai.'
