<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">@include('pdf.style')</head><body><h1>{{ mb_strtoupper($title) }}<br>{{ $e->evidence_number }}</h1>
@include('pdf.kv', ['rows' => ['Nomor kasus' => $e->case->case_number, 'Berkas' => $e->file->original_name, 'Durasi' => \App\Support\Format::time($e->file->duration)]])<p class="hash">SHA-256 {{ chunk_split($e->file->sha256, 32, ' ') }}</p>
@if ('metadata' === 'transcript')<div class="box">{{ $transcription->validated_at ? 'Divalidasi pemeriksa pada '.\App\Support\Format::date($transcription->validated_at).'.' : 'HASIL AI YANG BELUM DIVALIDASI PEMERIKSA.' }}</div>@endif
@include('pdf.metadata-table')</body></html>
