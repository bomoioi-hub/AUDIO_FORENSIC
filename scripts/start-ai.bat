@echo off
setlocal
title Audio Forensic AI - Layanan Python
call "%~dp0_env.bat" || goto :fail
if not exist "%VENV%" (
  echo [GAGAL] Virtual environment belum ada. Jalankan scripts\install.bat lebih dahulu.
  goto :fail
)
if not exist python-service\.env (
  echo [GAGAL] python-service\.env belum ada. Jalankan scripts\install.bat lebih dahulu.
  goto :fail
)
echo Layanan Python berjalan di 127.0.0.1 dan tidak dapat dibuka dari komputer lain. Tutup jendela ini untuk berhenti.
cd python-service
.venv\Scripts\python.exe main.py
echo.
echo Layanan Python berhenti dengan kode %ERRORLEVEL%. Bila tertulis alamat sudah dipakai, layanan kemungkinan sudah berjalan di jendela lain.
:fail
if not defined AFAI_YES pause
exit /b 1
