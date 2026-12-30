# REST API

Alamat dasarnya adalah alamat aplikasi ditambah `/api/v1`, misalnya `http://localhost/AUDIO_FORENSIC/api/v1`. Kirim header `Accept: application/json` pada setiap permintaan agar kesalahan dijawab sebagai JSON.

## Autentikasi

Petugas membuat token di halaman Akun dan keamanan. Token hanya ditampilkan sekali, mempunyai masa berlaku, dan dikirim sebagai `Authorization: Bearer <token>`. Hak token sama dengan hak akun pemiliknya, sehingga pemeriksa hanya melihat kasus yang ditugaskan kepadanya. Registrasi dan cek status tidak memerlukan token, tetapi jumlah permintaannya dibatasi.

## Endpoint

| Metode dan alamat | Token | Kegunaan |
| --- | --- | --- |
| `POST /registrations` | Tidak | Registrasi beserta audio. Jawabannya memuat kode akses satu kali |
| `POST /status` | Tidak | Status berdasarkan nomor registrasi dan kode akses |
| `GET /me` | Ya | Akun pemilik token |
| `GET /health` | Ya | Status Python, database, FFmpeg, penyimpanan, dan antrean |
| `GET /cases?per_page=25` | Ya | Daftar kasus yang boleh dilihat |
| `GET /cases/{uuid}` | Ya | Rincian kasus, barang bukti, dan riwayat status |
| `GET /evidences/{uuid}` | Ya | Data teknis, hash, dan indikasi |
| `GET /evidences/{uuid}/transcription` | Ya | Transkripsi per segmen beserta pembicara |
| `GET /evidences/{uuid}/analysis/{modul}` | Ya | Hasil satu modul, misalnya `noise`, `silence`, `clipping`, `diarization` |
| `GET /evidences/{uuid}/custody` | Ya | Chain of custody |
| `POST /evidences/{uuid}/verify-hash` | Ya | Hitung ulang hash dan catat hasilnya |
| `POST /evidences/{uuid}/analyze` | Ya | Masukkan pemeriksaan lengkap ke antrean |
| `GET /jobs/{uuid}` | Ya | Kemajuan pekerjaan |

## Contoh registrasi

Perintah berikut berjalan di Command Prompt Windows. Ketiga persetujuan wajib bernilai 1, dan nama, institusi, atau audio yang kosong akan ditolak dengan kode 422.

```bat
curl -X POST http://localhost/AUDIO_FORENSIC/api/v1/registrations ^
  -H "Accept: application/json" ^
  -F "full_name=Fulan Contoh" ^
  -F "institution=Universitas Contoh Nusantara" ^
  -F "examination_type=lengkap" ^
  -F "consent_hak_rekaman=1" -F "consent_batasan_ai=1" -F "consent_privasi=1" ^
  -F "audio[]=@sample-data\rapat-jadwal.mp3"
```

Ukuran unggahan melalui API mengikuti `upload_max_filesize` dan `post_max_size` di php.ini, karena API tidak memakai unggahan bertahap seperti halaman web.

## Kode jawaban

Kode 200, 201, dan 202 berarti berhasil. Kode 401 berarti token tidak ada atau kedaluwarsa, 403 berarti akses ditolak atau kode akses salah, 404 berarti data tidak ditemukan, 422 berarti isian tidak valid dengan rincian per kolom, dan 429 berarti terlalu banyak permintaan.
