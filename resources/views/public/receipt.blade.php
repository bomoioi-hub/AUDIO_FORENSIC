@php($F = \App\Support\Format::class)
<x-layout.public title="Registrasi diterima">
@if ($code)
<div class="panel"><h2>Kode akses Anda</h2><p>Simpan kode ini sekarang. Sistem hanya menyimpan bentuk hash-nya, sehingga kode tidak dapat ditampilkan kembali setelah halaman ditutup.</p>
    <div class="d-flex flex-wrap gap-3 align-items-center"><span class="code-once" id="access-code">{{ $code }}</span><button class="btn btn-quiet" type="button" data-copy="{{ $code }}">Salin kode</button></div></div>
@endif
<div class="panel"><div class="row g-4"><div class="col-md-8"><dl class="dl">
    <dt>Nomor registrasi</dt><dd class="mono fw-semibold" id="reg-number">{{ $reg->registration_number }}</dd><dt>Nomor kasus</dt><dd class="mono">{{ $reg->case->case_number }}</dd>
    <dt>Nama pemohon</dt><dd>{{ $reg->applicant->full_name }}</dd><dt>Asal institusi</dt><dd>{{ $reg->applicant->institution_name }}</dd><dt>Waktu registrasi</dt><dd>{{ $F::date($reg->submitted_at) }}</dd>
    <dt>Jenis pemeriksaan</dt><dd>{{ \App\Support\Labels::get('EXAM_TYPE', $reg->examination_type) }}</dd></dl></div>
    <div class="col-md-4 text-md-end"><img src="{{ $qr }}" alt="Kode QR verifikasi registrasi" width="150" height="150" class="bg-white p-2"><p class="small muted mb-0">QR memuat tautan verifikasi, tanpa kode akses.</p></div></div>
    @foreach ($reg->case->evidences as $e)
    <div class="border-top pt-3 mt-3"><strong class="mono">{{ $e->evidence_number }}</strong> <span class="text-break">{{ $e->file->original_name }}</span><div class="small muted">{{ $F::bytes($e->file->size) }}, {{ $F::time($e->file->duration) }}</div><div class="hash">SHA-256 {{ $e->file->sha256 }}</div></div>
    @endforeach
</div>
<div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="{{ route('status.show', $reg) }}">Pantau proses pemeriksaan</a><a class="btn btn-quiet" href="{{ route('register.receipt.pdf', $reg) }}">Unduh bukti registrasi PDF</a></div>
</x-layout.public>
