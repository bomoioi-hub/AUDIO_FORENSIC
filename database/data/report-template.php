<?php

return [
    'latar_belakang' => 'Laporan ini disusun sehubungan dengan permohonan pemeriksaan audio digital yang diajukan oleh {pemohon} dari {institusi} dan tercatat pada registrasi {nomor_registrasi} tanggal {tanggal_permohonan}.',
    'dasar_permohonan' => 'Dasar pemeriksaan adalah permohonan {jenis_pemeriksaan} dengan nomor registrasi {nomor_registrasi}. Pemohon menyatakan memiliki hak atau kewenangan yang sah atas rekaman yang diserahkan.',
    'tujuan' => 'Pemeriksaan bertujuan untuk {tujuan}.',
    'ruang_lingkup' => 'Pemeriksaan dibatasi pada {jumlah_barang_bukti} berkas audio yang tercantum pada BAB II. Pemeriksaan tidak mencakup penentuan identitas pemilik suara maupun penilaian hukum atas isi percakapan.',
    'kondisi_penerimaan' => 'Berkas diterima melalui sistem dalam keadaan dapat dibaca. Nilai hash dihitung pada saat penerimaan. Kesesuaian hash membuktikan bahwa berkas tidak berubah sejak saat itu, dan tidak membuktikan bahwa isi rekaman autentik sejak awal.',
    'prosedur' => "Berkas asli disimpan di ruang privat dalam mode hanya-baca. Nilai SHA-256 dan SHA-512 diverifikasi sebelum pemrosesan, lalu dibuat salinan kerja yang identik. Seluruh analisis dilakukan terhadap salinan kerja.\n\nTranskripsi dan pemisahan pembicara dihasilkan oleh model yang berjalan secara lokal, kemudian didengarkan, dikoreksi, dan divalidasi oleh pemeriksa. Setelah analisis selesai, nilai hash berkas asli diverifikasi kembali.",
    'keterbatasan_metode' => 'Transkripsi otomatis dapat salah, terutama pada rekaman berisik, percakapan tumpang tindih, bahasa daerah, dan aksen tertentu. Pemisahan pembicara hanya mengelompokkan suara yang mirip dan tidak membuktikan identitas. Metode deteksi indikasi dapat menghasilkan temuan keliru maupun melewatkan penyuntingan yang halus. Deteksi suara sintetis tidak dilakukan karena belum tersedia model yang tervalidasi.',
    'temuan_pemeriksa' => '', 'interpretasi' => '', 'kesesuaian' => '', 'belum_pasti' => '',
    'keterbatasan' => 'Hasil pemeriksaan hanya berlaku untuk berkas dengan nilai hash yang tercantum dalam laporan ini. Rekaman asli pada perangkat perekam tidak diperiksa.',
    'kesimpulan_fakta' => '', 'kesimpulan_ai' => '', 'kesimpulan_pemeriksa' => '',
    'penutup' => 'Demikian laporan ini dibuat dengan sebenarnya berdasarkan pemeriksaan yang telah dilakukan, untuk dipergunakan sebagaimana mestinya.',
];
