@echo off
REM ==========================================================================
REM  Bagikan aplikasi dari laptop ini (mode production, port 8080)
REM
REM    bagikan.bat                       -> hanya laptop ini (http://localhost:8080)
REM    bagikan.bat lan                   -> juga bisa dibuka HP/laptop lain di Wi-Fi yang sama
REM    bagikan.bat ngrok DOMAIN-NGROK    -> lewat ngrok, mis. bagikan.bat ngrok nama-anda.ngrok-free.app
REM
REM  Mode production hanya menerima host yang terdaftar (PF_APP_HOSTS, pengaman Host header injection),
REM  jadi IP laptop (lan) / domain ngrok didaftarkan otomatis di sini. Pakai domain statis gratis ngrok
REM  (dashboard ngrok -> Domains) supaya alamatnya tidak berganti setiap kali.
REM
REM  Pastikan MySQL di Laragon sudah berjalan. Tutup jendela ini untuk berhenti.
REM ==========================================================================
setlocal EnableDelayedExpansion
cd /d "%~dp0.."

set "PHP=C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe"
if not exist "%PHP%" set "PHP=php"

set "HOST=127.0.0.1"
set "PF_APP_HOSTS=localhost,127.0.0.1"
if /i "%~1"=="lan" (
  set "HOST=0.0.0.0"
  for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do (
    for /f "tokens=*" %%b in ("%%a") do set "PF_APP_HOSTS=!PF_APP_HOSTS!,%%b"
  )
)
if /i "%~1"=="ngrok" (
  if "%~2"=="" (
    echo  Tulis domain ngrok-nya, mis.: bagikan.bat ngrok nama-anda.ngrok-free.app
    exit /b 1
  )
  set "PF_APP_HOSTS=%~2,!PF_APP_HOSTS!"
)

echo.
echo  Aplikasi berjalan (mode production) di: http://localhost:8080
echo  Host yang diterima: !PF_APP_HOSTS!
if /i "%~1"=="lan" (
  echo  Dari perangkat lain di Wi-Fi yang sama: http://IP-LAPTOP:8080
) else if /i "%~1"=="ngrok" (
  echo  Jalankan di jendela lain: C:\laragon\bin\ngrok\ngrok.exe http --url=%~2 8080
) else (
  echo  Untuk dibuka dari mana saja: bagikan.bat ngrok DOMAIN-NGROK
)
echo.
"%PHP%" -S %HOST%:8080 -t . tools\router.php
