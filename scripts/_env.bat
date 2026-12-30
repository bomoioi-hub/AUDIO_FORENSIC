@echo off
rem Dipanggil skrip lain: menentukan folder proyek dan mencari PHP. Isi AFAI_PHP bila PHP berada di lokasi lain.
chcp 65001 >nul
cd /d "%~dp0.."
set "PHP="
if defined AFAI_PHP if exist "%AFAI_PHP%" set "PHP=%AFAI_PHP%"
if not defined PHP if exist "%~dp0..\..\..\php\php.exe" set "PHP=%~dp0..\..\..\php\php.exe"
if not defined PHP for %%D in (C D E) do if not defined PHP if exist "%%D:\xampp\php\php.exe" set "PHP=%%D:\xampp\php\php.exe"
if not defined PHP for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP set "PHP=%%P"
if not defined PHP (
  echo [GAGAL] PHP tidak ditemukan. Pasang XAMPP dengan PHP 8.3 atau lebih baru, atau isi AFAI_PHP dengan lokasi php.exe.
  exit /b 1
)
rem Composer memanggil "php" lewat PATH. Dahulukan PHP yang dipilih agar versi dan ekstensinya sama.
for %%I in ("%PHP%") do set "PATH=%%~dpI;%PATH%"
set "VENV=python-service\.venv\Scripts\python.exe"
exit /b 0
