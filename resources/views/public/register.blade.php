@php($L = \App\Support\Labels::class)
<x-layout.public title="Registrasi pemeriksaan audio" js="register">
@if (! $setting('registration_open'))
<div class="panel">Registrasi sedang ditutup. Silakan hubungi {{ $institution->name }}.</div>
@else
<ol class="steps">@foreach (['Identitas pemohon', 'Upload audio', 'Persetujuan', 'Konfirmasi'] as $s)<li>{{ $s }}</li>@endforeach</ol>
<form class="wizard" id="registration" method="post" action="{{ route('register.store') }}" enctype="multipart/form-data" data-ajax="1" data-upload="{{ route('upload.start') }}" data-max-mb="{{ $setting('upload_max_mb') }}" data-max-files="{{ $setting('upload_max_files') }}" data-formats="{{ implode(',', \App\Services\AudioValidator::EXTENSIONS) }}">
    @csrf
    <section class="panel" data-step>
        <h2 tabindex="-1">Identitas pemohon</h2>
        <x-input name="full_name" label="Nama lengkap" required maxlength="150" autocomplete="name" help="Minimal tiga huruf. Tidak perlu mencantumkan nomor identitas." />
        <x-input name="institution" label="Asal institusi" required maxlength="200" autocomplete="organization" placeholder="Contoh: Universitas Sumatera Utara, atau Perorangan" />
        <x-input name="institution_type" label="Jenis institusi" :options="$L::INSTITUTION_TYPE" blank="Pilih bila sesuai" />
        <x-input name="examination_type" label="Jenis pemeriksaan" required :options="$L::EXAM_TYPE" value="lengkap" />
        <details class="mb-3" @if ($errors->hasAny(['title', 'description', 'purpose', 'source'])) open @endif><summary>Keterangan tambahan (opsional)</summary><div class="pt-3">
            <x-input name="title" label="Judul pemeriksaan" maxlength="200" />
            <x-input name="purpose" label="Tujuan pemeriksaan" type="textarea" rows="2" maxlength="2000" />
            <x-input name="source" label="Sumber rekaman" maxlength="300" placeholder="Contoh: perekam suara ponsel, pesan WhatsApp" />
            <x-input name="description" label="Deskripsi kasus" type="textarea" maxlength="5000" />
        </div></details>
        <button class="btn btn-primary" type="button" data-next="0">Lanjut ke upload audio</button>
    </section>
    <section class="panel" data-step>
        <h2 tabindex="-1">Upload audio</h2>
        <label class="drop" for="audio"><i class="bi bi-file-earmark-music" aria-hidden="true"></i><span class="d-block my-2">Tarik dan lepaskan file audio ke sini atau klik untuk memilih file.</span>
            <input class="form-control mx-auto js-hide" style="max-width: 24rem" type="file" id="audio" name="audio[]" multiple accept="{{ implode(',', array_map(fn ($e) => ".$e", \App\Services\AudioValidator::EXTENSIONS)) }}"></label>
        <p class="form-text">Format {{ strtoupper(implode(', ', \App\Services\AudioValidator::EXTENSIONS)) }}. Maksimum {{ $setting('upload_max_mb') }} MB per berkas dan {{ $setting('upload_max_files') }} berkas per registrasi. Kirim berkas asli, bukan hasil rekam ulang atau konversi.</p>
        <p class="text-danger" id="upload-error" aria-live="polite"></p>
        <div id="files" aria-live="polite"></div>
        <div class="d-flex gap-2 mt-3 js-only"><button class="btn btn-quiet" type="button" data-back="0">Kembali</button><button class="btn btn-primary" type="button" data-next="1">Lanjut ke persetujuan</button></div>
    </section>
    <section class="panel" data-step>
        <h2 tabindex="-1">Persetujuan</h2>
        @foreach (\App\Services\RegistrationService::CONSENTS as $k => $text)
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" value="1" id="c-{{ $k }}" name="consent_{{ $k }}" data-consent required @checked(old("consent_$k"))><label class="form-check-label prose" for="c-{{ $k }}">{{ $text }}</label></div>
        @endforeach
        <p><a href="{{ route('privacy') }}" target="_blank" rel="noopener">Baca kebijakan privasi</a></p>
        <div class="d-flex gap-2 js-only"><button class="btn btn-quiet" type="button" data-back="1">Kembali</button><button class="btn btn-primary" type="button" data-next="2">Lanjut ke konfirmasi</button></div>
    </section>
    <section class="panel" data-step>
        <h2 tabindex="-1">Konfirmasi</h2>
        <dl class="dl mb-4" id="summary"></dl>
        <div class="alert alert-danger" id="submit-error" role="alert" hidden></div>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-quiet js-only" type="button" data-back="2">Kembali</button><button class="btn btn-primary btn-lg" id="submit">MULAI PROSES FORENSIK</button></div>
    </section>
</form>
@endif
</x-layout.public>
