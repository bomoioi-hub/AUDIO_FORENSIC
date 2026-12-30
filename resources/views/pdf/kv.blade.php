<table class="kv">@foreach ($rows as $k => $v)<tr><td>{{ $k }}</td><td>{{ $v === null || $v === '' ? '-' : $v }}</td></tr>@endforeach</table>
