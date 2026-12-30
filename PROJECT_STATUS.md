# Status proyek

Diperbarui 30 Desember 2026. Baca berkas ini lebih dahulu saat melanjutkan pekerjaan.

## Keadaan sekarang

Seluruh bagian dalam spesifikasi sudah dibuat dan berjalan, kecuali deteksi suara sintetis yang sengaja ditandai belum tersedia. Sisa pekerjaan ada di [TASKS.md](TASKS.md).

## Pengujian yang dijalankan

| Pengujian | Hasil |
| --- | --- |
| PHPUnit di Linux, PHP 8.3 | 63 pengujian: 62 lulus, 1 dilewati karena memerlukan layanan Python yang menyala |
| Pengujian integrasi Laravel dengan layanan Python | Lulus di GitHub Actions pada PHP 8.3, 8.4, dan 8.5 |
| pytest layanan Python | 49 lulus |
| Panduan pemasangan sebelas langkah di peramban | Lulus pada database kosong |
| Alur enam peran di peramban | Lulus |
| Delapan pendaftaran serentak | Nomor registrasi tidak ada yang kembar |
| Audit dependensi | Satu temuan pada Pillow yang tidak dapat dijangkau dari aplikasi, lihat [SECURITY.md](SECURITY.md) |
| Evaluasi model | Lihat [docs/evaluation](docs/evaluation/README.md) |

Pengujian Windows dengan XAMPP 8.4.29 dan Python 3.14.11 [lulus di GitHub Actions](https://github.com/bomoioi-hub/AUDIO_FORENSIC/actions/runs/52741538564). Yang dijalankan adalah `install.bat`, `start-system.bat`, panduan pemasangan, pendaftaran MP3, seluruh tahap AI, ekspor transkripsi, `check-system.bat`, dan `backup.bat`.

## Yang belum diuji

GPU, suara manusia, bahasa daerah, rekaman berdurasi beberapa jam, dan model selain small belum diuji. XAMPP Control Panel dan peramban di komputer Windows fisik juga belum dicoba langsung, karena pengujian Windows berjalan di mesin GitHub tanpa layar.
