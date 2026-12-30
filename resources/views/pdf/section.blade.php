@forelse ($paras($k) as $p)<p>{!! nl2br(e($p)) !!}</p>@empty<p class="muted">{{ $final ? 'Tidak ada catatan pada bagian ini.' : '(Belum diisi pemeriksa.)' }}</p>@endforelse
