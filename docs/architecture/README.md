# Arsitektur

Aplikasi terdiri dari dua program yang berjalan di komputer yang sama. Laravel menangani antarmuka, hak akses, database, penyimpanan barang bukti, antrean, dan laporan. Layanan Python (FastAPI) mengerjakan pemrosesan audio dan AI. Laravel memanggil Python melalui HTTP di `127.0.0.1:8100` dengan token rahasia pada header `X-Internal-Token`, dan menolak alamat layanan yang bukan komputer lokal.

```mermaid
flowchart LR
    P[Pemohon] -->|registrasi, unggah, status| L[Laravel di Apache]
    S[Petugas] -->|login| L
    L --> DB[(MySQL atau MariaDB)]
    L --> V[(Ruang privat: berkas asli, laporan, cadangan)]
    L --> W[(Folder salinan kerja)]
    Q[Worker antrean] --> DB
    Q -->|HTTP lokal dengan token| A[Layanan Python]
    A --> W
    A --> M[(Model AI lokal)]
```

## Perjalanan satu berkas

Pemohon mengunggah berkas dalam potongan lima megabita. Setelah lengkap, isinya diperiksa dengan FFprobe dan didekode penuh dengan FFmpeg, sehingga berkas palsu atau rusak ditolak walaupun ekstensinya benar. Registrasi baru dibuat bila nama, institusi, audio yang valid, dan ketiga persetujuan ada. Dalam satu transaksi, aplikasi menerbitkan nomor registrasi, nomor kasus, dan nomor barang bukti, memindahkan berkas ke ruang privat, menghitung hash, dan menulis chain of custody. Kode akses hanya disimpan sebagai hash.

Sebuah pekerjaan antrean kemudian memeriksa ulang hash, membuat salinan kerja, dan meminta Python mengerjakan setiap tahap secara berurutan. Setiap putaran antrean hanya mengerjakan satu langkah pendek atau menanyakan kemajuan, lalu menjadwalkan dirinya lagi. Dengan cara itu worker tidak tertahan oleh audio panjang, kemajuan yang tampil adalah kemajuan nyata, dan proses yang gagal dapat dilanjutkan dari tahap terakhir. Bila layanan Python mati, situs tetap berjalan, pekerjaan menunggu dan mencoba lagi, lalu ditandai gagal bila batas percobaan habis.

## Batas kepercayaan

Folder `public` adalah satu-satunya folder yang dilayani web. Barang bukti, laporan, dan cadangan berada di `storage/app/private` dan hanya keluar melalui controller yang memeriksa hak akses. Python hanya menerima UUID barang bukti dan nama berkas yang cocok dengan pola tetap, dan hanya mencari di folder salinan kerja. FFmpeg dan FFprobe dipanggil dengan daftar argumen, tidak pernah melalui shell. Jawaban Python diperlakukan sebagai data dari luar dan diperiksa sebelum disimpan.

## Tempat mencari kode

| Folder | Isi |
| --- | --- |
| `app/Services` | Aturan bisnis: registrasi, ruang bukti, custody, audit, alur AI, laporan, cadangan |
| `app/Http/Controllers` | Permintaan web, dan `Api` untuk REST API |
| `app/Policies`, `config/afai.php` | Hak akses, role, permission, dan daftar pengaturan |
| `resources/views`, `resources/js`, `resources/css` | Antarmuka. Hasil build sudah disertakan di `public/build` |
| `python-service/app` | Kerangka layanan: konfigurasi, keamanan, pekerjaan, FFmpeg |
| `python-service/services` | Transkripsi, diarization, peningkatan audio |
| `python-service/analyzers` | Analisis sinyal dan indikasi manipulasi |
| `scripts` | Skrip Windows |
| `tests`, `python-service/tests` | PHPUnit, uji ujung ke ujung, dan pytest |

Alasan di balik pilihan teknis dicatat di [DECISIONS.md](../../DECISIONS.md).
