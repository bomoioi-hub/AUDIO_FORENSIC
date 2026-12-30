@php($F = \App\Support\Format::class)
<x-layout.app title="Dasbor" js="dashboard">
<div class="figures">@foreach ($cards as $k => $n)<div><b>{{ $k === 'Durasi audio' ? $F::number($n / 3600, 1).' jam' : number_format($n, 0, ',', '.') }}</b><span>{{ $k }}</span></div>@endforeach</div>
@if ($mine->isNotEmpty())<div class="panel"><h2>Kasus yang Anda tangani</h2><div class="table-responsive"><table class="table"><tbody>@foreach ($mine as $c)<tr><td class="mono"><a href="{{ route('cases.show', $c) }}">{{ $c->case_number }}</a></td><td>{{ $c->title }}</td><td>{{ $c->applicant->institution_name }}</td><td><x-tag :k="$c->status" list="CASE_STATUS" /></td></tr>@endforeach</tbody></table></div></div>@endif
<div class="row g-3">
    <div class="col-xl-4"><div class="panel h-100 mb-0"><h2>Kesehatan layanan</h2><ul class="stages">@foreach (['python' => 'Python AI service', 'queue' => 'Queue worker', 'database' => 'Database', 'ffmpeg' => 'FFmpeg', 'storage' => 'Penyimpanan'] as $k => $l)<li style="grid-template-columns: 1fr auto"><span>{{ $l }}<span class="small muted d-block">{{ $health[$k]['message'] }}</span></span><x-tag :k="$health[$k]['status']" :label="['ok' => 'Normal', 'degraded' => 'Terbatas', 'down' => 'Bermasalah'][$health[$k]['status']] ?? $health[$k]['status']" /></li>@endforeach</ul></div></div>
    <div class="col-xl-4 col-md-6"><div class="panel h-100 mb-0"><h2>Proses AI</h2><dl class="dl">@foreach (\App\Support\Labels::JOB_STATUS as $k => $l)<dt>{{ $l }}</dt><dd class="tabular">{{ $jobs[$k] ?? 0 }}</dd>@endforeach</dl></div></div>
    <div class="col-xl-4 col-md-6"><div class="panel h-100 mb-0"><h2>Laporan dan penyimpanan</h2><dl class="dl">@foreach (\App\Support\Labels::REPORT_STATUS as $k => $l)<dt>{{ $l }}</dt><dd class="tabular">{{ $reports[$k] ?? 0 }}</dd>@endforeach<dt>Barang bukti asli</dt><dd>{{ $F::bytes($storage['original']) }}</dd><dt>Berkas turunan</dt><dd>{{ $F::bytes($storage['derived']) }}</dd><dt>Ruang kosong</dt><dd>{{ $F::bytes($storage['free']) }}</dd></dl></div></div>
    @foreach (['monthly' => ['Registrasi dan laporan 12 bulan terakhir', '', 'col-xl-8'], 'status' => ['Status kasus', 'kasus', 'col-xl-4'], 'institution' => ['Pemohon per institusi', 'pemohon', 'col-xl-4'], 'format' => ['Format audio', 'berkas', 'col-xl-4'], 'workload' => ['Beban pemeriksa', 'kasus', 'col-xl-4'], 'duration' => ['Lama pemrosesan AI terakhir', 'detik', 'col-xl-4']] as $k => [$title, $unit, $col])
    <div class="{{ $col }} col-md-6"><div class="panel h-100 mb-0"><h2>{{ $title }}</h2>
        @if ($k === 'monthly' || $charts[$k]['values'])<div class="chart"><canvas data-chart="{{ $k }}" data-unit="{{ $unit }}" role="img" aria-label="{{ $title }}"></canvas></div>
        <details class="chart-data"><summary>Lihat sebagai tabel</summary><table class="table table-sm"><tbody>@foreach ($charts[$k]['labels'] as $i => $l)<tr><td>{{ $l }}</td>@if ($k === 'monthly')<td>{{ $charts[$k]['registrasi'][$i] }} registrasi</td><td>{{ $charts[$k]['laporan'][$i] }} laporan</td>@else<td class="tabular">{{ $F::number($charts[$k]['values'][$i], 0) }} {{ $unit }}</td>@endif</tr>@endforeach</tbody></table></details>
        @else<div class="empty">Belum ada data.</div>@endif</div></div>
    @endforeach
</div>
<script type="application/json" id="charts">@json($charts, JSON_HEX_TAG | JSON_HEX_AMP)</script>
</x-layout.app>
