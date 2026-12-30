@echo off
setlocal
title Audio Forensic AI
call "%~dp0_env.bat" || goto :fail
if not exist vendor\autoload.php (
  echo [GAGAL] Aplikasi belum dipasang. Jalankan scripts\install.bat lebih dahulu.
  goto :fail
)
tasklist /fi "imagename eq httpd.exe" 2>nul | find /i "httpd.exe" >nul || echo [PERHATIAN] Apache belum berjalan. Klik Start pada baris Apache di XAMPP Control Panel.
tasklist /fi "imagename eq mysqld.exe" 2>nul | find /i "mysqld.exe" >nul || echo [PERHATIAN] MySQL belum berjalan. Klik Start pada baris MySQL di XAMPP Control Panel.
start "Audio Forensic AI - Layanan Python" /min "%~dp0start-ai.bat"
start "Audio Forensic AI - Antrean" /min "%~dp0start-queue.bat"
start "Audio Forensic AI - Penjadwal" /min "%~dp0start-schedule.bat"
for %%F in ("%CD%") do set "FOLDER=%%~nxF"
echo Layanan Python, antrean, dan penjadwal dijalankan di jendela terpisah.
echo Alamat aplikasi bila folder ini berada di htdocs: http://localhost/%FOLDER%/
if not defined AFAI_YES start "" "http://localhost/%FOLDER%/"
exit /b 0
:fail
if not defined AFAI_YES pause
exit /b 1
