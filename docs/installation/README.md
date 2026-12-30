# Instalasi di Windows dengan XAMPP

Panduan ini ditulis untuk komputer Windows 10 atau 11 64-bit yang belum pernah dipasangi aplikasi serupa. Siapkan koneksi internet dan sekitar 5 GB ruang kosong, ditambah ruang untuk rekaman. Unduhan terbesarnya XAMPP, pustaka Python, dan model AI (sekitar 500 MB). Setelah terpasang, aplikasi dapat bekerja tanpa internet.

Pasang dan coba dulu di komputer yang tidak dapat diakses jaringan lain. Halaman instalasi terbuka bagi siapa pun yang dapat membuka alamat aplikasi sampai akun Super Admin selesai dibuat.

## Program yang dibutuhkan

| Program | Versi | Unduhan resmi |
| --- | --- | --- |
| XAMPP | PHP 8.4 (diuji dengan 8.4.29) | https://www.apachefriends.org/download.html |
| Composer | 2 | https://getcomposer.org/download/ |
| Python 64-bit | 3.14 disarankan; 3.12 dan 3.13 juga dapat dipakai | https://www.python.org/downloads/windows/ |
| FFmpeg | 6 atau lebih baru | https://ffmpeg.org/download.html |
| Git | Terbaru | https://git-scm.com/downloads/win |
| Visual C++ Redistributable x64 | Terbaru | https://learn.microsoft.com/cpp/windows/latest-supported-vc-redist |

Jangan memilih XAMPP dengan PHP 8.2. Aplikasi memerlukan PHP 8.3 ke atas, dan dukungan keamanan PHP 8.2 berakhir pada 31 Desember 2026 ([php.net](https://www.php.net/supported-versions.php)). Bila Anda masih memakai XAMPP 8.2.12 atau versi lama lain, cadangkan database dan folder `htdocs` lebih dahulu sebelum menggantinya. Jangan pula memilih Python 3.15, walaupun itu versi yang ditawarkan pertama di python.org, karena onnxruntime belum menyediakan paket Windows untuk versi tersebut.

Node.js tidak diperlukan. Berkas antarmuka yang sudah jadi disertakan di `public/build`.

## Langkah pemasangan

1. **XAMPP.** Jalankan pemasang dan biarkan lokasinya `C:\xampp`. Hindari `C:\Program Files`, sebab Windows membatasi penulisan di sana. Buka XAMPP Control Panel, lalu klik Start pada Apache dan MySQL. Keduanya harus berwarna hijau.

2. **Composer.** Jalankan `Composer-Setup.exe`. Ketika diminta memilih PHP, tunjuk `C:\xampp\php\php.exe`.

3. **Python.** Pilih "Windows installer (64-bit)" untuk seri 3.14, lalu centang "Add python.exe to PATH" sebelum menekan Install Now.

4. **FFmpeg.** Dari halaman unduhan resmi, ikuti tautan build untuk Windows, unduh arsip "release essentials", lalu ekstrak sampai berkas `C:\ffmpeg\bin\ffmpeg.exe` ada. Skrip instalasi mencari lokasi itu secara otomatis, jadi PATH tidak wajib diubah. Bila Anda ingin menambahkannya, buka Start, cari "Edit the system environment variables", pilih Environment Variables, lalu tambahkan `C:\ffmpeg\bin` ke Path.

5. **Kode aplikasi.** Buka Command Prompt dan jalankan perintah berikut. Selama kode belum digabungkan ke cabang utama, sebutkan cabangnya seperti pada contoh.

   ```bat
   cd /d C:\xampp\htdocs
   git clone -b claude/audio-forensic-ai https://github.com/bomoioi-hub/AUDIO_FORENSIC.git
   cd AUDIO_FORENSIC
   ```

6. **Pemasangan otomatis.** Jalankan `scripts\install.bat`. Skrip memeriksa versi PHP, menawarkan pengaktifan ekstensi `gd`, `intl`, dan `zip` (php.ini lama disalin lebih dahulu), memasang pustaka PHP, membuat `.env` beserta kunci dan token acak, mencari FFmpeg, membuat virtual environment Python, memasang pustakanya, lalu mengunduh model AI. Skrip aman diulang. Bila berhenti dengan tulisan [GAGAL], perbaiki sesuai pesannya dan jalankan lagi.

7. **Mulai ulang Apache** di XAMPP Control Panel agar ekstensi yang baru aktif terbaca.

8. **Nyalakan layanan.** Jalankan `scripts\start-system.bat`. Tiga jendela kecil akan terbuka untuk layanan Python, antrean, dan penjadwal. Biarkan ketiganya terbuka selama aplikasi dipakai. Peramban akan membuka `http://localhost/AUDIO_FORENSIC/`.

9. **Panduan di peramban.** Ikuti sebelas langkah yang tampil. Pada langkah Database, isi nama database, nama pengguna `root`, dan kata sandi kosong bila XAMPP masih memakai pengaturan bawaan. Database, tabel, dan data dasar dibuat otomatis, jadi Anda tidak perlu menjalankan migrasi atau membuka phpMyAdmin.

   ![Pemeriksaan kebutuhan sistem](../screenshots/instalasi-02.png)

   ![Pengisian database](../screenshots/instalasi-04.png)

   Pada langkah Super Admin, buat akun pengelola pertama. Tidak ada kata sandi bawaan. Simpan kata sandi itu di pengelola kata sandi.

   ![Pembuatan Super Admin](../screenshots/instalasi-09.png)

   Setelah langkah terakhir, halaman instalasi terkunci dan menjawab 404.

10. **Pemeriksaan akhir.** Jalankan `scripts\check-system.bat`. Bila semua baris menunjukkan OK, daftarkan satu rekaman uji dari folder `sample-data` melalui halaman depan dan tunggu sampai kemajuannya 100 persen.

## Memakai alamat audio-forensic-ai.test

Alamat `http://localhost/AUDIO_FORENSIC/` sudah berfungsi tanpa pengaturan tambahan. Bila Anda menginginkan alamat sendiri, tambahkan blok berikut di akhir `C:\xampp\apache\conf\extra\httpd-vhosts.conf`. DocumentRoot harus mengarah ke folder `public`.

```apache
<VirtualHost *:80>
    DocumentRoot "C:/xampp/htdocs"
    ServerName localhost
</VirtualHost>
<VirtualHost *:80>
    DocumentRoot "C:/xampp/htdocs/AUDIO_FORENSIC/public"
    ServerName audio-forensic-ai.test
    <Directory "C:/xampp/htdocs/AUDIO_FORENSIC/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Buka Notepad sebagai administrator, tambahkan baris `127.0.0.1 audio-forensic-ai.test` pada `C:\Windows\System32\drivers\etc\hosts`, ubah `APP_URL` di `.env` menjadi `http://audio-forensic-ai.test`, lalu mulai ulang Apache. APP_URL dipakai pada QR code dan tautan notifikasi.

## Pengaturan yang mungkin perlu diubah

Berkas `.env` di folder aplikasi memuat sambungan database, lokasi FFmpeg dan mysqldump, token internal, dan pengaturan email. Berkas ini memuat rahasia dan tidak boleh dibagikan atau diunggah ke GitHub. Pengaturan pemakaian sehari-hari, seperti model AI, batas unggahan, retensi, dan cadangan, diubah Super Admin melalui menu Pengaturan.

Halaman web mengunggah berkas dalam potongan 5 MB, sehingga nilai bawaan `upload_max_filesize` milik XAMPP sudah cukup untuk rekaman besar. Batas ukuran sebenarnya diatur di Pengaturan, bagian Registrasi dan unggahan.

Model lain dapat diunduh dengan perintah berikut dari folder aplikasi, kemudian dipilih di menu Pengaturan, Model AI. Model besar lebih lambat tanpa GPU.

```bat
cd python-service
.venv\Scripts\python.exe download_models.py --whisper medium
```

Mode GPU membutuhkan kartu NVIDIA beserta pustaka CUDA dan cuDNN yang sesuai dengan CTranslate2, seperti dijelaskan pada [dokumentasi faster-whisper](https://github.com/SYSTRAN/faster-whisper#gpu). Mode ini tersedia di kode, tetapi belum pernah kami uji pada perangkat nyata.

## Memasang secara manual

Langkah yang dikerjakan `install.bat` dapat dijalankan satu per satu dari folder aplikasi. Cara ini berguna untuk pengembang dan untuk sistem selain Windows.

```bat
composer install
php artisan afai:prepare
php artisan migrate --seed
py -3.14 -m venv python-service\.venv
python-service\.venv\Scripts\python.exe -m pip install -r python-service\requirements.txt
cd python-service
.venv\Scripts\python.exe download_models.py --whisper small
cd ..
npm install
npm run build
```

Perintah `afai:prepare` membuat `.env`, APP_KEY, dan token internal. `migrate --seed` membutuhkan database yang sudah dibuat dan data sambungannya di `.env`. Panduan di peramban mengerjakan bagian itu bila Anda melewatinya. Dua perintah npm hanya diperlukan bila Anda mengubah berkas di `resources`.

## Data demonstrasi

Data demo berisi 9 akun, 5 kasus, 10 barang bukti bersuara sintetis, dan satu laporan terbit. Data ini ditolak pada lingkungan production, yaitu keadaan bawaan setelah instalasi, supaya tidak tercampur dengan perkara nyata. Pakailah salinan aplikasi terpisah dengan database terpisah, ubah `APP_ENV=local` pada `.env` salinan itu, pastikan layanan Python menyala, lalu jalankan:

```bat
set DEMO_PASSWORD=isi-kata-sandi-anda
php artisan db:seed --class=DemoSeeder
```

Bila DEMO_PASSWORD tidak diisi, kata sandi acak dibuat dan ditampilkan sekali di layar.

## Pemecahan masalah

**Apache tidak mau menyala.** Port 80 biasanya sudah dipakai IIS, Skype lama, atau layanan lain. Klik Netstat pada XAMPP Control Panel untuk melihat pemakainya. Hentikan layanan itu, atau ubah `Listen 80` menjadi `Listen 8080` di `httpd.conf` dan buka aplikasi dengan `http://localhost:8080/AUDIO_FORENSIC/`.

**MySQL tidak mau menyala.** Periksa apakah ada MySQL lain yang memakai port 3306. Jangan menghapus isi folder `C:\xampp\mysql\data`, karena di sanalah seluruh database berada.

**"Your lock file does not contain a compatible set of packages".** Composer memakai PHP yang berbeda atau ekstensinya belum aktif. Jalankan ulang `scripts\install.bat`, yang memaksa Composer memakai PHP dari XAMPP.

**Python tidak ditemukan padahal sudah dipasang.** Tutup dan buka ulang Command Prompt, lalu periksa dengan `py --list`. Pastikan ada versi 3.12, 3.13, atau 3.14 yang 64-bit.

**"DLL load failed" saat layanan Python dinyalakan.** Pasang Visual C++ Redistributable x64 dari tautan di atas, lalu mulai ulang Windows.

**Layanan Python berstatus terputus.** Buka jendela "Layanan Python" dan baca pesan terakhirnya. Bila port 8100 sudah dipakai program lain, ubah `AFAI_PORT` di `python-service\.env` dan `AFAI_SERVICE_URL` di `.env` ke angka yang sama.

**Kemajuan tidak bergerak.** Jendela "Antrean" harus terbuka. Bila baru saja ditutup, jalankan `scripts\start-queue.bat`. Pekerjaan yang tertunda dilanjutkan otomatis, dan yang gagal dapat dilanjutkan dari menu Proses AI.

**Halaman menampilkan 404 kecuali halaman depan.** Modul `mod_rewrite` atau `AllowOverride All` belum aktif di Apache. Pada XAMPP bawaan keduanya sudah aktif untuk `htdocs`.

**Cadangan gagal.** Isi `AFAI_MYSQLDUMP=C:/xampp/mysql/bin/mysqldump.exe` dan `AFAI_MYSQL=C:/xampp/mysql/bin/mysql.exe` pada `.env`.

**Lupa kata sandi Super Admin.** Jalankan `C:\xampp\php\php.exe artisan afai:recover-admin` dari folder aplikasi. Tindakan ini tercatat di audit log.

Catatan kesalahan aplikasi ada di `storage\logs`.

## Sebelum dipakai lebih dari satu komputer

Pembuat XAMPP menyatakan paketnya ditujukan untuk pengembangan, bukan produksi, dan bahwa akun root MySQL tidak berkata sandi ([Apache Friends](https://www.apachefriends.org/faq_windows.html)). Bila aplikasi akan dibuka melalui jaringan, beri kata sandi pada root, buat pengguna MySQL khusus untuk aplikasi, pasang HTTPS, setel `SESSION_SECURE_COOKIE=true`, batasi phpMyAdmin, dan perbarui PHP secara berkala. Uraiannya ada di [SECURITY.md](../../SECURITY.md) dan [buku manual administrator](../administrator-manual/README.md). Untuk perkara nyata, sebaiknya libatkan pengelola server yang berpengalaman.
