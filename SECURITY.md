# Keamanan

## Melaporkan celah

Jangan membuka issue publik untuk celah keamanan. Gunakan fitur [Report a vulnerability](https://github.com/bomoioi-hub/AUDIO_FORENSIC/security/advisories/new) di tab Security repositori ini, dan sertakan langkah untuk mengulanginya. Jangan melampirkan rekaman atau data orang sungguhan. Bila halaman itu belum aktif, pemilik repositori perlu menyalakan Private vulnerability reporting di Settings.

## Yang sudah dijaga aplikasi

Barang bukti, laporan, dan cadangan berada di luar folder publik dan hanya keluar melalui controller yang memeriksa hak akses. Bila seluruh proyek diletakkan di `htdocs`, berkas `.htaccess` di akar mengalihkan semua permintaan ke folder `public`, sehingga `.env`, `.git`, dan `storage` tidak dapat dibuka. Perlindungan itu bergantung pada Apache dengan `mod_rewrite`. Pada server web lain, arahkan document root langsung ke `public`.

Unggahan dinilai dari isinya. Ekstensi harus termasuk daftar yang diizinkan, FFprobe harus mengenali aliran audio, dan FFmpeg harus dapat mendekodenya. Berkas disimpan dengan nama acak. FFmpeg, FFprobe, dan mysqldump dipanggil dengan daftar argumen tanpa shell.

Kata sandi memakai bcrypt. Kode akses pemohon dan token API disimpan sebagai hash. Rahasia verifikasi dua langkah dan sesi dienkripsi. Percobaan login, kode akses, dan registrasi dibatasi. Sesi disimpan sebagai JSON dan cache tidak mendeserialisasi objek PHP. Content Security Policy hanya mengizinkan skrip dari aplikasi sendiri. Audit log menyaring kata sandi, kode akses, dan token sebelum menulis.

Layanan Python hanya mendengarkan di 127.0.0.1, menuntut token internal, dan hanya melihat folder salinan kerja. Rekaman tidak dikirim ke layanan luar. Satu-satunya sambungan keluar adalah unduhan model dari Hugging Face saat pemasangan atau ketika model baru dipilih.

## Yang tetap menjadi tanggung jawab pengelola

XAMPP dinyatakan pembuatnya bukan untuk produksi ([Apache Friends](https://www.apachefriends.org/faq_windows.html)), dan akun root MySQL bawaannya tidak berkata sandi. Sebelum aplikasi dapat diakses dari jaringan, beri kata sandi pada root, buat pengguna MySQL yang hanya berhak atas database aplikasi, aktifkan HTTPS dan `SESSION_SECURE_COOKIE=true`, tutup phpMyAdmin dari luar, dan wajibkan verifikasi dua langkah. Aktifkan enkripsi disk (BitLocker) karena berkas asli tidak dienkripsi oleh aplikasi. Perbarui XAMPP saat ada rilis keamanan PHP.

Rantai hash pada audit log dan chain of custody mendeteksi perubahan, tetapi tidak menghalangi seseorang yang menguasai server untuk menyusun ulang seluruhnya. Simpan cadangan pada pihak yang berbeda.

Jangan pernah memasukkan `.env`, rekaman, cadangan, atau ekspor database ke Git. Bila `.env` terlanjur bocor, ganti kata sandi database, `AFAI_INTERNAL_TOKEN` di kedua berkas `.env`, dan kata sandi email. Mengganti `APP_KEY` membuat rahasia dua langkah yang tersimpan tidak terbaca, sehingga setiap petugas harus mendaftarkan autentikatornya kembali.

## Yang belum dilakukan

Belum ada uji penetrasi oleh pihak ketiga. Pengujian yang ada mencakup hak akses, unggahan palsu, manipulasi path, dan pembatasan percobaan.

Dependensi diperiksa pada 30 Desember 2026. `composer audit` dan `npm audit` tidak menemukan celah. `pip-audit` menemukan satu, yaitu [CVE-2026-137940](https://osv.dev/vulnerability/GHSA-rr9w-vmjp-9cg9) pada Pillow 13.0.0, yang ikut terpasang melalui matplotlib dan belum memiliki versi perbaikan. Celah itu membutuhkan gambar TIFF buatan yang diolah dengan modul ImageMath. Layanan Python tidak membuka gambar dari pengguna dan tidak memakai modul itu, sehingga jalur serangannya tidak tersedia. Pasang versi baru begitu dirilis, dan ulangi ketiga pemeriksaan ini secara berkala.
