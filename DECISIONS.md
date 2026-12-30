# Keputusan teknis

**Laravel 13 dan PHP 8.3 ke atas.** Rencana awal memakai Laravel 12 agar cocok dengan XAMPP berisi PHP 8.2. Dasar itu keliru, karena XAMPP merilis paket PHP 8.3 sampai 8.6 pada [18 Desember 2026](https://www.apachefriends.org/blog/new_xampp_20261218.html), sedangkan dukungan keamanan PHP 8.2 [berakhir 31 Desember 2026](https://www.php.net/supported-versions.php). Laravel 13 mendapat perbaikan keamanan sampai [Maret 2028](https://laravel.com/docs/13.x/releases).

**Layanan Python terpisah.** Model AI memerlukan pustaka Python dan proses yang tetap memegang model di memori. Layanan ini hanya menerima lokasi salinan kerja yang dibuat Laravel, sehingga kesalahan di sisi analisis tidak dapat menyentuh berkas asli.

**faster-whisper small sebagai bawaan.** Model ini berjalan di CPU komputer biasa. Model lebih besar umumnya lebih teliti tetapi lebih lambat, sehingga pilihannya diserahkan kepada pengelola.

**sherpa-onnx, bukan pyannote.audio.** Pipeline pyannote.audio menuntut akun dan token Hugging Face. sherpa-onnx memakai model segmentasi pyannote dalam ONNX tanpa token dan tanpa PyTorch.

**Tidak ada model deteksi deepfake.** Model yang belum terbukti pada bahasa dan kanal rekaman yang relevan akan memberi angka yang tampak meyakinkan tanpa dasar. Fitur itu ditulis "Belum tersedia".

**Asisten mengutip, tidak mengarang.** Ringkasan dan kronologi disusun dari segmen yang ada dengan metode ekstraktif. Dengan begitu setiap kalimat dapat dilacak ke waktu sumbernya, dan rekaman tidak dikirim ke layanan luar.

**Antrean bekerja per langkah pendek.** Satu pekerjaan memeriksa kemajuan lalu menjadwalkan dirinya kembali. Rekaman panjang tidak terkena batas waktu pekerjaan, dan proses dapat dilanjutkan setelah komputer dimatikan.

**Database, bukan Redis.** Antrean, cache, dan sesi disimpan di MySQL karena XAMPP tidak menyertakan Redis.

**Relasi `restrict` dan berkas asli hanya-baca.** Menghapus pengguna atau kasus tidak boleh ikut menghapus barang bukti. Isi berkas hanya dapat dihapus melalui satu jalur yang memeriksa retensi, status kasus, dan penahanan hukum.

**Aset antarmuka disimpan di Git.** Pengguna XAMPP tidak perlu memasang Node.js.

**Lisensi MIT.** Lisensi ini sudah dipilih pemilik repositori dan selaras dengan dependensinya. Lihat [docs/licenses.md](docs/licenses.md).
