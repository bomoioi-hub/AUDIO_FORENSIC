@echo off
setlocal
title Cadangan Audio Forensic AI
call "%~dp0_env.bat" || goto :fail
set "OPSI="
if /i "%~1"=="--evidence" set "OPSI=--evidence"
if not defined AFAI_YES if not defined OPSI (
  set /p "JAWAB=Sertakan berkas barang bukti? Ukuran cadangan akan jauh lebih besar. [y/T] "
)
if /i "%JAWAB%"=="y" set "OPSI=--evidence"
"%PHP%" artisan afai:backup %OPSI%
if errorlevel 1 (
  echo [GAGAL] Cadangan tidak selesai. Pastikan MySQL berjalan dan AFAI_MYSQLDUMP di .env benar.
  goto :fail
)
echo Salin berkas itu ke media lain. Cadangan pada komputer yang sama tidak melindungi dari kerusakan disk.
echo Pemulihan dilakukan oleh Super Admin melalui menu Cadangan.
if not defined AFAI_YES pause
exit /b 0
:fail
if not defined AFAI_YES pause
exit /b 1
