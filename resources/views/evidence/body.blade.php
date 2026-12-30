@foreach ($active as $j)<div class="note mb-3" @if ($staff) data-job="{{ route('exam.job', [$e, $j]) }}" @endif><span data-job-text aria-live="polite">{{ \App\Services\AnalysisPipeline::TYPES[$j->type] }}: {{ $L::get('JOB_STATUS', $j->status) }}</span></div>@endforeach
@if ($e->pipeline?->status === 'failed' && $staff)<div class="note warn mb-3">Pemeriksaan otomatis gagal: {{ $e->pipeline->error_message }} @if ($can['examine'] || auth()->user()->can('jobs.monitor'))<form class="d-inline" method="post" action="{{ route('jobs.resume', $e->pipeline) }}">@csrf<button class="btn btn-sm btn-quiet">Lanjutkan dari tahap yang gagal</button></form>@endif</div>@endif
@if ($hasAudio)
<section class="player" aria-label="Pemutar audio">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <button class="btn btn-primary" id="play" type="button" aria-label="Putar"><i class="bi bi-play-fill"></i></button><button class="btn btn-quiet" id="stop" type="button" aria-label="Berhenti"><i class="bi bi-stop-fill"></i></button>
        <button class="btn btn-quiet" type="button" data-skip="-5" aria-label="Mundur 5 detik">−5</button><button class="btn btn-quiet" type="button" data-skip="5" aria-label="Maju 5 detik">+5</button>
        <span class="clock mx-2"><span id="clock">00:00:00.000</span> <span class="muted small">/ {{ $F::time($file->duration) }}</span></span>
        <label class="small">Kecepatan <select class="form-select form-select-sm d-inline-block w-auto" id="speed">@foreach (['0.5', '0.75', '1', '1.25', '1.5', '2'] as $s)<option value="{{ $s }}" @selected($s === '1')>{{ str_replace('.', ',', $s) }}×</option>@endforeach</select></label>
        <label class="small">Volume <input type="range" id="volume" min="0" max="1" step="0.05" value="0.9"></label><label class="small">Zoom <input type="range" id="zoom" min="0" max="400" step="5" value="0"></label>
        <button class="btn btn-sm btn-quiet" id="loop" type="button" aria-pressed="false">Ulangi</button>
        <span class="small muted ms-auto">Rentang: <span id="selection" class="tabular">belum ada</span> <button class="btn btn-sm btn-link p-0 align-baseline" id="clear" type="button">bersihkan</button></span>
    </div>
    <div id="wave"></div><div id="player-error" class="text-danger small" hidden></div><div class="small muted">Seret pada gelombang untuk memilih rentang. Spasi memutar atau menjeda, panah kiri dan kanan berpindah dua detik.</div>
</section>
@endif
<ul class="nav tabs" role="tablist">@foreach ($tabs as $k => $l)<li role="presentation"><button class="nav-link {{ $loop->first ? 'active' : '' }}" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#{{ $k }}">{{ $l }}</button></li>@endforeach</ul>
<div class="tab-content">@foreach ($tabs as $k => $l)<div class="tab-pane {{ $loop->first ? 'active' : '' }}" id="{{ $k }}" role="tabpanel" aria-label="{{ $l }}">@include("evidence.tabs.$k")</div>@endforeach</div>
@php
    $payload = [
    'audio' => $hasAudio ? route('evidence.stream', $e) : null, 'duration' => (float) $file->duration, 'peaks' => $wf ? ['min' => $wf['min'], 'max' => $wf['max']] : null,
    'segments' => $segments->map(fn ($s) => ['id' => $s->id, 's' => (float) $s->start_time, 'e' => (float) $s->end_time, 't' => $s->text, 'p' => $s->speaker_id, 'k' => $s->kind, 'x' => (bool) $s->is_edited])->values(),
    'speakers' => (object) $speakers->mapWithKeys(fn ($s) => [$s->id => ['label' => $s->label, 'color' => $s->color]])->all(), 'words' => (object) $words->all(),
    'bookmarks' => $staff ? $e->bookmarks()->with('user')->orderBy('time')->get()->map(fn ($b) => ['id' => $b->id, 'time' => (float) $b->time, 'label' => $b->label.' ('.$b->user->name.')', 'own' => $b->user_id === auth()->id()]) : [],
    'routes' => $staff ? ['segment' => url("pemeriksaan/{$e->uuid}/segmen"), 'bookmark' => route('exam.bookmark', $e), 'assistant' => route('exam.assistant', $e)] : (object) [],
];
@endphp
<script type="application/json" id="exam-data">@json($payload, JSON_HEX_TAG | JSON_HEX_AMP)</script>
@if ($can['examine'])
<x-modal id="run" title="Jalankan analisis" :action="route('exam.run', $e)" submit="Masukkan ke antrean" size="modal-lg"><p class="muted">Hasil lama tetap tersimpan pada riwayat. Koreksi transkripsi yang sudah dibuat tidak ikut berpindah ke transkripsi baru.</p>
    <x-input name="type" label="Jenis proses" :options="array_intersect_key(\App\Services\AnalysisPipeline::TYPES, array_flip(['pipeline', 'transcribe', 'diarize', 'analyze']))" />
    <div class="row"><div class="col-md-4"><x-input name="model" label="Model transkripsi" :options="config('afai.settings.ai_model')[6]" :value="$setting('ai_model')" /></div><div class="col-md-4"><x-input name="language" label="Bahasa" :options="config('afai.settings.ai_language')[6]" :value="$setting('ai_language')" /></div><div class="col-md-4"><x-input name="device" label="Perangkat" :options="config('afai.settings.ai_device')[6]" :value="$setting('ai_device')" /></div>
    <div class="col-md-4"><x-input name="mode" label="Mode performa" :options="config('afai.settings.ai_mode')[6]" :value="$setting('ai_mode')" /></div><div class="col-md-4"><x-input name="num_speakers" label="Jumlah pembicara" type="number" min="0" max="20" :value="$setting('ai_num_speakers')" help="Nol berarti otomatis" /></div><div class="col-md-4"><x-input name="threshold" label="Ambang klaster" type="number" step="0.05" min="0.1" max="0.95" :value="$setting('ai_diarization_threshold')" /></div>
    <div class="col-md-4"><x-input name="silence_threshold_db" label="Ambang hening (dBFS)" type="number" step="0.5" :value="$setting('silence_threshold_db')" /></div><div class="col-md-4"><x-input name="silence_min_duration" label="Hening minimum (detik)" type="number" step="0.05" :value="$setting('silence_min_duration')" /></div><div class="col-md-4"><x-input name="background_change_db" label="Perubahan latar (dB)" type="number" step="0.5" :value="$setting('background_change_db')" /></div></div></x-modal>
@endif
