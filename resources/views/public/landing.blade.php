<x-layout.public wide>
<section class="hero"><div class="container">
    <h1>{{ $setting('app_name') }}</h1>
    <p>{{ $setting('app_tagline') }}. Unggah rekaman, lalu pantau setiap tahap pemeriksaannya hingga laporan yang ditinjau pemeriksa manusia terbit.</p>
    <div class="d-flex flex-wrap gap-2 mt-4">
        @if ($setting('registration_open'))<a class="btn btn-primary btn-lg" href="{{ route('register') }}">MULAI PEMERIKSAAN AUDIO</a>@else<span class="btn btn-secondary btn-lg disabled">REGISTRASI SEDANG DITUTUP</span>@endif
        <a class="btn btn-outline-light btn-lg" href="{{ route('status.form') }}">CEK STATUS PEMERIKSAAN</a>
        <a class="btn btn-outline-light btn-lg" href="{{ route('login') }}">LOGIN ADMINISTRATOR</a>
    </div>
</div>
<figure class="scope mb-0"><img src="{{ asset('img/hero.png') }}" alt="Bentuk gelombang dan spektrogram dari rekaman contoh" width="1800" height="420"><figcaption class="container">Bentuk gelombang dan spektrogram rekaman contoh sintetis, 0 sampai 8 kHz. Garis tegak menandai lokasi penyambungan yang sengaja dibuat.</figcaption></figure>
</section>
<section class="section"><div class="container"><div class="row gy-4">
    <div class="col-lg-5"><h2>Bagaimana pemeriksaan berlangsung</h2><p class="muted prose">Anda hanya memerlukan nama lengkap, asal institusi, dan berkas audio. Nomor identitas kependudukan maupun kepegawaian tidak diminta.</p></div>
    <div class="col-lg-7"><ol class="flow">
        <li><div><h3>Registrasi dan unggah</h3><p class="mb-0 muted">Isi berkas divalidasi, bukan hanya ekstensinya. Setelah diterima, Anda memperoleh nomor registrasi dan kode akses.</p></div></li>
        <li><div><h3>Hash dan salinan kerja</h3><p class="mb-0 muted">SHA-256 dan SHA-512 dihitung saat penerimaan. Berkas asli disimpan privat dan seluruh analisis memakai salinannya.</p></div></li>
        <li><div><h3>Analisis otomatis</h3><p class="mb-0 muted">Transkripsi, pemisahan pembicara, metadata, spektrogram, noise, clipping, bagian hening, dan petunjuk diskontinuitas diproses di server instansi.</p></div></li>
        <li><div><h3>Pemeriksaan oleh manusia</h3><p class="mb-0 muted">Pemeriksa mendengarkan, mengoreksi, dan menilai setiap indikasi. Laporan ditinjau orang kedua sebelum disetujui pimpinan.</p></div></li>
        <li><div><h3>Laporan yang dapat diverifikasi</h3><p class="mb-0 muted">Laporan akhir memuat kode QR untuk memeriksa status berlaku dan versinya.</p></div></li>
    </ol></div>
</div></div></section>
<section class="section"><div class="container"><div class="row gy-4">
    <div class="col-lg-5"><h2>Yang tidak dapat dibuktikan sistem</h2></div>
    <div class="col-lg-7 prose"><p>Kecocokan hash membuktikan bahwa berkas tidak berubah sejak diterima, bukan bahwa rekamannya autentik sejak awal. Pemisahan pembicara mengelompokkan suara yang mirip dan tidak menetapkan identitas seseorang.</p><p class="mb-0">Indikasi penyuntingan adalah penunjuk lokasi yang perlu diperiksa manusia. Sistem tidak menyatakan sebuah rekaman asli atau palsu, dan deteksi suara sintetis belum tersedia.</p></div>
</div></div></section>
</x-layout.public>
