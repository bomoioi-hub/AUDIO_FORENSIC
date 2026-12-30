@php($F = \App\Support\Format::class)
<table class="grid small"><thead><tr><th style="width: 5%">No</th><th style="width: 13%">Mulai</th><th style="width: 13%">Selesai</th><th style="width: 14%">Pembicara</th><th>Percakapan</th></tr></thead><tbody>
@foreach ($segs->values() as $i => $s)<tr><td>{{ $i + 1 }}</td><td class="nowrap">{{ $F::time($s->start_time) }}</td><td class="nowrap">{{ $F::time($s->end_time) }}</td><td>{{ $s->speaker?->label ?? '-' }}</td><td>{{ $s->text }}{{ $s->is_edited ? ' *' : '' }}</td></tr>@endforeach</tbody></table>
<p class="small muted">Tanda * menunjukkan teks yang dikoreksi pemeriksa.</p>
