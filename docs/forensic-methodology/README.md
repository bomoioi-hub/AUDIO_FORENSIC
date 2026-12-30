# Metodologi forensik

Dokumen ini menjelaskan apa yang dilakukan aplikasi terhadap rekaman, alasan setiap langkah, dan batas kesimpulan yang boleh ditarik darinya. Audio Forensic AI adalah alat bantu pemeriksa. Aplikasi ini tidak menggantikan ahli, tidak menyatakan rekaman asli atau palsu, dan tidak mengklaim sertifikasi, akreditasi, atau kesesuaian dengan standar mana pun. Standar yang dikutip di bawah dipakai sebagai acuan rancangan. Penilaian kesesuaian tetap menjadi kewenangan laboratorium dan lembaga akreditasinya.

## Integritas barang bukti

Panduan SWGDE untuk audio forensik (SWGDE, 2022) meminta laboratorium memperoleh rekaman asli atau generasi paling awal yang tersedia, membuat duplikat bit demi bit sebagai salinan kerja, dan memastikan kesamaannya dengan fungsi hash. Aplikasi mengikuti urutan yang sama. SHA-256 dan SHA-512 (NIST, 2015) dihitung begitu unggahan selesai, berkas asli disimpan dengan izin baca saja di ruang privat, lalu salinan kerja dibuat dan hash-nya dibandingkan sebelum dipakai. Layanan Python hanya dapat melihat folder salinan kerja, sehingga proses AI tidak mempunyai jalan untuk mengubah berkas asli. Hash diperiksa ulang sebelum pemrosesan, setelah pemrosesan, dan sebelum laporan diterbitkan. Bila berbeda, pekerjaan dihentikan dan kasus ditandai.

Hash hanya membuktikan bahwa berkas tidak berubah sejak hash itu dihitung. Hash tidak membuktikan bahwa rekaman autentik, dan tidak mengatakan apa pun tentang kejadian sebelum berkas diterima.

ISO/IEC 27037:2012 memberi pedoman identifikasi, pengumpulan, akuisisi, dan preservasi bukti digital. Aplikasi baru bekerja setelah berkas diunggah. Akuisisi dari perangkat perekam, termasuk perlindungan tulis dan dokumentasi perangkat, terjadi di luar aplikasi dan harus dicatat sendiri oleh petugas.

## Chain of custody dan ketertelusuran

Setiap penerimaan, verifikasi, penyalinan, pemrosesan, pengunduhan, dan penyerahan menghasilkan satu catatan berisi waktu, pelaku, tujuan, serta hash sebelum dan sesudah. Catatan tidak dapat diubah atau dihapus melalui aplikasi. Kekeliruan diperbaiki dengan catatan koreksi yang merujuk catatan lama. Setiap baris memuat hash baris sebelumnya, sehingga perubahan langsung di database akan memutus rantai dan terlihat saat verifikasi. Perlindungan ini mendeteksi perubahan, bukan mencegahnya: administrator yang menguasai database dan kode dapat menyusun ulang seluruh rantai. Karena itu cadangan sebaiknya disimpan di tempat yang tidak dikuasai orang yang sama.

## Keterulangan dan reproduksibilitas

Untuk setiap analisis, aplikasi menyimpan parameter, nama model, versi pustaka, dan versi FFmpeg. Hasil lama tidak ditimpa ketika analisis dijalankan ulang. Analisis sinyal (bentuk gelombang, spektrogram, hening, clipping, noise, kontinuitas) bersifat deterministik: masukan, parameter, dan versi pustaka yang sama menghasilkan angka yang sama. Transkripsi dengan Whisper tidak mempunyai jaminan sekuat itu. Hasilnya dapat sedikit berbeda antara CPU dan GPU, antar versi pustaka, atau ketika model beralih ke suhu dekoding yang lebih tinggi pada bagian yang sulit. Dua hasil transkripsi yang berbeda dari rekaman yang sama karena itu tidak otomatis berarti ada kesalahan prosedur, tetapi perbedaannya perlu dilaporkan.

## Transkripsi otomatis

Transkripsi dikerjakan model Whisper (Radford dkk., 2023) melalui faster-whisper di komputer sendiri. Pembuatnya mencatat bahwa keluaran dapat memuat teks yang tidak pernah diucapkan, bahwa kinerjanya berbeda antar bahasa, aksen, dan dialek, dan bahwa model tidak disarankan untuk keputusan berisiko tinggi (OpenAI, t.t.). Koenecke dkk. (2024) menemukan sekitar satu persen transkripsi yang mereka uji memuat frasa atau kalimat rekaan utuh, dan 38 persen di antaranya mengandung muatan yang merugikan, misalnya kekerasan atau kewenangan palsu. Dalam konteks hukum, satu kalimat rekaan sudah cukup untuk merusak pemeriksaan.

Aplikasi menekan risiko itu dengan mendeteksi aktivitas suara lebih dahulu, tidak meneruskan teks sebelumnya sebagai konteks, dan menandai segmen dengan peluang rendah atau pola berulang sebagai "[tidak terdengar jelas]" alih-alih menampilkan tebakan. Teks mentah model tetap tersimpan. Setiap koreksi pemeriksa dicatat dengan nilai lama, nilai baru, dan alasan, dan koreksi membatalkan validasi sebelumnya. Langkah-langkah itu mengurangi risiko, tidak menghilangkannya. Transkripsi baru layak dikutip setelah pemeriksa mendengarkan seluruh bagian yang relevan.

## Pemisahan pembicara

Diarization menjawab "siapa berbicara kapan" dengan label Speaker 1, Speaker 2, dan seterusnya. Label itu bukan identifikasi orang. Model segmentasi yang dipakai (Plaquet & Bredin, 2023) bekerja pada potongan sepuluh detik dan mengenali paling banyak tiga pembicara di setiap potongan, dengan dua suara tumpang tindih, sehingga percakapan ramai akan terpecah atau tergabung secara keliru. Aplikasi mewajibkan dasar penilaian tertulis bila pemeriksa mengganti label dengan nama.

Perbandingan suara untuk menentukan apakah dua rekaman berasal dari orang yang sama tidak disediakan. ENFSI (2022b) menuntut metode yang terbukti dapat memisahkan pasangan penutur sama dan berbeda pada tingkat ketelitian tertentu, mengingatkan kehati-hatian lebih pada perbedaan bahasa, dan menyatakan rekaman di bawah sekitar sepuluh detik tidak diharapkan memuat banyak ciri khas penutur. Syarat itu tidak dapat dipenuhi secara otomatis oleh aplikasi ini.

## Indikasi manipulasi

Aplikasi mencari perubahan latar yang mendadak di dalam jeda, diskontinuitas bentuk gelombang, blok nol digital, tepi pita frekuensi yang curam, bagian yang berulang, dan ketidakkonsistenan metadata. Setiap temuan disertai lokasi, metode, parameter, bukti angka, dan keterbatasan, lalu diberi salah satu dari empat kategori: tidak ditemukan indikasi oleh metode yang digunakan, terdapat indikasi yang memerlukan pemeriksaan, tidak dapat disimpulkan, atau memerlukan validasi ahli.

Pilihan kata itu mengikuti alasan yang sama dengan manual ENFSI tentang keaslian audio digital (ENFSI, 2022a). Manual tersebut menyatakan tujuan pemeriksaan adalah menilai hipotesis mana yang lebih mungkin, bukan memutuskan mana yang benar. Metadata yang konsisten tidak cukup untuk menyatakan rekaman tidak pernah diubah, dan adanya diskontinuitas bukan bukti penyuntingan. Pemeriksaan keaslian yang lengkap juga membutuhkan metode yang tidak ada di aplikasi ini, seperti pencocokan frekuensi jaringan listrik, analisis struktur berkas menurut merek perangkat, dan rekaman pembanding dari perangkat asal.

Deteksi suara sintetis dan deepfake sengaja ditampilkan sebagai "Belum tersedia". Tidak ada model yang sudah divalidasi pada instalasi ini, dan angka dari model yang belum divalidasi akan menyesatkan.

## Peningkatan audio

Filter selalu diterapkan pada salinan kerja, hasilnya disimpan tanpa kompresi sebagai turunan baru dengan hash sendiri, dan urutan filter beserta parameternya dicatat. SWGDE (2025) meminta hal yang sama: bekerja pada salinan kerja, menyimpan berkas antara tanpa kompresi, serta mendokumentasikan proses, pengaturan, aplikasi, dan versinya. Panduan itu juga mengingatkan bahwa peningkatan bisa saja tidak menaikkan kejelasan ucapan dan bahwa pemrosesan berlebihan dapat menimbulkan masalah baru. Dengarkan selalu versi asli dan versi hasil secara berdampingan.

## Kesalahan yang terukur

Angka berikut berasal dari percobaan yang dapat diulang dengan `docs/evaluation/evaluate.py`. Rincian dan batas penafsirannya ada di [dokumen evaluasi](../evaluation/README.md). Seluruh audio uji adalah suara sintetis, jadi angka ini menggambarkan perilaku aplikasi dan bukan perkiraan ketelitian pada rekaman perkara.

False negative adalah kelemahan terbesar detektor penyambungan. Dari 50 rekaman yang satu ucapannya dihapus tepat di tengah jeda dengan latar yang sama, tidak satu pun ditandai. Sisipan dengan latar berbeda ditandai pada 42 dari 50 rekaman, dan jeda nol digital ditandai pada seluruh 50 rekaman. Artinya, ketiadaan indikasi tidak boleh dibaca sebagai bukti rekaman utuh. False positive tidak muncul pada 50 rekaman utuh dalam percobaan ini, tetapi rekaman itu bersih dan latarnya stabil. Mesin yang tiba-tiba menyala, mikrofon yang tersentuh, atau pengaturan penguatan otomatis dapat menimbulkan pola yang sama dengan sambungan.

Kualitas rekaman sangat menentukan transkripsi. Word error rate naik dari 17,4 persen pada audio bersih menjadi 58,7 persen ketika energi derau setara dengan energi ucapan. Kompresi MP3 32 kbps menaikkannya menjadi 26,6 persen, saluran telepon menjadi 32,1 persen, dan Opus 8 kbps menjadi 34,9 persen. Kompresi berat juga mengganggu pemisahan pembicara: pada Opus 8 kbps muncul satu pembicara palsu.

## Faktor yang memengaruhi hasil

Bahasa dan aksen berpengaruh karena data latih Whisper tidak merata antar bahasa (OpenAI, t.t.). Aplikasi memakai bahasa Indonesia sebagai bawaan, sebab deteksi otomatis pernah menebak bahasa Latin pada rekaman pendek kami. Bahasa daerah dan percakapan campur kode belum pernah diuji. Percakapan tumpang tindih menurunkan mutu transkripsi dan diarization sekaligus, dan bagian itu ditandai agar didengarkan ulang. Perangkat perekam ikut menentukan pita frekuensi, penguatan otomatis, penekan derau, dan codec. Fitur penekan hening pada ponsel, misalnya, dapat menghasilkan nol digital tanpa ada penyuntingan.

## Validasi sebelum dipakai pada perkara

ISO 21043-3:2025 menetapkan persyaratan dan rekomendasi untuk tahap analisis dalam ilmu forensik, termasuk pemilihan metode yang sesuai, kontrol, dan personel yang kompeten. Sebelum memakai aplikasi pada perkara nyata, laboratorium perlu menguji metode ini dengan rekaman yang jawabannya diketahui dan mirip dengan perkara yang ditangani: bahasa, perangkat, codec, dan lingkungan yang sama. Halaman Evaluasi model disediakan untuk itu. WER, CER, DER, presisi, recall, dan matriks kebingungan hanya dihitung bila pemeriksa memasukkan acuan yang dibuat manusia, dan hasilnya disimpan bersama nama model, versi, parameter, dan dataset. Validasi perlu diulang setiap kali model atau parameter berubah.

## Kerangka hukum di Indonesia

Pasal 5 ayat (1) UU ITE, terakhir diubah dengan UU Nomor 1 Tahun 2024, menyatakan informasi elektronik, dokumen elektronik, dan hasil cetaknya sebagai alat bukti hukum yang sah, dan ayat (3) mensyaratkan penggunaan sistem elektronik sesuai dengan ketentuan undang-undang itu. Apakah suatu rekaman dan laporannya memenuhi syarat tersebut diputuskan oleh penegak hukum dan hakim. Aplikasi ini tidak dapat menjaminnya.

UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi menggolongkan data biometrik sebagai data pribadi yang bersifat spesifik. Rekaman suara yang diolah untuk mengenali seseorang patut diperlakukan dengan kehati-hatian setara. Itu pertimbangan rancangan kami, bukan pendapat hukum. Aplikasi membatasi identitas pemohon pada nama lengkap dan asal institusi, menjalankan model di komputer sendiri, dan menyediakan permintaan akses, koreksi, dan penghapusan.

## Referensi

ENFSI. (2022a). *Best practice manual for digital audio authenticity analysis* (ENFSI-FSA-BPM-002, Issue 001). https://enfsi.eu/wp-content/uploads/2022/12/FSA-BPM-002_BPM-for-Digital-Audio-Authenticity-Analysis.pdf

ENFSI. (2022b). *Best practice manual for the methodology of forensic speaker comparison* (ENFSI-FSA-BPM-003, Issue 001). https://enfsi.eu/wp-content/uploads/2022/12/5.-FSA-BPM-003_BPM-for-the-Methodology-1.pdf

International Organization for Standardization. (2012). *Information technology, Security techniques, Guidelines for identification, collection, acquisition and preservation of digital evidence* (ISO/IEC 27037:2012). https://www.iso.org/standard/44381.html

International Organization for Standardization. (2025). *Forensic sciences, Part 3: Analysis* (ISO 21043-3:2025). https://www.iso.org/standard/72040.html

Koenecke, A., Choi, A. S. G., Mei, K. X., Schellmann, H., & Sloane, M. (2024). *Careless Whisper: Speech-to-text hallucination harms*. arXiv. https://doi.org/10.48550/arXiv.2402.08021

National Institute of Standards and Technology. (2015). *Secure hash standard* (FIPS PUB 180-4). https://csrc.nist.gov/pubs/fips/180-4/upd1/final

OpenAI. (t.t.). *Whisper model card*. GitHub. https://github.com/openai/whisper/blob/main/model-card.md

Plaquet, A., & Bredin, H. (2023). Powerset multi-class cross entropy loss for neural speaker diarization. *INTERSPEECH 2023*. Dikutip melalui https://huggingface.co/pyannote/segmentation-3.0

Radford, A., Kim, J. W., Xu, T., Brockman, G., McLeavey, C., & Sutskever, I. (2023). Robust speech recognition via large-scale weak supervision. *Proceedings of the 40th International Conference on Machine Learning, 202*. https://proceedings.mlr.press/v202/radford23a.html

Republik Indonesia. (2022). *Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi*. https://peraturan.bpk.go.id/Details/229798/uuno-27-tahun-2022

Republik Indonesia. (2024). *Undang-Undang Nomor 1 Tahun 2024 tentang Perubahan Kedua atas Undang-Undang Nomor 11 Tahun 2008 tentang Informasi dan Transaksi Elektronik*. https://peraturan.bpk.go.id/Download/332870/UU%20Nomor%201%20Tahun%202024.pdf

Scientific Working Group on Digital Evidence. (2022). *Best practices for forensic audio* (08-A-001, versi 2.5). https://www.swgde.org/documents/published-complete-listing/08-a-001-swgde-best-practices-for-forensic-audio/

Scientific Working Group on Digital Evidence. (2025). *Best practices for enhancement of digital audio* (20-A-001, versi 2.0). https://swgde.org/wp-content/uploads/2025/09/2025-08-21-Best-Practices-for-Enhancement-of-Digital-Audio-20-A-001-2.0.pdf

Isi standar ISO tidak dikutip karena dokumennya berbayar. Pernyataan di atas mengikuti ringkasan resmi pada laman ISO.
