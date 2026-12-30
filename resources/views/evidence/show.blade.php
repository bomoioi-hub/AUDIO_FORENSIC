@php($F = \App\Support\Format::class) @php($L = \App\Support\Labels::class) @php($file = $e->file)
@php($tabs = ['ringkasan' => 'Ringkasan', 'pemohon' => 'Identitas pemohon', 'barang-bukti' => 'Informasi barang bukti', 'pemutar' => 'Audio player', 'transkripsi' => 'Transkripsi', 'pembicara' => 'Pembicara', 'metadata' => 'Metadata', 'waveform' => 'Waveform', 'spectrogram' => 'Spectrogram', 'noise' => 'Noise', 'clipping' => 'Clipping', 'silence' => 'Silence', 'indikasi' => 'Indikasi manipulasi'] + ($staff ? ['anotasi' => 'Anotasi', 'custody' => 'Chain of custody'] : []) + ['laporan' => 'Laporan'] + ($staff ? ['riwayat' => 'Riwayat pemeriksaan'] : []))
@php($hasAudio = $e->derivatives()->whereIn('type', ['working', 'speech'])->exists())
@php($wf = $r['waveform']?->data)
@php($body = compact('F', 'L', 'file', 'tabs', 'hasAudio'))
@if ($staff)
<x-layout.app :title="$e->evidence_number" :sub="$file->original_name.', '.$e->case->case_number" js="exam"><x-slot:actions><x-tag :k="$e->integrity_status" list="INTEGRITY" class="me-2" /><a class="btn btn-quiet" href="{{ route('cases.show', $e->case) }}">Buka kasus</a>
    <div class="dropdown"><button class="btn btn-quiet dropdown-toggle" data-bs-toggle="dropdown">Ekspor</button><div class="dropdown-menu dropdown-menu-end">@foreach ($exports as $x)<a class="dropdown-item" href="{{ route('evidence.export', [$e, $x]) }}">{{ \App\Services\Exporter::FORMATS[$x][2] }}</a>@endforeach</div></div>
    @if ($can['examine'])<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#run">Jalankan analisis</button>@endif</x-slot:actions>
@include('evidence.body')
</x-layout.app>
@else
<x-layout.public wide :title="$e->evidence_number" js="exam"><div class="container py-4"><div class="page-head"><div><h1>{{ $e->evidence_number }}</h1><p>{{ $file->original_name }}</p></div><div class="d-flex gap-2"><a class="btn btn-quiet" href="{{ route('status.show', $e->case->registration) }}">Status pemeriksaan</a><div class="dropdown"><button class="btn btn-quiet dropdown-toggle" data-bs-toggle="dropdown">Ekspor</button><div class="dropdown-menu dropdown-menu-end">@foreach ($exports as $x)<a class="dropdown-item" href="{{ route('evidence.export', [$e, $x]) }}">{{ \App\Services\Exporter::FORMATS[$x][2] }}</a>@endforeach</div></div></div></div>
@include('evidence.body')
</div></x-layout.public>
@endif
