# Berkontribusi

Siapkan lingkungan pengembangan mengikuti [panduan instalasi](docs/installation/README.md), lalu jalankan `composer install` tanpa `--no-dev`. Untuk mengubah tampilan diperlukan Node.js, dengan `npm ci` dan `npm run build`. Hasil di `public/build` ikut disimpan ke Git agar pengguna XAMPP tidak memerlukan Node.js.

Buat cabang dari `main` dan kirim pull request yang menjelaskan masalah, perubahan, dan cara mengujinya. Sebelum mengirim, jalankan `vendor/bin/pint --test`, `vendor/bin/phpunit`, dan `python -m pytest` dari folder `python-service`. Sertakan pengujian untuk perilaku baru. Tulis antarmuka dan dokumentasi dalam bahasa Indonesia.

Beberapa aturan tidak dapat ditawar karena menyangkut kelayakan pemeriksaan. Berkas asli tidak boleh diubah. Catatan audit dan chain of custody hanya boleh ditambah. Relasi database memakai `restrict`, bukan cascade delete. Setiap analisis baru harus menyebut metode, parameter, dan keterbatasannya, memakai kata "indikasi" dan bukan putusan, serta tidak menampilkan angka keyakinan yang tidak berasal dari model. Perintah sistem dipanggil dengan daftar argumen tanpa shell.

Jangan menyertakan rekaman orang sungguhan, data pribadi, kata sandi, token, `.env`, atau bobot model. Untuk bahan uji, buat suara sintetis dengan `sample-data/generate.py`. Model AI baru wajib disertai tautan sumber, lisensi, dan hasil ukur yang dapat diulang. Celah keamanan dilaporkan melalui cara di [SECURITY.md](SECURITY.md).
