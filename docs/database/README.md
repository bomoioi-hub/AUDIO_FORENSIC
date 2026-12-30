# Database

Aplikasi memakai MySQL atau MariaDB melalui migrasi Laravel di `database/migrations`. Pengujian otomatis berjalan pada MariaDB 10.4, MariaDB 10.11, dan MySQL 8.4. Kolom setiap tabel ada di [tables.md](tables.md), yang dihasilkan langsung dari database oleh `docs/database/build.php`.

## Hubungan utama

```mermaid
erDiagram
    institutions ||--o{ applicants : "menaungi"
    applicants ||--o{ user_registrations : "mengajukan"
    user_registrations ||--|{ registration_consents : "menyetujui"
    user_registrations ||--o{ registration_access_tokens : "memiliki"
    user_registrations ||--|| cases : "menjadi"
    cases ||--|{ evidences : "memuat"
    cases ||--o{ case_assignments : "ditugaskan"
    cases ||--o{ evidence_custody_logs : "tercatat"
    evidences ||--|| evidence_files : "berkas asli"
    evidences ||--o{ evidence_hashes : "diverifikasi"
    evidences ||--o{ evidence_derivatives : "turunan"
    evidences ||--o{ analysis_jobs : "diproses"
    analysis_jobs ||--o{ analysis_results : "menghasilkan"
    evidences ||--o{ transcriptions : "ditranskripsi"
    transcriptions ||--|{ transcription_segments : "terbagi"
    transcription_segments ||--o{ transcription_revisions : "dikoreksi"
    evidences ||--o{ speakers : "terdengar"
    evidences ||--o{ manipulation_findings : "ditandai"
    cases ||--o{ reports : "dilaporkan"
    reports ||--o{ report_versions : "terbit"
    reports ||--o{ report_approvals : "disetujui"
    report_versions ||--o{ report_verifications : "diverifikasi"
```

## Aturan yang dijaga database

Seluruh 83 relasi memakai aturan `restrict`. Menghapus kasus, barang bukti, atau pengguna yang masih dirujuk akan ditolak, dan tidak ada penghapusan berantai yang dapat menghilangkan riwayat pemeriksaan. Aplikasi sendiri tidak menyediakan penghapusan kasus. Penghapusan barang bukti hanya membuang isi berkas setelah masa retensi habis, sedangkan nomor, hash, dan catatannya tetap ada.

Tabel `evidence_custody_logs` dan `audit_logs` hanya dapat ditambah. Model menolak perubahan dan penghapusan, dan kolom `previous_hash` serta `row_hash` membentuk rantai yang diperiksa oleh `php artisan afai:integrity`. Nomor registrasi, kasus, barang bukti, dan laporan diambil dari `number_sequences` dengan penguncian baris, sehingga dua pendaftaran serentak tidak mendapat nomor yang sama.

Hasil analisis, transkripsi, dan temuan memakai kolom `is_current`. Menjalankan ulang analisis menambah baris baru dan menandai yang lama sebagai riwayat. Kata sandi dan kode akses disimpan sebagai hash, rahasia verifikasi dua langkah dienkripsi, dan token API disimpan sebagai hash. Data demo ditandai `is_demo` dan hanya dibuat bila seeder demo dijalankan secara sengaja.
