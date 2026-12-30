@echo off
setlocal EnableExtensions
title Instalasi Audio Forensic AI
call "%~dp0_env.bat" || goto :fail
echo.
echo   AUDIO FORENSIC AI - INSTALASI
echo   Folder: %CD%
echo   Skrip ini aman dijalankan berulang. Tidak ada data atau pengaturan lama yang dihapus.
echo.

echo [1/7] Memeriksa PHP
"%PHP%" -r "echo '      PHP '.PHP_VERSION.PHP_EOL; exit(PHP_VERSION_ID < 80300 ? 1 : 0);"
if errorlevel 1 (
  echo [GAGAL] Diperlukan PHP 8.3 atau lebih baru. Pasang XAMPP 8.4 dari apachefriends.org.
  goto :fail
)
"%PHP%" scripts\php-extensions.php
if not errorlevel 1 goto :ext_ok
if defined AFAI_YES goto :ext_fix
set "JAWAB="
set /p "JAWAB=      Aktifkan otomatis di php.ini? Salinan php.ini dibuat lebih dahulu. [y/T] "
if /i not "%JAWAB%"=="y" (
  echo [GAGAL] Aktifkan ekstensi di atas pada php.ini, lalu jalankan skrip ini kembali.
  goto :fail
)
:ext_fix
"%PHP%" scripts\php-extensions.php --enable
if errorlevel 1 goto :fail
"%PHP%" scripts\php-extensions.php
if errorlevel 1 goto :fail
echo       Mulai ulang Apache di XAMPP Control Panel agar perubahan php.ini berlaku.
:ext_ok

echo [2/7] Memasang pustaka PHP
if exist vendor\autoload.php if not defined AFAI_YES (
  echo       Folder vendor sudah ada. Hapus folder itu bila ingin memasang ulang.
  goto :composer_ok
)
set "COMPOSER_CMD="
if exist composer.phar set COMPOSER_CMD="%PHP%" composer.phar
if not defined COMPOSER_CMD for /f "delims=" %%C in ('where composer.bat 2^>nul') do if not defined COMPOSER_CMD set COMPOSER_CMD=call "%%C"
if not defined COMPOSER_CMD (
  echo [GAGAL] Composer tidak ditemukan. Unduh dari https://getcomposer.org/download/ lalu jalankan skrip ini kembali.
  goto :fail
)
%COMPOSER_CMD% install --no-dev --optimize-autoloader --no-interaction
if errorlevel 1 (
  echo [GAGAL] Composer gagal. Baca pesan di atas, umumnya koneksi internet atau ekstensi PHP yang belum aktif.
  goto :fail
)
:composer_ok

echo [3/7] Menyiapkan konfigurasi
"%PHP%" artisan afai:prepare
if errorlevel 2 (
  echo [PERHATIAN] Ada program yang belum ditemukan. FFmpeg wajib untuk menerima audio.
  echo             Unduh FFmpeg dari tautan resmi https://ffmpeg.org/download.html lalu ekstrak sehingga ada C:\ffmpeg\bin\ffmpeg.exe
  echo             dan jalankan skrip ini kembali.
  goto :fail
)
if errorlevel 1 goto :fail

echo [4/7] Memeriksa Python
if exist "%VENV%" goto :venv_ok
set "PY="
for %%V in (3.14 3.13 3.12) do if not defined PY (
  py -%%V -c "import sys" >nul 2>nul && set "PY=py -%%V"
)
if not defined PY python -c "import sys; sys.exit(not (3,12) <= sys.version_info[:2] <= (3,14))" >nul 2>nul && set "PY=python"
if not defined PY (
  echo [GAGAL] Python 3.12, 3.13, atau 3.14 64-bit tidak ditemukan. Python 3.15 belum didukung pustaka AI.
  echo         Unduh Python 3.14 dari https://www.python.org/downloads/windows/
  goto :fail
)
%PY% --version
%PY% -m venv python-service\.venv
if errorlevel 1 (
  echo [GAGAL] Virtual environment tidak dapat dibuat.
  goto :fail
)
:venv_ok

echo [5/7] Memasang pustaka Python. Langkah ini dapat memakan waktu beberapa menit.
"%VENV%" -m pip install --disable-pip-version-check -r python-service\requirements.txt
if errorlevel 1 (
  echo [GAGAL] pip gagal. Periksa koneksi internet dan pastikan Python yang dipakai 64-bit.
  goto :fail
)

echo [6/7] Mengunduh model AI
if defined AFAI_SKIP_MODELS (
  echo       Dilewati atas permintaan AFAI_SKIP_MODELS.
  goto :models_ok
)
pushd python-service
"%~dp0..\%VENV%" download_models.py --whisper small
set "RC=%ERRORLEVEL%"
popd
if not "%RC%"=="0" (
  echo [GAGAL] Model tidak dapat diunduh. Jalankan kembali skrip ini saat internet tersedia. Unduhan yang sudah selesai tidak diulang.
  goto :fail
)
:models_ok

echo [7/7] Merapikan cache
"%PHP%" artisan optimize:clear >nul
echo.
echo   Instalasi program selesai. Langkah berikutnya:
echo   1. Jalankan Apache dan MySQL di XAMPP Control Panel.
echo   2. Jalankan scripts\start-system.bat
echo   3. Buka alamat aplikasi. Panduan instalasi akan muncul untuk membuat database dan akun Super Admin.
echo.
if not defined AFAI_YES pause
exit /b 0

:fail
echo.
echo   Instalasi berhenti sebelum selesai. Perbaiki pesan [GAGAL] di atas, lalu jalankan kembali skrip ini.
if not defined AFAI_YES pause
exit /b 1
