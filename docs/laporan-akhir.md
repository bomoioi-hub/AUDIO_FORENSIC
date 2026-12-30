# Laporan akhir pembangunan

30 Desember 2026. Dokumen ini menjawab sembilan belas butir penutup pada spesifikasi.

## 1. Fitur yang selesai

Semua fitur dalam daftar periksa bagian 58 sudah dibuat dan diuji. Pengecualiannya satu, yaitu deteksi suara sintetis. Aplikasi menampilkannya sebagai "Belum tersedia" karena belum ada model yang ketepatannya saya buktikan untuk rekaman berbahasa Indonesia. Rincian fitur ada di [README](../README.md).

## 2. Struktur folder

`app`, `config`, `database`, `resources`, `routes`, dan `public` berisi aplikasi Laravel. `python-service` berisi layanan AI, `scripts` berisi skrip Windows, `sample-data` berisi audio sintetis, `tests` berisi pengujian, dan `docs` berisi dokumentasi. Barang bukti, salinan kerja, laporan, dan cadangan berada di `storage/app/private`, di luar jangkauan peramban.

## 3. Pemasangan

Pasang XAMPP 8.4.29, Python 3.14, FFmpeg, Composer, dan Git, lalu jalankan perintah berikut. Langkah lengkapnya ada di [panduan instalasi](installation/README.md). Selama kode belum digabungkan ke `main`, opsi `-b` wajib dipakai.

```bat
cd C:\xampp\htdocs
git clone -b claude/audio-forensic-ai https://github.com/bomoioi-hub/AUDIO_FORENSIC.git audio-forensic-ai
cd audio-forensic-ai
scripts\install.bat
```

## 4 sampai 6. Menjalankan aplikasi, layanan AI, dan antrean

Nyalakan Apache dan MySQL di XAMPP Control Panel, lalu jalankan `scripts\start-system.bat`. Skrip itu membuka layanan AI, antrean, dan penjadwal di tiga jendela yang harus tetap terbuka. Masing-masing juga dapat dijalankan sendiri dengan `start-ai.bat`, `start-queue.bat`, dan `start-schedule.bat`. Alamat aplikasinya `http://localhost/audio-forensic-ai/`.

## 7 dan 8. Database dan Super Admin

Saat pertama dibuka, aplikasi menampilkan panduan pemasangan. Panduan itu meminta data sambungan MySQL, membuat database beserta tabelnya, lalu meminta nama, email, dan kata sandi Super Admin. Tidak ada kata sandi bawaan. Kata sandi yang terlupa diganti dengan `php artisan afai:recover-admin`.

## 9 sampai 13. Dari registrasi sampai laporan

Pemohon menekan **Mulai pemeriksaan audio**, mengisi nama dan institusi, mengunggah MP3, menyetujui tiga pernyataan, lalu menekan **Mulai proses forensik**. Pemeriksaan otomatis berjalan sendiri. Admin menugaskan pemeriksa dan reviewer, pemeriksa mengoreksi hasil dan menyusun laporan, reviewer meninjau, dan pimpinan menerbitkan. Setelah itu pemohon melihat hasil dan mengunduh PDF melalui menu **Status** dengan nomor registrasi dan kode aksesnya. Gambar setiap langkah ada di [buku manual pengguna](user-manual/README.md).

## 14. Hasil pengujian

PHPUnit menjalankan 63 pengujian dan pytest 49 pengujian. Seluruhnya lulus di GitHub Actions pada PHP 8.3, 8.4, dan 8.5. Pemasangan dan alur dari registrasi MP3 sampai ekspor juga [lulus di Windows](https://github.com/bomoioi-hub/AUDIO_FORENSIC/actions/runs/52741538564) dengan XAMPP 8.4.29. Daftar lengkapnya ada di [PROJECT_STATUS.md](../PROJECT_STATUS.md).

Pada suara sintetis yang bersih, model small salah pada 17,4 persen kata. Pada derau 10 dB angkanya naik menjadi 35,8 persen ([evaluasi](evaluation/README.md)). Karena itu transkripsi harus didengarkan ulang dan tidak boleh dikutip langsung.

## 15. Keterbatasan

Ketepatan pada suara manusia, bahasa daerah, dan rekaman lapangan belum diukur. GPU, rekaman berjam-jam, dan model selain small belum diuji. Dari 50 penghapusan pada latar yang seragam, tidak satu pun terdeteksi, sehingga ketiadaan indikasi tidak membuktikan keaslian. Pengujian Windows berjalan di mesin GitHub, bukan di komputer fisik dengan XAMPP Control Panel. Ruang tanda tangan bukan tanda tangan elektronik tersertifikasi. XAMPP sendiri tidak ditujukan untuk produksi, jadi baca [SECURITY.md](../SECURITY.md) sebelum membuka aplikasi ke jaringan.

## 16. Cadangan dan pemulihan

Cadangan dibuat dari menu Cadangan atau `scripts\backup.bat`. Pemulihan dilakukan Super Admin dari menu yang sama, atau dengan `php artisan afai:restore` di komputer lain. Barang bukti hanya ikut bila dipilih. Lihat [buku manual administrator](administrator-manual/README.md).

## 17. GitHub

Kode sudah berada di cabang `claude/audio-forensic-ai`. Perubahan berikutnya dikirim dengan `git add`, `git commit`, dan `git push`. Berkas `.env`, barang bukti, cadangan, dan model sudah dikecualikan. Deskripsi dan topik repositori belum diisi. Teks yang diminta spesifikasi dapat ditempel lewat ikon roda gigi di samping **About** pada halaman repositori.

Deskripsi: AI-powered digital audio forensic investigation system with mandatory user registration, audio upload, timestamped transcription, speaker diarization, evidence management, chain of custody, and PDF reporting.

Topik: audio-forensics, digital-forensics, artificial-intelligence, audio-analysis, whisper, speaker-diarization, laravel, python, fastapi, mysql, xampp, bootstrap, speech-to-text, forensic-report, chain-of-custody.

## 18. Lokasi dokumentasi

Di dalam `docs` terdapat [instalasi](installation/README.md), [manual pengguna](user-manual/README.md), [manual administrator](administrator-manual/README.md), [metodologi forensik](forensic-methodology/README.md), [arsitektur](architecture/README.md), [database](database/README.md), [API](api/README.md), [evaluasi](evaluation/README.md), dan [lisensi](licenses.md).

## 19. Daftar periksa penerimaan

Seluruh butir bagian 58 terpenuhi: source code Laravel dan layanan Python, database beserta migrasi dan seeder, halaman depan, registrasi wajib tanpa NIP, unggah audio, persetujuan, nomor dan kode akses, status, autentikasi dan peran, dasbor, kasus, barang bukti, hash, chain of custody, pemutar, waveform, transkripsi, timestamp, pemisahan dan koreksi pembicara, metadata, spektrogram, derau, clipping, senyap, kontinuitas, indikasi manipulasi, peningkatan audio, anotasi, asisten, peninjauan, PDF, DOCX, QR, konfigurasi tanda tangan, ruang meterai, audit, notifikasi, cadangan dan pemulihan, panduan pemasangan, skrip Windows, pengujian, serta seluruh dokumentasi. Penerimaan akhir tetap menunggu Anda mencobanya di komputer sendiri.
