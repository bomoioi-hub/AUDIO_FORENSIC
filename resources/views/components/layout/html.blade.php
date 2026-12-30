@props(['title' => null, 'js' => []])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' | ' : '' }}{{ $setting('app_name') }}</title>
    <link rel="icon" href="{{ $institution->favicon_path ? route('asset', 'favicon') : asset('favicon.svg') }}">
    <script src="{{ asset('js/theme.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js', ...array_map(fn ($f) => "resources/js/$f.js", (array) $js)])
</head>
<body>
{{ $slot }}
<div class="modal fade" id="confirm" tabindex="-1" aria-labelledby="confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-body pt-4"><h2 id="confirm-title">Konfirmasi</h2><p class="mb-0" data-text></p></div>
        <div class="modal-footer border-0"><button type="button" class="btn btn-quiet" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-primary" data-yes>Ya, lanjutkan</button></div>
    </div></div>
</div>
</body>
</html>
