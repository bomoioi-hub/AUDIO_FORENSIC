# Buku manual pengguna

Buku ini ditujukan bagi pemohon, pemeriksa forensik, reviewer, dan pimpinan. Tugas Admin dan Super Admin dijelaskan di [buku manual administrator](../administrator-manual/README.md). Seluruh gambar diambil dari aplikasi yang berjalan dengan data demonstrasi fiktif dan suara sintetis.

## Bagian 1. Pemohon

Pemohon tidak memerlukan akun. Yang wajib diisi hanya nama lengkap, asal institusi, berkas audio, dan tiga persetujuan. Aplikasi tidak meminta NIP, NIK, atau KTP, dan Anda tidak perlu menuliskannya di kolom mana pun.

### Mendaftarkan rekaman

Buka alamat aplikasi lalu pilih **Mulai pemeriksaan audio**.

![Halaman depan](../screenshots/pemohon-01-halaman-depan.png)

Pada tahap pertama, tulis nama lengkap dan asal institusi. Institusi boleh berupa kampus, kantor, perusahaan, organisasi, atau "Masyarakat umum". Pilih jenis pemeriksaan: lengkap, transkripsi dan pemisahan pembicara saja, atau analisis teknis saja. Bagian keterangan tambahan boleh dikosongkan, tetapi tujuan pemeriksaan yang jelas akan membantu pemeriksa.

![Pengisian identitas](../screenshots/pemohon-02-identitas.png)

Pada tahap kedua, seret berkas audio ke kotak unggah. Aplikasi membaca isi berkas sungguhan, bukan sekadar ekstensinya, sehingga berkas yang rusak atau bukan audio ditolak. Kirimkan rekaman asli dari perangkat perekam bila ada. Rekaman yang sudah dikirim lewat aplikasi pesan biasanya telah dikompresi ulang dan kehilangan sebagian jejak yang berguna. Bila sambungan internet terputus, unggahan dilanjutkan dari potongan terakhir selama halaman belum ditutup.

![Unggahan yang valid](../screenshots/pemohon-03-unggah.png)

Pada tahap ketiga, baca dan centang ketiga pernyataan. Pernyataan pertama menyangkut hak Anda atas rekaman itu. Jangan melanjutkan bila Anda tidak yakin berhak menyerahkannya.

![Persetujuan](../screenshots/pemohon-04-persetujuan.png)

Pada tahap terakhir, periksa kembali isian Anda lalu tekan **Mulai proses forensik**.

### Menyimpan kode akses

Halaman berikutnya memuat nomor registrasi dan kode akses. **Kode akses hanya tampil satu kali.** Aplikasi menyimpan sidik matematisnya saja, sehingga petugas pun tidak dapat melihatnya kembali. Salin kode itu atau unduh bukti registrasi PDF, dan simpan kodenya terpisah dari berkas yang dibagikan ke orang lain. QR code pada bukti hanya berisi tautan verifikasi dan tidak memuat kode akses.

![Bukti registrasi](../screenshots/pemohon-06-bukti.png)

### Memantau dan mengambil hasil

Pilih menu **Status**, masukkan nomor registrasi dan kode akses. Halaman status memperlihatkan tahap yang benar-benar sudah selesai. Lima kali salah memasukkan kode akan mengunci percobaan selama 15 menit.

![Status pemeriksaan](../screenshots/pemohon-07-status.png)

Hasil belum dapat dibuka ketika proses AI selesai. Pemeriksa harus mendengarkan rekaman, mengoreksi, dan menulis kesimpulan, kemudian laporan ditinjau dan disetujui. Setelah laporan terbit, tombol unduh PDF muncul di halaman yang sama. Tekan **Tutup akses pada peramban ini** bila Anda memakai komputer bersama.

Bila kode akses hilang, hubungi petugas. Setelah identitas Anda dipastikan, petugas dapat menerbitkan kode baru, dan kode lama langsung tidak berlaku. Permintaan melihat, mengoreksi, atau menghapus data pribadi dapat dikirim dari bagian **Permintaan terkait data pribadi** di halaman status. Penghapusan tidak dapat dipenuhi selama rekaman masih diperiksa, ditahan secara hukum, atau berada dalam masa simpan.

### Memastikan laporan asli

Pindai QR code pada laporan, atau buka tautannya. Halaman verifikasi menyatakan apakah laporan berlaku atau sudah dicabut. Anda juga dapat memilih berkas PDF yang Anda terima untuk dicocokkan hash-nya. Pemeriksaan itu memastikan dokumen terdaftar dan tidak berubah, bukan memastikan kebenaran isinya.

![Verifikasi laporan](../screenshots/verifikasi-laporan.png)

## Bagian 2. Hal yang sama bagi semua petugas

Masuk melalui menu **Login** dengan email dan kata sandi dari Super Admin. Pada pemakaian pertama, buka nama Anda di kanan atas, pilih **Akun dan keamanan**, ganti kata sandi, lalu aktifkan verifikasi dua langkah dengan aplikasi autentikator.

![Akun dan keamanan](../screenshots/petugas-02-akun.png)

Ikon lonceng menampilkan pemberitahuan. Ikon lingkaran mengganti tampilan terang dan gelap. Menu yang muncul berbeda sesuai peran, dan sesi berakhir sendiri setelah 60 menit tanpa aktivitas.

## Bagian 3. Pemeriksa forensik

Pemeriksa hanya melihat kasus yang ditugaskan kepadanya. Buka **Barang bukti** atau **Kasus**, lalu pilih nomornya.

![Ikhtisar pemeriksaan](../screenshots/pemeriksa-02-ikhtisar.png)

### Mendengarkan rekaman

Pemutar selalu tersedia di atas setiap tab. Spasi memutar atau menjeda, panah kiri dan kanan berpindah dua detik. Seret pada gelombang untuk memilih rentang, dan tekan **Ulangi** untuk memutar rentang itu terus-menerus. Setiap waktu berwarna hijau di aplikasi dapat diklik untuk melompat ke posisi tersebut. Pemutar memakai salinan kerja, bukan berkas asli.

Pada tab **Audio player**, Anda dapat memberi penanda, memotong rentang menjadi berkas baru, dan menerapkan filter seperti pengurangan derau atau penghilangan dengung. Hasil filter disimpan sebagai turunan dengan hash dan parameter tersendiri. Bandingkan selalu dengan versi asli memakai tombol **Tukar pada posisi yang sama**, sebab filter yang terlalu kuat dapat mengubah bunyi ucapan.

![Penanda, ekspor segmen, dan peningkatan audio](../screenshots/pemeriksa-05-audio-player.png)

### Memeriksa transkripsi

Tab **Transkripsi** adalah pekerjaan terpenting, karena model dapat menulis kata yang salah tetapi terdengar masuk akal. Dengarkan setiap segmen, tekan **Koreksi**, perbaiki teks atau pembicaranya, dan tulis alasannya. Bila ucapan memang tidak dapat dipastikan, pakai pilihan "[tidak terdengar jelas]" dan jangan menebak. Segmen yang pernah diubah diberi tanda "dikoreksi", dan teks asli model tetap dapat dilihat pada jendela koreksi.

![Transkripsi yang sudah dikoreksi](../screenshots/pemeriksa-06-transkripsi.png)

Tekan **Validasi transkripsi** hanya setelah seluruh bagian yang relevan Anda dengarkan. Koreksi setelah validasi akan membatalkan validasi itu.

### Memeriksa pembicara

Tab **Pembicara** memperlihatkan siapa berbicara kapan. Gabungkan dua label bila ternyata satu orang, atau pisahkan suatu rentang bila dua orang tercampur. Mengganti label menjadi nama orang mewajibkan Anda menulis dasarnya, misalnya pembicara menyebut namanya sendiri. Aplikasi tidak mengenali identitas dari suara.

![Pembicara](../screenshots/pemeriksa-07-pembicara.png)

### Membaca analisis teknis

Tab Metadata, Waveform, Spectrogram, Noise, Clipping, dan Silence memuat hasil pengukuran beserta metode, parameter, dan keterbatasannya. Pada tab Spectrogram Anda dapat memperbesar rentang waktu dan frekuensi tertentu.

![Spektrogram](../screenshots/pemeriksa-10-spectrogram.png)

Tab **Indikasi manipulasi** menunjukkan lokasi yang patut didengarkan ulang. Gambar berikut berasal dari rekaman contoh yang sengaja disunting. Buka rincian setiap indikasi, dengarkan titiknya, lalu simpan penilaian Anda. Kategori "Tidak ditemukan indikasi" hanya berarti metode itu tidak menemukan apa pun. Dalam [pengujian kami](../evaluation/README.md), penghapusan yang rapi pada latar yang seragam tidak pernah terdeteksi.

![Indikasi pada rekaman yang disunting](../screenshots/pemeriksa-40-disunting-indikasi-manipulasi.png)

### Anotasi, analisis ulang, dan ekspor

Catat pengamatan penting di tab **Anotasi** beserta waktu mulai dan selesainya. Anotasi yang keliru dapat ditarik, tetapi tidak dihapus.

Tombol **Jalankan analisis** mengulang pemeriksaan dengan model atau ambang lain. Hasil lama tetap tersimpan di tab Riwayat pemeriksaan. Koreksi transkripsi tidak ikut berpindah ke transkripsi yang baru, jadi jalankan ulang transkripsi sebelum mulai mengoreksi.

![Menjalankan ulang analisis](../screenshots/pemeriksa-30-jalankan-analisis.png)

Menu **Ekspor** menyediakan transkripsi dalam PDF, DOCX, XLSX, CSV, TXT, SRT, dan VTT, ditambah metadata, chain of custody, daftar clipping, dan seluruh hasil dalam JSON. **Asisten pemeriksaan** di tab Ringkasan menyusun ringkasan dan kronologi dengan mengutip segmen yang ada. Asisten tidak menulis kesimpulan dan setiap kutipannya menautkan waktu sumbernya.

### Menyusun laporan

Buka kasusnya, pilih tab Laporan, lalu tekan **Buat draf laporan**. Bagian teknis terisi otomatis dari hasil pemeriksaan. Interpretasi dan kesimpulan harus Anda tulis sendiri, dan aplikasi menolak pengajuan bila bagian itu kosong. Pisahkan tiga hal: fakta teknis, hasil AI, dan pendapat Anda. Centang pernyataan bahwa kesimpulan itu milik Anda, lihat pratinjau PDF, lalu tekan **Ajukan untuk ditinjau**.

![Laporan](../screenshots/pemeriksa-42-laporan.png)

Bila reviewer meminta revisi, laporan kembali menjadi dapat disunting dan nomor versinya naik saat diajukan lagi.

### Mengukur kinerja model

Halaman **Evaluasi model** menghitung WER, CER, dan DER terhadap teks acuan yang Anda buat sendiri. Lakukan ini dengan rekaman yang mirip perkara Anda sebelum mengandalkan model, dan ulangi setiap kali model diganti.

![Evaluasi model](../screenshots/pemeriksa-41-evaluasi.png)

## Bagian 4. Reviewer

Reviewer melihat kasus yang ditugaskan kepadanya dan tidak dapat meninjau laporan yang ia susun sendiri. Pemberitahuan muncul saat laporan diajukan. Buka laporan, bandingkan isinya dengan tab pemeriksaan, dan dengarkan setidaknya bagian yang dikutip dalam kesimpulan. Pilih setuju, atau minta revisi dengan catatan yang menyebut bagian dan alasannya. Keputusan tercatat bersama nama dan waktu.

![Peninjauan laporan](../screenshots/reviewer-03-tinjau.png)

Pertanyaan yang patut diajukan antara lain apakah kesimpulan melampaui bukti, apakah keterbatasan metode disebut, apakah transkripsi yang dikutip sudah divalidasi, dan apakah kata "asli" atau "palsu" dipakai tanpa dasar.

## Bagian 5. Pimpinan

Pimpinan melihat dasbor dan laporan yang sudah disetujui reviewer. Persetujuan akhir menerbitkan laporan: hash barang bukti diperiksa ulang, PDF final dibentuk dan dikunci dengan hash, QR verifikasi diaktifkan, dan pemohon dapat mengunduhnya. Bila hash tidak cocok, penerbitan ditolak. Penyusun laporan tidak dapat menerbitkan laporannya sendiri.

![Laporan pada akun pimpinan](../screenshots/pimpinan-02-laporan.png)

Laporan menyediakan ruang tanda tangan manual dan meterai fisik. Gambar tanda tangan, bila diizinkan Super Admin, hanyalah gambar dan bukan tanda tangan elektronik tersertifikasi. Aplikasi tidak membuat e-meterai.
