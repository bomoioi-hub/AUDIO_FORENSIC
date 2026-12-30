# Audio Forensic AI

**Intelligent Digital Audio Forensic Investigation System.** Aplikasi web untuk mendaftarkan rekaman, memeriksanya dengan bantuan AI, dan menerbitkan laporan yang dapat ditelusuri. Berjalan di komputer sendiri dengan XAMPP, tanpa API berbayar, dan tanpa mengirim rekaman ke layanan luar.

![Pemeriksaan rekaman](docs/screenshots/pemeriksa-02-ikhtisar.png)

## Ikhtisar

Seseorang mengunggah rekaman setelah mengisi nama lengkap dan asal institusi. Aplikasi menghitung hash, menyimpan berkas asli tanpa diubah, membuat salinan kerja, lalu menjalankan transkripsi, pemisahan pembicara, dan pengukuran sinyal. Pemeriksa manusia mendengarkan, mengoreksi, dan menulis kesimpulan. Orang lain meninjaunya, dan pimpinan menerbitkan laporan PDF dengan QR verifikasi.

Pembagian itu disengaja. Aplikasi memberi hasil pengukuran dan petunjuk lokasi, bukan putusan. Aplikasi tidak pernah menyatakan rekaman asli atau palsu, dan tidak mengenali identitas orang dari suaranya.

## Fitur

Pendaftaran berlangsung tanpa akun dan tanpa NIP, NIK, atau KTP. Nama, institusi, audio, dan persetujuan diperiksa di server sehingga tahapnya tidak dapat dilompati lewat URL. Pemohon menerima nomor registrasi dan kode akses untuk memantau statusnya. Format yang diterima adalah MP3, WAV, M4A, AAC, OGG, OPUS, FLAC, AMR, 3GP, WMA, dan WebM.

Pemeriksaan otomatis meliputi transkripsi bertimestamp per segmen dan per kata, pemisahan pembicara, metadata, waveform, spektrogram, derau, clipping, senyap, dan indikasi diskontinuitas. Setiap hasil menyebut metode, parameter, model, dan keterbatasannya. Pemeriksa dapat mengoreksi transkripsi dengan riwayat revisi, mengatur label pembicara, memotong segmen, menerapkan filter pada salinan, menulis anotasi, menjalankan ulang analisis, dan mengekspor ke PDF, DOCX, XLSX, CSV, TXT, SRT, VTT, atau JSON.

Pengelolaan perkara mencakup kasus, penugasan, chain of custody, audit log berantai hash, peninjauan berjenjang, laporan berversi, retensi, penahanan hukum, permintaan data pribadi, pemberitahuan, cadangan, dan pemulihan.

## Arsitektur sistem

```mermaid
flowchart LR
    U[Peramban] --> L[Laravel di Apache]
    L --> D[(MySQL atau MariaDB)]
    L --> V[(Barang bukti<br>di luar folder publik)]
    Q[Pekerja antrean] --> D
    Q --> P[Layanan Python<br>127.0.0.1:8100]
    P --> W[(Salinan kerja)]
    Q --> F[FFmpeg dan FFprobe]
```

Laravel memegang data, hak akses, dan barang bukti asli. Layanan Python hanya melihat salinan kerja dan hanya dapat dihubungi dari komputer yang sama. Rinciannya ada di [dokumen arsitektur](docs/architecture/README.md), dan alasan setiap pilihan ada di [DECISIONS.md](DECISIONS.md).

## Teknologi

Sisi web memakai Laravel 13, PHP 8.3 ke atas, MySQL atau MariaDB, Bootstrap 5, wavesurfer.js, Chart.js, dan DataTables. Sisi analisis memakai Python 3.12 sampai 3.14, FastAPI, faster-whisper, sherpa-onnx, NumPy, SciPy, dan librosa. FFmpeg menangani konversi. Aset antarmuka sudah dibangun, sehingga Node.js tidak diperlukan untuk memasang.

## Kebutuhan sistem

Sasaran utamanya Windows 10 atau 11 64-bit dengan XAMPP 8.4.29, Python 3.14, dan FFmpeg. Memori 8 GB adalah batas bawah yang wajar, dan 16 GB lebih nyaman. Siapkan ruang disk beberapa gigabita untuk pustaka dan model, di luar ruang untuk rekaman. GPU tidak diperlukan. Pada empat inti CPU, pemeriksaan otomatis dengan model small memakan sekitar 0,2 sampai 0,4 kali durasi rekaman.

## Pemasangan

Panduan lengkap dari komputer kosong ada di [docs/installation](docs/installation/README.md). Ringkasannya, setelah XAMPP, Python, FFmpeg, Composer, dan Git terpasang:

```bat
cd C:\xampp\htdocs
git clone https://github.com/bomoioi-hub/AUDIO_FORENSIC.git audio-forensic-ai
cd audio-forensic-ai
scripts\install.bat
scripts\start-system.bat
```

Skrip pertama memasang pustaka dan mengunduh model sekitar 0,5 GB. Skrip kedua menyalakan layanan dan membuka panduan pemasangan di peramban.

### Konfigurasi dan database

Panduan di peramban membuat database, menjalankan migrasi, dan membuat akun Super Admin dengan kata sandi yang Anda tentukan sendiri. Tidak ada akun atau kata sandi bawaan. Nilai yang dapat diatur tersimpan di `.env`, yang tidak pernah masuk ke Git. Struktur 55 tabelnya dijelaskan di [docs/database](docs/database/README.md).

### Model AI

Model bawaan adalah faster-whisper small dan sherpa-onnx, keduanya tanpa token. Model yang lebih besar dapat dipilih di menu Pengaturan. Bila model AI tidak tersedia, analisis sinyal tetap berjalan dan bagian yang gagal dinyatakan apa adanya.

## Menjalankan aplikasi

Nyalakan Apache dan MySQL dari XAMPP, lalu jalankan `scripts\start-system.bat`. Skrip itu membuka tiga jendela, yaitu layanan AI, antrean, dan penjadwal, yang harus tetap terbuka selama aplikasi dipakai. Buka `http://localhost/audio-forensic-ai`. Jalankan `scripts\check-system.bat` bila ada yang tidak beres.

## Registrasi dan peran

Pemohon menekan **Mulai pemeriksaan audio** dan mengikuti empat tahap. Petugas masuk lewat **Login**. Peran yang tersedia adalah Super Admin, Admin, Pemeriksa Forensik, Reviewer, Pimpinan, dan Pemohon. Penyusun laporan tidak dapat meninjau atau menerbitkan laporannya sendiri. Langkah setiap peran ada di [buku manual pengguna](docs/user-manual/README.md) dan [buku manual administrator](docs/administrator-manual/README.md).

## Tangkapan layar

| Transkripsi | Indikasi pada rekaman yang disunting |
| --- | --- |
| ![Transkripsi](docs/screenshots/pemeriksa-06-transkripsi.png) | ![Indikasi](docs/screenshots/pemeriksa-40-disunting-indikasi-manipulasi.png) |

| Pendaftaran | Laporan |
| --- | --- |
| ![Pendaftaran](docs/screenshots/pemohon-02-identitas.png) | ![Laporan](docs/screenshots/pemeriksa-42-laporan.png) |

Semua data pada gambar bersifat fiktif dan suaranya sintetis.

## API

REST API untuk registrasi, status, barang bukti, dan hasil tersedia di `/api/v1`. Token dibuat di halaman Akun dan keamanan. Lihat [docs/api](docs/api/README.md).

## Pengujian

```bash
vendor/bin/phpunit
cd python-service && python -m pytest
```

PHPUnit memerlukan database `audio_forensic_ai_test` dan pytest memerlukan FFmpeg. GitHub Actions menjalankan keduanya di Linux dengan PHP 8.3, 8.4, dan 8.5 bersama MariaDB 10.4, MariaDB 10.11, dan MySQL 8.4, serta menguji pemasangan dan alur penuh di Windows dengan XAMPP 8.4.29. Hasil terakhir dicatat di [PROJECT_STATUS.md](PROJECT_STATUS.md), dan pengukuran ketepatan model di [docs/evaluation](docs/evaluation/README.md).

## Keamanan dan privasi

Barang bukti disimpan di luar folder publik dengan hash SHA-256 dan SHA-512. Kata sandi, kode akses, dan token hanya disimpan sebagai hash. Rekaman suara dapat memuat data pribadi, sehingga pengelola tetap bertanggung jawab atas dasar pemrosesan, masa simpan, dan permintaan pemilik data menurut Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi. Baca [SECURITY.md](SECURITY.md) sebelum membuka aplikasi ke jaringan.

## Keterbatasan forensik

Transkripsi dapat menulis kata yang salah tetapi terdengar masuk akal, terutama pada rekaman berderau, sehingga wajib diperiksa dengan mendengarkan. Tidak adanya indikasi bukan bukti keaslian. Dalam pengujian kami, penghapusan bagian pada latar yang seragam tidak terdeteksi sama sekali. Deteksi suara buatan AI belum tersedia karena belum ada model yang layak diandalkan di sini, dan aplikasi menyatakannya demikian. Ketepatan pada suara manusia, bahasa daerah, dan rekaman lapangan belum diukur. Lihat [metodologi forensik](docs/forensic-methodology/README.md).

Aplikasi tidak memiliki sertifikasi atau akreditasi, dan pemakaiannya tidak dengan sendirinya membuat suatu laporan diterima sebagai alat bukti.

## Pemecahan masalah

Mulailah dengan `scripts\check-system.bat` atau menu Sistem. Masalah yang sering muncul beserta penyelesaiannya ada di bagian akhir [panduan instalasi](docs/installation/README.md).

## Rencana pengembangan

Pekerjaan berikutnya yang paling bernilai adalah mengukur ketepatan dengan suara manusia berbahasa Indonesia, menguji GPU, dan mengevaluasi model deteksi suara sintetis. Daftarnya ada di [TASKS.md](TASKS.md).

## Lisensi dan kontribusi

Kode berlisensi [MIT](LICENSE). Lisensi setiap model AI dan pustaka dijelaskan di [docs/licenses.md](docs/licenses.md), termasuk model WeSpeaker yang mewajibkan atribusi menurut CC BY 4.0. Cara ikut mengembangkan ada di [CONTRIBUTING.md](CONTRIBUTING.md).
