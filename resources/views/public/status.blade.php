@php($F = \App\Support\Format::class)
<x-layout.public title="Status pemeriksaan" js="status">
<div class="panel"><dl class="dl"><dt>Nomor registrasi</dt><dd class="mono">{{ $reg->registration_number }}</dd><dt>Nomor kasus</dt><dd class="mono">{{ $reg->case->case_number }}</dd><dt>Pemohon</dt><dd>{{ $reg->applicant->full_name }}, {{ $reg->applicant->institution_name }}</dd><dt>Status kasus</dt><dd id="case-status" aria-live="polite"><x-tag :k="$reg->case->status" list="CASE_STATUS" /></dd></dl>
    @if ($data['released'])<div class="border-top pt-3 mt-3 d-flex flex-wrap gap-2">
        @if ($report)<a class="btn btn-primary" href="{{ route('reports.download', $report) }}">Unduh laporan {{ $report->report_number }}</a><a class="btn btn-quiet" href="{{ route('verify.report', $report->verification) }}">Verifikasi laporan</a>@endif
        @foreach ($reg->case->evidences as $e)<a class="btn btn-quiet" href="{{ route('evidence.show', $e) }}">Lihat hasil {{ $e->evidence_number }}</a>@endforeach</div>
    @elseif ($data['status'] !== 'ditolak')<p class="note mt-3 mb-0">Hasil dibuka setelah pemeriksa memvalidasi keluaran AI dan laporan disetujui.</p>@endif
    @auth @if (auth()->user()->hasRole('applicant') && ! $reg->applicant->user_id)<form class="mt-3" method="post" action="{{ route('history.link', $reg) }}">@csrf<button class="btn btn-sm btn-quiet">Simpan ke akun saya</button></form>@endif @endauth
</div>
<div id="progress" data-url="{{ route('status.data', $reg) }}"><noscript>@foreach ($data['evidences'] as $e)<div class="panel">{{ $e['number'] }}: {{ $e['job']['label'] ?? 'Menunggu' }}</div>@endforeach</noscript></div>
<script type="application/json" id="status-data">@json($data, JSON_HEX_TAG | JSON_HEX_AMP)</script>
<div class="panel"><h2>Riwayat</h2><ul class="timeline">@foreach ($reg->case->histories->sortBy('id') as $h)<li><span class="muted small">{{ $F::date($h->created_at) }}</span><span>{{ \App\Support\Labels::get('CASE_STATUS', $h->to_status) }}</span></li>@endforeach</ul></div>
<details class="panel" @if ($errors->has('message')) open @endif><summary>Permintaan terkait data pribadi</summary><div class="pt-3">
    @foreach ($reg->privacyRequests as $p)<div class="border-top py-2"><strong>{{ \App\Support\Labels::get('PRIVACY_TYPE', $p->type) }}</strong> <x-tag :k="$p->status" :label="ucfirst($p->status)" /><div>{{ $p->message }}</div>@if ($p->response)<div class="note mt-1">{{ $p->response }}</div>@endif</div>@endforeach
    <form class="pt-2" method="post" action="{{ route('status.privacy', $reg) }}">@csrf<x-input name="type" label="Jenis permintaan" :options="\App\Support\Labels::PRIVACY_TYPE" required /><x-input name="message" label="Penjelasan" type="textarea" required minlength="10" /><button class="btn btn-quiet">Kirim permintaan</button></form></div></details>
<form method="post" action="{{ route('status.close') }}">@csrf<button class="btn btn-sm btn-quiet">Tutup akses pada peramban ini</button></form>
</x-layout.public>
