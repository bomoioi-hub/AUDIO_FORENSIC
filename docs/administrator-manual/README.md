# Buku manual administrator

Buku ini terbagi dua. Bagian pertama untuk Admin yang mengurus registrasi, kasus, dan barang bukti. Bagian kedua untuk Super Admin yang mengurus pengguna, pengaturan, cadangan, dan keamanan. Pemasangan dijelaskan di [panduan instalasi](../installation/README.md).

## Bagian 1. Admin

### Registrasi dan kode akses

Menu **Registrasi** memuat seluruh pendaftaran. Buka nomornya untuk melihat identitas, persetujuan yang diberikan, dan berkasnya. Bila pemohon kehilangan kode akses, pastikan identitasnya di luar aplikasi, lalu tekan **Terbitkan kode baru**. Kode lama langsung mati dan tindakan itu tercatat.

![Rincian registrasi](../screenshots/admin-03-detail-registrasi.png)

### Mengelola kasus

Setiap registrasi menjadi satu kasus. Setelah proses AI selesai, statusnya berubah menjadi Menunggu pemeriksa. Buka kasus, pilih tab **Petugas**, dan tugaskan satu pemeriksa utama serta satu reviewer yang berbeda orang. Tanpa penugasan, pemeriksa tidak dapat melihat kasus.

![Rincian kasus](../screenshots/admin-05-detail-kasus.png)

Tombol **Ubah** mengatur judul, kerahasiaan, prioritas, dan tanggal. Status sebagian besar bergerak otomatis mengikuti pekerjaan. Admin dapat menolak kasus, mengarsipkan kasus yang selesai, atau mengaktifkannya kembali. Setiap perpindahan tampil di tab Timeline.

Hasil terbuka bagi pemohon secara otomatis ketika laporan terbit. Tombol **Buka hasil bagi pemohon** dan **Tutup hasil bagi pemohon** dipakai bila akses itu perlu diatur berbeda, misalnya ketika laporan dicabut.

### Chain of custody

Penyerahan media, pemindahan tempat penyimpanan, dan pengembalian barang bukti fisik terjadi di luar aplikasi dan harus dicatat sendiri di tab **Chain of custody** pada halaman kasus. Isi siapa yang menyerahkan dan siapa yang menerima. Catatan tidak dapat disunting. Bila keliru, buat catatan koreksi yang merujuk catatan lama.

### Proses AI yang gagal

Menu **Proses AI** menampilkan antrean dan penyebab kegagalan. Setelah penyebabnya diatasi, tekan **Lanjutkan**, dan pekerjaan berjalan lagi dari tahap yang gagal. Proses yang berjalan dapat dibatalkan.

![Proses AI](../screenshots/admin-07-proses-ai.png)

### Permintaan privasi

Menu **Permintaan privasi** memuat permintaan akses, koreksi, dan penghapusan dari pemohon. Tulis jawaban yang menjelaskan keputusan dan alasannya, karena jawaban itu dibaca pemohon. Aplikasi tidak menghapus apa pun secara otomatis.

### Mencabut laporan

Laporan terbit yang ternyata keliru dapat dicabut dari halaman laporan dengan alasan tertulis. Berkasnya tetap tersimpan, halaman verifikasi menampilkan status dicabut, dan akses pemohon ditutup. Pemeriksa kemudian menyusun laporan baru.

## Bagian 2. Super Admin

### Pengguna dan peran

Buat akun di menu **Pengguna**, satu akun untuk satu orang. Berikan peran sesempit mungkin. Akun tidak dihapus, melainkan dinonaktifkan, agar riwayat pemeriksaan tetap merujuk orang yang benar. Bila seseorang kehilangan ponselnya, verifikasi dua langkah dapat dinonaktifkan dari halaman akun tersebut.

![Pengguna](../screenshots/super-01-pengguna.png)

| Peran | Tugas pokok |
| --- | --- |
| Super Admin | Seluruh konfigurasi, pengguna, cadangan, dan audit |
| Admin | Registrasi, kasus, barang bukti, penugasan, pencabutan laporan |
| Pemeriksa Forensik | Memeriksa kasus yang ditugaskan dan menyusun laporan |
| Reviewer | Meninjau laporan kasus yang ditugaskan |
| Pimpinan | Persetujuan akhir dan penerbitan |
| Pemohon | Melihat pemeriksaan miliknya. Akun ini opsional |

Permission setiap peran dapat diubah di menu **Role dan permission**. Pemisahan tugas antara penyusun, reviewer, dan pimpinan dijaga oleh kode dan tidak hilang walaupun satu orang diberi beberapa peran.

### Pengaturan

Menu **Pengaturan** terbagi menurut topik. Isi identitas instansi, logo, dan nama pimpinan terlebih dahulu, sebab data itu tercetak di laporan.

![Identitas instansi](../screenshots/super-05-instansi.png)

Pada Konfigurasi AI, model small adalah titik awal yang wajar untuk komputer tanpa GPU. Pilih mode Low Memory bila memori terbatas. Bahasa bawaan adalah Indonesia. Pada bagian Keamanan, wajibkan verifikasi dua langkah untuk petugas sebelum aplikasi dipakai pada perkara nyata.

![Konfigurasi AI](../screenshots/super-04-pengaturan-ai.png)

Halaman **Sistem** menguji sambungan ke Python, database, FFmpeg, penyimpanan, dan antrean, serta menampilkan versi yang terpasang.

![Sistem](../screenshots/super-07-sistem.png)

### Retensi dan penghapusan

Masa simpan bawaan adalah 1.825 hari sejak registrasi. Itu angka awal yang netral, bukan ketentuan hukum, jadi sesuaikan dengan aturan instansi Anda. Tidak ada penghapusan otomatis. Perintah `php artisan afai:retention` menampilkan barang bukti yang sudah melewati masa simpan.

Isi berkas hanya dapat dihapus bila masa simpannya habis, kasusnya sudah diarsipkan atau ditolak, dan tidak ada penahanan hukum. Aktifkan **Penahanan hukum** pada tab Informasi barang bukti untuk rekaman yang masih menjadi sengketa. Setelah isi dihapus, hash dan catatannya tetap tersimpan.

### Audit log

Menu **Audit log** mencatat login, perubahan data, akses barang bukti, dan perubahan pengaturan. Tombol verifikasi memeriksa apakah rantai catatan masih utuh. Lakukan ini secara berkala, dan selalu sebelum sebuah laporan dipersoalkan.

![Audit log](../screenshots/super-09-audit.png)

### Mencadangkan

Cadangan dibuat setiap hari pukul 01.00 bila jendela penjadwal terbuka, dan dapat dibuat kapan saja dari menu **Cadangan** atau dengan `scripts\backup.bat`. Arsip memuat database, laporan, dan aset instansi. Barang bukti hanya ikut bila dipilih, karena ukurannya besar. Bila Anda tidak menyertakannya, cadangkan folder `storage\app\private\evidence` dengan cara lain.

![Cadangan](../screenshots/super-10-cadangan.png)

Isi `AFAI_BACKUP_PASSWORD` di `.env` agar arsip dienkripsi, dan simpan kata sandinya di tempat lain. Tanpa kata sandi itu arsip tidak dapat dipulihkan. Simpan pula salinan `.env`, terutama `APP_KEY`, karena rahasia verifikasi dua langkah dan pengaturan terenkripsi tidak dapat dibaca tanpa kunci tersebut. Pindahkan arsip ke media lain. Cadangan di komputer yang sama ikut hilang bila disknya rusak.

### Memulihkan

1. Hentikan jendela antrean dan pastikan tidak ada petugas yang sedang bekerja.
2. Buka menu **Cadangan**, pilih arsip, lalu tekan **Verifikasi**. Aplikasi memeriksa checksum arsip dan setiap berkas di dalamnya.
3. Tekan **Pulihkan** dan ikuti konfirmasinya. Aplikasi membuat cadangan pengaman lebih dahulu. Barang bukti yang sudah ada tidak ditimpa.
4. Baca ringkasan setelah pemulihan. Aplikasi menghitung ulang hash seluruh barang bukti dan memeriksa rantai catatan.
5. Nyalakan kembali antrean.

Database kembali ke keadaan saat arsip dibuat, sehingga pekerjaan sesudahnya hilang dari database. Cobalah pemulihan di komputer lain setidaknya sekali sebelum Anda benar-benar membutuhkannya.

### Memulihkan di komputer lain

Cara ini dipakai bila komputer lama rusak atau diganti. Pasang aplikasi di komputer baru sampai panduan di peramban selesai. Salin nilai `APP_KEY` dan `AFAI_BACKUP_PASSWORD` dari `.env` lama ke `.env` baru, lalu jalankan perintah berikut dari folder aplikasi dengan lokasi arsip Anda.

```bat
C:\xampp\php\php.exe artisan afai:restore D:\cadangan\afai-20261230-010000-abc123.zip
```

Perintah itu memeriksa keutuhan arsip, meminta Anda mengetik PULIHKAN, membuat cadangan pengaman, lalu memulihkan. Setelah selesai, masuk dengan akun dari komputer lama. Bila arsip dibuat tanpa barang bukti, salin juga folder `storage\app\private\evidence` lama, lalu jalankan `php artisan afai:integrity`.

### Memperbarui aplikasi

Buat cadangan, tutup ketiga jendela layanan, jalankan perintah di bawah, lalu jalankan `scripts\start-system.bat`.

```bat
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
python-service\.venv\Scripts\python.exe -m pip install -r python-service\requirements.txt
```

Perbarui XAMPP ketika ada rilis keamanan PHP. Rilis 18 Desember 2026, misalnya, memperbaiki sejumlah celah PHP yang dinilai kritis ([Apache Friends](https://www.apachefriends.org/blog/new_xampp_20261218.html)).

### Perintah untuk pengelola server

| Perintah | Kegunaan |
| --- | --- |
| `php artisan afai:health` | Memeriksa semua layanan |
| `php artisan afai:integrity` | Menghitung ulang hash barang bukti dan memeriksa rantai catatan |
| `php artisan afai:backup --evidence` | Mencadangkan beserta barang bukti |
| `php artisan afai:restore <arsip>` | Memulihkan arsip, termasuk dari komputer lain |
| `php artisan afai:retention` | Daftar barang bukti yang melewati masa simpan |
| `php artisan afai:recover-admin` | Mengganti kata sandi Super Admin yang terlupa |
| `php artisan queue:failed` | Pekerjaan antrean yang gagal |
