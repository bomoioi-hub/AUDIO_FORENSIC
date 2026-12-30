<?php

namespace App\Support;

/** Seluruh daftar pilihan berlabel berada di satu tempat agar antarmuka, laporan, dan validasi konsisten. */
final class Labels
{
    public const CASE_STATUS = [
        'draf' => 'Draft', 'terdaftar' => 'Terdaftar', 'menunggu_validasi' => 'Menunggu validasi', 'diterima' => 'Diterima', 'antrean' => 'Dalam antrean',
        'diproses_ai' => 'Sedang diproses AI', 'menunggu_pemeriksa' => 'Menunggu pemeriksa', 'pemeriksaan' => 'Dalam pemeriksaan', 'menunggu_review' => 'Menunggu review',
        'revisi' => 'Revisi', 'disetujui' => 'Disetujui', 'selesai' => 'Selesai', 'diarsipkan' => 'Diarsipkan', 'ditolak' => 'Ditolak',
    ];

    /** Perpindahan manual oleh Admin. Perpindahan lain dilakukan alur kerja (AI, review, penerbitan). */
    public const CASE_MANUAL = [
        'terdaftar' => ['menunggu_validasi', 'diterima', 'ditolak'], 'menunggu_validasi' => ['diterima', 'ditolak'], 'diterima' => ['menunggu_pemeriksa', 'ditolak'],
        'menunggu_pemeriksa' => ['pemeriksaan', 'ditolak'], 'ditolak' => ['menunggu_validasi'], 'selesai' => ['diarsipkan'], 'diarsipkan' => ['selesai'],
    ];

    public const STATUS_TONE = [
        'draf' => 'secondary', 'terdaftar' => 'info', 'menunggu_validasi' => 'warning', 'diterima' => 'info', 'antrean' => 'info', 'diproses_ai' => 'primary',
        'menunggu_pemeriksa' => 'warning', 'pemeriksaan' => 'primary', 'menunggu_review' => 'warning', 'revisi' => 'danger', 'disetujui' => 'success', 'selesai' => 'success',
        'diarsipkan' => 'secondary', 'ditolak' => 'danger', 'terbit' => 'success', 'dicabut' => 'danger', 'queued' => 'info', 'running' => 'primary', 'completed' => 'success',
        'failed' => 'danger', 'cancelled' => 'secondary', 'verified' => 'success', 'mismatch' => 'danger', 'missing' => 'danger', 'purged' => 'secondary', 'none' => 'success',
        'review' => 'warning', 'inconclusive' => 'secondary', 'expert' => 'info', 'berhasil' => 'success', 'gagal' => 'danger', 'baru' => 'warning', 'proses' => 'primary', 'tervalidasi' => 'success', 'ditarik' => 'secondary',
        'ok' => 'success', 'degraded' => 'warning', 'down' => 'danger',
    ];

    public const JOB_STATUS = ['queued' => 'Dalam antrean', 'running' => 'Sedang berjalan', 'completed' => 'Selesai', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan'];

    public const INTEGRITY = ['verified' => 'Hash cocok', 'mismatch' => 'Hash tidak cocok', 'missing' => 'Berkas tidak ditemukan', 'purged' => 'Isi berkas telah dihapus'];

    public const PRIORITY = ['rendah' => 'Rendah', 'normal' => 'Normal', 'tinggi' => 'Tinggi', 'mendesak' => 'Mendesak'];

    public const CONFIDENTIALITY = ['terbatas' => 'Terbatas', 'rahasia' => 'Rahasia', 'sangat_rahasia' => 'Sangat Rahasia'];

    public const EXAM_TYPE = ['lengkap' => 'Pemeriksaan lengkap', 'transkripsi' => 'Transkripsi dan pemisahan pembicara', 'teknis' => 'Analisis teknis audio'];

    public const INSTITUTION_TYPE = [
        'perguruan_tinggi' => 'Perguruan tinggi', 'pemerintah' => 'Pemerintah', 'perusahaan' => 'Perusahaan', 'lembaga_hukum' => 'Lembaga hukum', 'organisasi' => 'Organisasi',
        'sekolah' => 'Sekolah', 'lembaga_penelitian' => 'Lembaga penelitian', 'masyarakat_umum' => 'Masyarakat umum', 'lainnya' => 'Lainnya',
    ];

    public const ASSIGNMENT = ['utama' => 'Pemeriksa utama', 'pendamping' => 'Pemeriksa pendamping', 'reviewer' => 'Reviewer'];

    public const CUSTODY = [
        'penerimaan' => 'Penerimaan barang bukti', 'registrasi' => 'Registrasi', 'upload' => 'Upload', 'verifikasi_hash' => 'Verifikasi hash', 'penyerahan' => 'Penyerahan',
        'pemindahan' => 'Pemindahan', 'pemeriksaan' => 'Pemeriksaan', 'salinan_kerja' => 'Pembuatan salinan kerja', 'pemrosesan_ai' => 'Pemrosesan AI', 'turunan' => 'Pembuatan berkas turunan',
        'pengunduhan' => 'Pengunduhan', 'pengarsipan' => 'Pengarsipan', 'pengembalian' => 'Pengembalian barang bukti', 'penahanan' => 'Penahanan hukum', 'penghapusan' => 'Penghapusan sesuai kewenangan', 'koreksi' => 'Catatan koreksi',
    ];

    /** Aktivitas yang boleh dicatat manual. Sisanya hanya dibuat sistem. */
    public const CUSTODY_MANUAL = ['penerimaan', 'penyerahan', 'pemindahan', 'pemeriksaan', 'pengarsipan', 'pengembalian'];

    public const ANNOTATION = [
        'percakapan_penting' => 'Percakapan penting', 'tidak_jelas' => 'Suara tidak jelas', 'noise' => 'Noise', 'pemotongan' => 'Indikasi pemotongan', 'penyambungan' => 'Indikasi penyambungan',
        'perubahan_pembicara' => 'Perubahan pembicara', 'relevan' => 'Bagian relevan', 'teknis' => 'Catatan teknis', 'pemeriksa' => 'Catatan pemeriksa', 'hening' => 'Bagian hening', 'clipping' => 'Clipping',
    ];

    public const FINDING_CATEGORY = [
        'none' => 'Tidak ditemukan indikasi oleh metode yang digunakan', 'review' => 'Terdapat indikasi yang memerlukan pemeriksaan',
        'inconclusive' => 'Tidak dapat disimpulkan', 'expert' => 'Memerlukan validasi ahli',
    ];

    public const REPORT_STATUS = ['draf' => 'Draf', 'menunggu_review' => 'Menunggu review', 'revisi' => 'Perlu revisi', 'disetujui' => 'Disetujui reviewer', 'terbit' => 'Terbit', 'dicabut' => 'Dicabut'];

    public const SEGMENT_KIND = ['speech' => 'Percakapan', 'unclear' => 'Tidak terdengar jelas', 'noise' => 'Noise', 'no_speech' => 'Tidak ada percakapan'];

    public const UNCLEAR = '[tidak terdengar jelas]';

    public const NO_SPEECH = '[tidak ada percakapan]';

    public const PRIVACY_TYPE = ['akses' => 'Akses data', 'koreksi' => 'Koreksi data', 'penghapusan' => 'Penghapusan data', 'lainnya' => 'Lainnya'];

    public const LANGUAGE = ['id' => 'Indonesia', 'ms' => 'Melayu', 'en' => 'Inggris', 'jw' => 'Jawa', 'su' => 'Sunda', 'ar' => 'Arab', 'zh' => 'Mandarin', 'ja' => 'Jepang', 'ko' => 'Korea', 'nl' => 'Belanda'];

    /** Tahap yang dilihat pemohon. */
    public const STAGES = [
        'identitas' => 'Validasi identitas', 'berkas' => 'Validasi file', 'hash' => 'Verifikasi hash', 'ekstraksi' => 'Ekstraksi audio', 'preprocessing' => 'Preprocessing',
        'transkripsi' => 'Transkripsi', 'diarization' => 'Speaker diarization', 'metadata' => 'Analisis metadata', 'waveform' => 'Analisis waveform', 'spectrogram' => 'Analisis spectrogram',
        'noise' => 'Analisis noise', 'kontinuitas' => 'Analisis kontinuitas', 'indikasi' => 'Pemeriksaan indikasi', 'penyimpanan' => 'Penyimpanan hasil',
    ];

    public static function get(string $list, ?string $key): string
    {
        return $key === null ? '-' : (constant(self::class.'::'.$list)[$key] ?? $key);
    }

    public static function tone(?string $key): string
    {
        return self::STATUS_TONE[$key] ?? 'secondary';
    }
}
