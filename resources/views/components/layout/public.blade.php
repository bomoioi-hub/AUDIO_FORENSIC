@props(['title' => null, 'js' => [], 'wide' => false])
<x-layout.html :title="$title" :js="$js">
<header class="topbar"><div class="container d-flex flex-wrap align-items-center gap-2 py-2">
    <a class="brand me-auto" href="{{ route('landing') }}"><x-brand /></a>
    <a class="btn btn-sm" href="{{ route('register') }}">Registrasi</a><a class="btn btn-sm" href="{{ route('status.form') }}">Status</a>
    @auth<a class="btn btn-sm" href="{{ route('home.user') }}">Ruang kerja</a>@else<a class="btn btn-sm" href="{{ route('login') }}">Login</a>@endauth
    <button class="btn btn-sm" type="button" data-theme-toggle aria-label="Ganti tema terang atau gelap"><i class="bi bi-circle-half"></i></button>
</div></header>
@if ($wide)
    @if (session('success') || session('error'))<div class="container pt-3"><x-flash /></div>@endif
    <main>{{ $slot }}</main>
@else
    <main class="container py-4" style="max-width: 920px; min-height: 70vh">@if ($title)<h1 class="mb-3">{{ $title }}</h1>@endif<x-flash />{{ $slot }}</main>
@endif
<footer class="foot"><div class="container d-flex flex-wrap gap-3 justify-content-between"><span>{{ $institution->name }}</span><span><a href="{{ route('privacy') }}">Kebijakan privasi</a> &nbsp; Versi {{ config('afai.version') }}</span></div></footer>
</x-layout.html>
