@echo off
setlocal
title Audio Forensic AI - Antrean
call "%~dp0_env.bat" || goto :fail
if not exist vendor\autoload.php (
  echo [GAGAL] Pustaka PHP belum terpasang. Jalankan scripts\install.bat lebih dahulu.
  goto :fail
)
if not exist storage\app\installed.json (
  echo Aplikasi belum diinstal lewat browser. Menunggu panduan instalasi selesai...
)
:wait
if not exist storage\app\installed.json (
  timeout /t 5 /nobreak >nul
  goto :wait
)
echo Pekerja antrean berjalan. Tutup jendela ini untuk berhenti.
:loop
"%PHP%" artisan queue:work --sleep=1 --tries=3 --max-time=3600 --memory=512
timeout /t 3 /nobreak >nul
goto :loop
:fail
if not defined AFAI_YES pause
exit /b 1
