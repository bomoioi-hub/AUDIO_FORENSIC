<x-layout.public title="Cek status pemeriksaan">
<div class="panel" style="max-width: 32rem"><form method="post" action="{{ route('status.open') }}">@csrf
    <x-input name="registration_number" label="Nomor registrasi" required placeholder="AF-{{ now()->year }}-000001" autocomplete="off" class="mono" /><x-input name="access_code" label="Kode akses" type="password" required autocomplete="off" />
    <button class="btn btn-primary">Buka status</button></form></div>
@if ($open->isNotEmpty())<div class="panel"><div class="panel-head"><h2>Terbuka pada peramban ini</h2><form method="post" action="{{ route('status.close') }}">@csrf<button class="btn btn-sm btn-quiet">Tutup akses</button></form></div>
@foreach ($open as $o)<div class="d-flex justify-content-between gap-3 border-top py-2"><a class="mono" href="{{ route('status.show', $o) }}">{{ $o->registration_number }}</a><x-tag :k="$o->case->status" list="CASE_STATUS" /></div>@endforeach</div>@endif
</x-layout.public>
