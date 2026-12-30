# Lisensi

Kode aplikasi ini berlisensi [MIT](../LICENSE). Lisensi itu dipertahankan karena sudah ada di repositori dan selaras dengan seluruh pustaka yang dipakai. Halaman ini ringkasan teknis, bukan nasihat hukum.

## Model AI

Bobot model tidak disertakan di repositori. Skrip pemasangan mengunduhnya langsung dari penerbitnya.

| Model | Kegunaan | Lisensi | Sumber |
| --- | --- | --- | --- |
| Whisper (small, medium, large-v3, turbo) dalam format CTranslate2 | Transkripsi | MIT menurut repositori OpenAI. Kartu Hugging Face openai/whisper-small mencantumkan Apache-2.0. Keduanya mengizinkan penggunaan komersial | [openai/whisper](https://github.com/openai/whisper), [Systran](https://huggingface.co/Systran) |
| pyannote segmentation-3.0 dalam format ONNX | Batas ucapan pembicara | MIT | [pyannote/segmentation-3.0](https://huggingface.co/pyannote/segmentation-3.0) |
| WeSpeaker voxceleb-resnet34-LM | Ciri suara untuk pengelompokan | **CC BY 4.0, wajib mencantumkan atribusi** | [Wespeaker](https://huggingface.co/Wespeaker/wespeaker-voxceleb-resnet34-LM) |

Atribusi yang diminta CC BY 4.0: model ciri suara `wespeaker-voxceleb-resnet34-LM` dibuat oleh tim WeSpeaker dan dilisensikan dengan [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Aplikasi memakai versi ONNX yang [dikonversi pengelola sherpa-onnx](https://huggingface.co/csukuangfj/speaker-embedding-models) tanpa mengubahnya lagi. Pertahankan kalimat ini bila Anda menyebarkan aplikasi.

## Pustaka PHP

Dari 99 paket produksi, 85 berlisensi MIT dan sisanya BSD, Apache-2.0, atau LGPL. Empat paket berlisensi LGPL dipakai untuk dokumen: dompdf (LGPL-2.1), php-font-lib (LGPL-2.1 atau lebih baru), php-svg-lib (LGPL-3.0 atau lebih baru), dan PHPWord (LGPL-3.0). Aplikasi memakai keempatnya sebagai pustaka terpisah melalui Composer tanpa mengubah kodenya, sehingga kode aplikasi dapat tetap MIT. Bila Anda mengubah pustaka itu sendiri lalu menyebarkannya, perubahan pada pustaka tersebut harus dibuka menurut LGPL. Daftar lengkap ditampilkan oleh `composer licenses`.

## Pustaka Python dan antarmuka

FastAPI, faster-whisper, dan ONNX Runtime berlisensi MIT. NumPy, SciPy, Uvicorn, dan soundfile berlisensi BSD. sherpa-onnx berlisensi Apache-2.0, librosa ISC, dan matplotlib memakai lisensi turunan PSF. soxr berlisensi LGPL-2.1 atau lebih baru dan ikut terpasang melalui librosa. Bootstrap, Chart.js, dan DataTables berlisensi MIT, wavesurfer.js BSD-3-Clause, dan huruf IBM Plex memakai SIL Open Font License 1.1.

## FFmpeg

FFmpeg tidak disertakan. Pengguna mengunduhnya sendiri dan aplikasi memanggilnya sebagai program terpisah. Lisensinya LGPL atau GPL bergantung pada paket yang dipilih ([FFmpeg Legal](https://ffmpeg.org/legal.html)).
