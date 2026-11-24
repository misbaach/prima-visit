<#
.SYNOPSIS
  Pasang tugas harian Prima Field di laptop (sekali saja; aman dijalankan ulang).

.DESCRIPTION
  Task Scheduler "Prima Field - Tugas Harian" menjalankan `php index.php cron harian` (Cron::harian): menutup kunjungan
  Team Leader yang lupa check-out, mencatat stok menipis, dan kelak sinkron API absen & jadwal toko.
  Sejak 24 Nov 2026 penutupan kunjungan HANYA lewat tugas ini (bukan lagi saat halaman dibuka), jadi laptop yang dipakai
  dengan data nyata wajib memasangnya - di server cPanel padanannya adalah Cron Jobs (docs/OPERASIONAL.md bagian 5).

  Jadwal pukul 00:05 dan 12:00; bila laptop mati saat jadwal, tugas berjalan begitu laptop menyala (StartWhenAvailable).
  Menjalankan lebih dari sekali sehari aman: kunjungan yang sudah ditutup tidak diproses lagi.
  Keluaran ditambahkan ke application\logs\cron.log. Hapus tugas: Unregister-ScheduledTask "Prima Field - Tugas Harian".

.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File tools\cron\install-tugas-harian.ps1
#>
[CmdletBinding()]
param(
	[string]$TaskName = 'Prima Field - Tugas Harian',
	[string[]]$Times = @('00:05', '12:00')
)
$ErrorActionPreference = 'Stop'

$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$php  = Get-ChildItem 'C:\laragon\bin\php\php-*\php.exe' -ErrorAction SilentlyContinue | Sort-Object FullName | Select-Object -Last 1
if (-not $php) { throw 'php.exe Laragon tidak ditemukan di C:\laragon\bin\php' }

$command  = "cd /d `"$root`" && `"$($php.FullName)`" index.php cron harian >> application\logs\cron.log 2>&1"
$action   = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c $command" -WorkingDirectory $root
$triggers = $Times | ForEach-Object { New-ScheduledTaskTrigger -Daily -At $_ }
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
	-ExecutionTimeLimit (New-TimeSpan -Minutes 15) -MultipleInstances IgnoreNew

Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $triggers -Settings $settings `
	-Description "Tugas harian Prima Field (php index.php cron harian) - $root" | Out-Null
Write-Output "1/2 Task Scheduler '$TaskName' terpasang: tiap hari $($Times -join ' & ')"

Start-ScheduledTask -TaskName $TaskName
Write-Output "2/2 Dijalankan sekali sekarang - hasil di application\logs\cron.log"
