# Evaluasi kinerja

Halaman ini melaporkan hasil pengukuran yang benar-benar dijalankan pada 30 Desember 2026, beserta batas penafsirannya. Percobaan dapat diulang dari akar proyek dengan perintah `python docs/evaluation/evaluate.py` memakai Python milik `python-service/.venv`. Skrip membutuhkan espeak-ng, FFmpeg, dan model whisper-small, lalu menulis hasil lengkap, termasuk teks keluaran model, ke [results.json](results.json).

## Bahan dan cara mengukur

Bahan ujinya tiga percakapan berbahasa Indonesia dengan dua pembicara, seluruhnya 109 kata, yang diucapkan synthesizer eSpeak NG. Naskah dan waktu setiap giliran diketahui persis, sehingga acuannya tidak bergantung pada pendengaran siapa pun. Setiap percakapan diuji dalam delapan kondisi: bersih, ditambah derau putih pada empat tingkat, dan melewati tiga jenis kompresi. Model yang diuji adalah bawaan aplikasi, faster-whisper small pada CPU dengan bahasa Indonesia, dan diarization sherpa-onnx dengan jumlah pembicara otomatis.

Word error rate (WER) dan character error rate (CER) dihitung setelah huruf dikecilkan dan tanda baca dibuang. Diarization error rate (DER) dihitung per 10 milidetik tanpa toleransi di batas giliran, dengan pemetaan label terbaik. Definisi yang sama dipakai halaman Evaluasi model di aplikasi.

## Transkripsi dan pemisahan pembicara

| Kondisi | WER (%) | CER (%) | DER (%) | Pembicara terdeteksi (seharusnya 2) |
| --- | --- | --- | --- | --- |
| Bersih | 17,4 | 4,7 | 2,2 | 2, 2, 2 |
| Derau putih, SNR 20 dB | 25,7 | 5,1 | 2,2 | 2, 2, 2 |
| Derau putih, SNR 10 dB | 35,8 | 8,3 | 2,4 | 2, 2, 2 |
| Derau putih, SNR 5 dB | 50,5 | 13,7 | 3,1 | 2, 2, 2 |
| Derau putih, SNR 0 dB | 58,7 | 24,2 | 3,0 | 2, 2, 2 |
| MP3 32 kbps | 26,6 | 5,6 | 2,4 | 2, 2, 2 |
| Opus 8 kbps | 34,9 | 6,8 | 11,3 | 3, 2, 2 |
| Telepon, G.711 8 kHz | 32,1 | 8,9 | 1,9 | 2, 2, 2 |

WER jauh lebih tinggi daripada CER karena banyak kesalahan berupa kata yang salah satu hurufnya berubah atau batas katanya bergeser. Kesalahan semacam itu tetap berbahaya. Pada audio bersih pun, "beri tahu semua anggota tim" ditulis "beri taruh semuanya bota tim", dan "hari Kamis pukul sepuluh" menjadi "hari kami spukul sepuluh". Kalimatnya terlihat wajar bila dibaca sekilas, padahal hari yang disebut sudah hilang.

Suara eSpeak terdengar mekanis dan tidak menyerupai data latih Whisper. Angka pada rekaman manusia bisa lebih baik atau lebih buruk, dan arah perbedaannya tidak dapat disimpulkan dari percobaan ini. Sebaliknya, DER yang rendah kemungkinan terlalu optimistis, sebab kedua suara sangat berbeda, bergiliran rapi, dan tidak pernah tumpang tindih. Dengan 109 kata, satu kata yang salah menggeser WER hampir satu poin persentase, sehingga selisih kecil antar kondisi tidak bermakna.

Pemrosesan transkripsi memakan sekitar 0,2 sampai 0,4 kali durasi audio pada mesin uji dengan empat inti CPU tanpa GPU. Layanan Python memakai sekitar 1,1 GB memori setelah model small dimuat.

## Petunjuk penyambungan dan pemotongan

Seratus rekaman WAV dan seratus rekaman yang sudah melewati MP3 64 kbps dibuat dari susunan giliran acak. Suntingan selalu dilakukan di tengah jeda, yaitu tempat yang akan dipilih penyunting yang teliti. Rekaman dihitung ditandai bila aplikasi memberi indikasi penyambungan atau pemotongan.

| Perlakuan | Ditandai pada WAV | Ditandai setelah MP3 |
| --- | --- | --- |
| Utuh, tanpa suntingan | 0 dari 25 | 0 dari 25 |
| Sisipan dari ruangan dengan latar berbeda | 20 dari 25 | 22 dari 25 |
| Satu ucapan dihapus, latar sama | 0 dari 25 | 0 dari 25 |
| Jeda diganti nol digital | 25 dari 25 | 25 dari 25 |

Bila seluruh perlakuan digabung, detektor menandai 92 dari 150 rekaman yang disunting (recall 61,3 persen) tanpa tanda palsu pada 50 rekaman utuh. Angka gabungan itu bergantung pada komposisi yang kami pilih sendiri, jadi baris per perlakuan lebih informatif. Baris ketiga adalah yang terpenting: penghapusan rapi pada latar yang seragam tidak pernah tertangkap. Nol tanda palsu dari 50 rekaman juga tidak berarti tingkat kesalahannya nol. Dengan aturan tiga (Hanley & Lippman-Hand, 1983), batas atas 95 persennya sekitar 6 persen, dan itu pun hanya untuk rekaman sebersih bahan uji ini.

## Yang belum diuji

Belum ada pengujian dengan rekaman manusia, bahasa daerah, campur kode, percakapan tumpang tindih, rekaman berdurasi berjam-jam, GPU, atau model selain small. Detektor pengulangan, perubahan noise, dan kompresi ulang diuji melalui pytest pada sinyal buatan, tetapi belum diukur tingkat kesalahannya. Halaman Evaluasi model disediakan agar laboratorium melengkapi pengukuran ini dengan rekamannya sendiri.

## Referensi

Hanley, J. A., & Lippman-Hand, A. (1983). If nothing goes wrong, is everything all right? Interpreting zero numerators. *JAMA, 249*(13), 1743–1745. https://doi.org/10.1001/jama.1983.03330370053031
