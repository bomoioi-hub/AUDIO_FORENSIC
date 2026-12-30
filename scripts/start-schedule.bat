@echo off
setlocal
title Audio Forensic AI - Penjadwal
call "%~dp0_env.bat" || goto :fail
:wait
if not exist storage\app\installed.json (
  timeout /t 5 /nobreak >nul
  goto :wait
)
echo Penjadwal berjalan: pemeriksaan layanan, pembersihan unggahan tidak selesai, dan cadangan berkala bila diaktifkan.
:loop
"%PHP%" artisan schedule:work
timeout /t 5 /nobreak >nul
goto :loop
:fail
if not defined AFAI_YES pause
exit /b 1
