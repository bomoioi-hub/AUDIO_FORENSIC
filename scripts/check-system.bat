@echo off
setlocal
title Pemeriksaan Audio Forensic AI
call "%~dp0_env.bat" || goto :fail
set "RC=0"
"%PHP%" -r "echo 'PHP        '.PHP_VERSION.PHP_EOL;"
"%PHP%" scripts\php-extensions.php || set "RC=1"
if exist "%VENV%" ("%VENV%" --version) else (
  echo [GAGAL] Virtual environment Python belum ada. Jalankan scripts\install.bat.
  set "RC=1"
)
if exist vendor\autoload.php (
  "%PHP%" artisan afai:health || set "RC=1"
) else (
  echo [GAGAL] Pustaka PHP belum terpasang. Jalankan scripts\install.bat.
  set "RC=1"
)
echo.
if "%RC%"=="0" (echo Semua layanan utama tersambung.) else echo Ada bagian yang perlu diperbaiki. Lihat docs\installation, bagian pemecahan masalah.
if not defined AFAI_YES pause
exit /b %RC%
:fail
if not defined AFAI_YES pause
exit /b 1
