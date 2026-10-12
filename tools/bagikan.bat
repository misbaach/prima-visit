@echo off
REM ==========================================================================
REM  Bagikan aplikasi dari laptop ini (mode production, port 8080)
REM
REM    bagikan.bat        -> hanya laptop ini (untuk dibagikan lewat ngrok)
REM    bagikan.bat lan    -> juga bisa dibuka HP/laptop lain di Wi-Fi yang sama
REM
REM  Pastikan MySQL di Laragon sudah berjalan. Tutup jendela ini untuk berhenti.
REM ==========================================================================
cd /d "%~dp0.."

set "PHP=C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe"
if not exist "%PHP%" set "PHP=php"

set "HOST=127.0.0.1"
if /i "%~1"=="lan" set "HOST=0.0.0.0"

echo.
echo  Aplikasi berjalan (mode production) di: http://localhost:8080
if /i "%~1"=="lan" (
  echo  Dari perangkat lain di Wi-Fi yang sama: http://IP-LAPTOP:8080
  echo  IP laptop ini:
  ipconfig | findstr /c:"IPv4"
) else (
  echo  Untuk dibuka dari mana saja, jalankan di jendela lain:
  echo    C:\laragon\bin\ngrok\ngrok.exe http 8080
)
echo.
"%PHP%" -S %HOST%:8080 -t . tools\router.php
