<?php

return [
    'version' => '1.0.0',
    'policy_version' => '2026.1',

    'service_url' => env('AFAI_SERVICE_URL', 'http://127.0.0.1:8100'),
    'service_token' => env('AFAI_INTERNAL_TOKEN', ''),
    'ffmpeg' => env('AFAI_FFMPEG', 'ffmpeg'),
    'ffprobe' => env('AFAI_FFPROBE', 'ffprobe'),
    'mysql' => env('AFAI_MYSQL', 'mysql'),
    'mysqldump' => env('AFAI_MYSQLDUMP', 'mysqldump'),
    'backup_password' => env('AFAI_BACKUP_PASSWORD'),
    'installed_file' => env('AFAI_INSTALLED_FILE') ?: storage_path('app/installed.json'),

    'chunk_size' => 5 * 1024 * 1024,

    /*
     | Pengaturan yang dapat diubah Super Admin. Format: kunci => [grup, label, tipe, bawaan, aturan, keterangan, pilihan].
     */
    'settings' => [
        'app_name' => ['aplikasi', 'Nama aplikasi', 'text', 'AUDIO FORENSIC AI', 'required|string|max:80', null],
        'app_tagline' => ['aplikasi', 'Tagline', 'text', 'Intelligent Digital Audio Forensic Investigation System', 'required|string|max:150', null],

        'ai_model' => ['ai', 'Model transkripsi bawaan', 'select', 'small', 'required|in:tiny,base,small,medium,large-v3,large-v3-turbo', 'Model yang lebih besar umumnya lebih teliti, tetapi lebih lambat dan membutuhkan memori lebih banyak.', ['tiny' => 'Tiny (75 MB)', 'base' => 'Base (145 MB)', 'small' => 'Small (484 MB)', 'medium' => 'Medium (1,5 GB)', 'large-v3-turbo' => 'Large v3 Turbo (1,6 GB)', 'large-v3' => 'Large v3 (3,1 GB)']],
        'ai_device' => ['ai', 'Perangkat', 'select', 'auto', 'required|in:auto,cpu,cuda', null, ['auto' => 'Otomatis', 'cpu' => 'CPU', 'cuda' => 'GPU CUDA']],
        'ai_mode' => ['ai', 'Mode performa', 'select', 'balanced', 'required|in:low_memory,balanced,high_performance', 'Low Memory memperkecil potongan audio dan melepas model setelah selesai.', ['low_memory' => 'Low Memory', 'balanced' => 'Balanced', 'high_performance' => 'High Performance']],
        'ai_language' => ['ai', 'Bahasa bawaan', 'select', 'id', 'required|in:auto,id,ms,en,ar,zh,ja,ko,nl,jw,su', 'Deteksi otomatis dapat keliru pada rekaman pendek atau berisik. Bahasa dapat dipilih ulang setiap kali analisis dijalankan.', ['auto' => 'Deteksi otomatis', 'id' => 'Indonesia', 'ms' => 'Melayu', 'en' => 'Inggris', 'jw' => 'Jawa', 'su' => 'Sunda', 'ar' => 'Arab', 'zh' => 'Mandarin', 'ja' => 'Jepang', 'ko' => 'Korea', 'nl' => 'Belanda']],
        'ai_num_speakers' => ['ai', 'Jumlah pembicara bawaan', 'number', '0', 'required|integer|min:0|max:20', 'Nol berarti dideteksi otomatis.'],
        'ai_diarization_threshold' => ['ai', 'Ambang klaster pembicara', 'number', '0.5', 'required|numeric|min:0.1|max:0.95', 'Nilai lebih kecil cenderung menghasilkan lebih banyak pembicara.'],
        'silence_threshold_db' => ['ai', 'Ambang hening (dBFS)', 'number', '-45', 'required|numeric|min:-90|max:-10', null],
        'silence_min_duration' => ['ai', 'Durasi hening minimum (detik)', 'number', '0.5', 'required|numeric|min:0.05|max:60', null],
        'background_change_db' => ['ai', 'Ambang perubahan latar (dB)', 'number', '5', 'required|numeric|min:2|max:30', 'Jarak profil spektral antar jeda yang ditandai untuk pemeriksaan.'],
        'ai_max_retries' => ['ai', 'Percobaan ulang saat layanan gagal', 'number', '5', 'required|integer|min:0|max:20', null],

        'upload_max_mb' => ['registrasi', 'Ukuran maksimum per berkas (MB)', 'number', '500', 'required|integer|min:1|max:4096', null],
        'upload_max_files' => ['registrasi', 'Jumlah berkas maksimum per registrasi', 'number', '5', 'required|integer|min:1|max:20', null],
        'upload_min_seconds' => ['registrasi', 'Durasi minimum (detik)', 'number', '1', 'required|numeric|min:0.1|max:60', null],
        'upload_max_hours' => ['registrasi', 'Durasi maksimum (jam)', 'number', '6', 'required|integer|min:1|max:48', null],
        'registration_open' => ['registrasi', 'Registrasi dibuka', 'bool', '1', 'required|boolean', null],
        'auto_process' => ['registrasi', 'Langsung antrekan proses AI setelah registrasi', 'bool', '1', 'required|boolean', null],

        'retention_days' => ['retensi', 'Masa retensi barang bukti (hari)', 'number', '1825', 'required|integer|min:30|max:36500', 'Dihitung sejak registrasi. Tidak ada penghapusan otomatis: petugas berwenang tetap memutuskan.'],
        'privacy_policy' => ['retensi', 'Kebijakan privasi', 'textarea', "Aplikasi ini hanya meminta nama lengkap, asal institusi, berkas audio, dan persetujuan Anda. Nomor identitas kependudukan atau kepegawaian tidak diminta.\n\nRekaman diproses di server instansi pemeriksa dengan model yang berjalan secara lokal dan tidak dikirim ke layanan AI pihak ketiga. Berkas asli disimpan di ruang privat, dan setiap akses terhadapnya dicatat.\n\nData disimpan selama masa retensi yang ditetapkan instansi. Barang bukti yang masih diperiksa atau berada dalam penahanan hukum tidak dapat dihapus. Anda dapat mengajukan permintaan akses, koreksi, atau penghapusan melalui halaman status pemeriksaan.", 'required|string|max:20000', null],

        'session_timeout' => ['keamanan', 'Batas sesi tanpa aktivitas (menit)', 'number', '60', 'required|integer|min:5|max:720', null],
        'login_max_attempts' => ['keamanan', 'Percobaan login maksimum', 'number', '5', 'required|integer|min:3|max:20', null],
        'access_max_attempts' => ['keamanan', 'Percobaan kode akses maksimum', 'number', '5', 'required|integer|min:3|max:20', null],
        'lockout_minutes' => ['keamanan', 'Lama penguncian (menit)', 'number', '15', 'required|integer|min:1|max:1440', null],
        'require_2fa' => ['keamanan', 'Wajibkan verifikasi dua langkah untuk petugas', 'bool', '0', 'required|boolean', null],
        'log_ip' => ['keamanan', 'Catat alamat IP pada audit log', 'bool', '1', 'required|boolean', null],

        'report_footer' => ['laporan', 'Teks kaki laporan', 'text', 'Dokumen ini hanya sah bila status verifikasinya valid.', 'nullable|string|max:200', null],
        'show_stamp_space' => ['laporan', 'Sediakan ruang meterai fisik', 'bool', '1', 'required|boolean', null],
        'signature_method' => ['laporan', 'Metode tanda tangan bawaan', 'select', 'manual', 'required|in:manual,image', 'Gambar tanda tangan bukan tanda tangan elektronik tersertifikasi. Integrasi penyelenggara tersertifikasi belum tersedia.', ['manual' => 'Tanda tangan manual', 'image' => 'Gambar tanda tangan']],
        'signature_image_allowed' => ['laporan', 'Izinkan gambar tanda tangan', 'bool', '0', 'required|boolean', null],

        'mail_notifications' => ['notifikasi', 'Kirim notifikasi lewat email', 'bool', '0', 'required|boolean', 'Membutuhkan konfigurasi MAIL_ pada berkas .env.'],

        'backup_schedule' => ['backup', 'Jadwal cadangan', 'select', 'daily', 'required|in:off,daily,weekly', null, ['off' => 'Nonaktif', 'daily' => 'Harian', 'weekly' => 'Mingguan']],
        'backup_time' => ['backup', 'Jam cadangan', 'time', '01:00', 'required|date_format:H:i', null],
        'backup_evidence' => ['backup', 'Sertakan berkas barang bukti', 'bool', '0', 'required|boolean', 'Ukuran arsip dapat menjadi sangat besar.'],
        'backup_keep' => ['backup', 'Jumlah cadangan yang disimpan', 'number', '14', 'required|integer|min:1|max:365', null],
    ],
    'setting_groups' => ['aplikasi' => 'Identitas aplikasi', 'ai' => 'Konfigurasi AI', 'registrasi' => 'Registrasi dan unggahan', 'retensi' => 'Retensi dan privasi', 'keamanan' => 'Keamanan', 'laporan' => 'Laporan dan tanda tangan', 'notifikasi' => 'Notifikasi', 'backup' => 'Cadangan'],

    'permissions' => [
        'Dasbor' => ['dashboard.view' => 'Melihat dasbor dan statistik'],
        'Kasus' => [
            'registrations.manage' => 'Mengelola registrasi dan kode akses', 'institutions.manage' => 'Mengelola data institusi',
            'cases.view_all' => 'Melihat semua kasus', 'cases.manage' => 'Mengelola kasus', 'cases.assign' => 'Menugaskan pemeriksa', 'cases.archive' => 'Mengarsipkan kasus',
        ],
        'Barang bukti' => [
            'evidence.manage' => 'Mengelola barang bukti', 'evidence.download' => 'Mengunduh barang bukti asli', 'evidence.purge' => 'Menghapus isi barang bukti yang habis masa retensi',
            'custody.record' => 'Mencatat chain of custody',
        ],
        'Pemeriksaan' => [
            'exam.perform' => 'Menjalankan analisis dan memeriksa kasus yang ditugaskan', 'jobs.monitor' => 'Memantau proses AI', 'evaluation.manage' => 'Mengevaluasi kinerja model',
        ],
        'Laporan' => [
            'reports.create' => 'Menyusun dan mengajukan laporan', 'reports.review' => 'Meninjau laporan', 'reports.approve' => 'Memberi persetujuan akhir dan menerbitkan',
            'reports.view_approved' => 'Melihat laporan yang disetujui', 'reports.manage' => 'Mengelola dan mencabut laporan',
        ],
        'Sistem' => [
            'settings.manage' => 'Mengelola konfigurasi', 'users.manage' => 'Mengelola pengguna', 'roles.manage' => 'Mengelola role dan permission', 'templates.manage' => 'Mengelola template laporan',
            'audit.view' => 'Melihat audit log', 'backup.manage' => 'Membuat cadangan', 'backup.restore' => 'Memulihkan cadangan', 'privacy.manage' => 'Menangani permintaan privasi',
        ],
        'Pemohon' => ['applicant.access' => 'Melihat riwayat pemeriksaan sendiri'],
    ],
    'roles' => [
        'super_admin' => ['Super Admin', 'Mengelola seluruh konfigurasi dan keamanan sistem.', ['*']],
        'admin' => ['Admin', 'Mengelola registrasi, kasus, barang bukti, dan penugasan.', ['dashboard.view', 'registrations.manage', 'institutions.manage', 'cases.view_all', 'cases.manage', 'cases.assign', 'cases.archive', 'evidence.manage', 'evidence.download', 'custody.record', 'jobs.monitor', 'reports.manage', 'reports.view_approved', 'privacy.manage']],
        'examiner' => ['Pemeriksa Forensik', 'Memeriksa kasus yang ditugaskan dan menyusun laporan.', ['dashboard.view', 'exam.perform', 'evidence.download', 'custody.record', 'reports.create', 'evaluation.manage']],
        'reviewer' => ['Reviewer', 'Meninjau hasil analisis dan laporan.', ['dashboard.view', 'reports.review']],
        'leader' => ['Pimpinan', 'Memberi persetujuan akhir atas laporan.', ['dashboard.view', 'reports.view_approved', 'reports.approve']],
        'applicant' => ['Pemohon', 'Melihat pemeriksaan miliknya sendiri.', ['applicant.access']],
    ],
];
