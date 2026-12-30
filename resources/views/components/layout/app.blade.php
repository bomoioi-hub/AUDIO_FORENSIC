@props(['title', 'sub' => null, 'js' => [], 'actions' => null])
@php($nav = [
    'Kerja' => [['dashboard', 'Dasbor', 'speedometer2', 'dashboard.view'], ['registrations.index', 'Registrasi', 'person-lines-fill', 'registrations.manage'], ['cases.index', 'Kasus', 'folder2-open', null], ['evidence.index', 'Barang bukti', 'soundwave', null], ['jobs.index', 'Proses AI', 'cpu', 'jobs.monitor'], ['reports.index', 'Laporan', 'file-earmark-text', null], ['evaluations.index', 'Evaluasi model', 'clipboard-data', 'evaluation.manage']],
    'Administrasi' => [['institutions.index', 'Institusi', 'building', 'institutions.manage'], ['privacy.index', 'Permintaan privasi', 'shield-lock', 'privacy.manage'], ['users.index', 'Pengguna', 'people', 'users.manage'], ['roles.index', 'Role dan permission', 'key', 'roles.manage'], ['templates.index', 'Template laporan', 'layout-text-window', 'templates.manage'], ['audit.index', 'Audit log', 'journal-check', 'audit.view'], ['settings.edit', 'Pengaturan', 'sliders', 'settings.manage'], ['backups.index', 'Cadangan', 'hdd-stack', 'backup.manage']],
])
<x-layout.html :title="$title" :js="$js">
<div class="shell">
    <aside class="side" id="side">
        <a class="brand" href="{{ route('home.user') }}"><x-brand /></a>
        <nav aria-label="Menu utama">
            @if (auth()->user()->isStaff())
                @foreach ($nav as $group => $items)
                    @php($show = array_filter($items, fn ($i) => ! $i[3] || auth()->user()->can($i[3])))
                    @if ($show)<div class="group">{{ $group }}</div>@endif
                    @foreach ($show as [$route, $label, $icon])
                        <a href="{{ route($route) }}" @if (request()->routeIs(explode('.', $route)[0].($route === 'dashboard' ? '' : '.*'))) aria-current="page" @endif><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>
                    @endforeach
                @endforeach
            @endif
            @if (auth()->user()->hasRole('applicant'))
                <div class="group">Pemohon</div>
                <a href="{{ route('history') }}" @if (request()->routeIs('history')) aria-current="page" @endif><i class="bi bi-clock-history"></i>Riwayat pemeriksaan</a>
                <a href="{{ route('register') }}"><i class="bi bi-plus-circle"></i>Registrasi baru</a>
            @endif
        </nav>
    </aside>
    <div class="main">
        <div class="bar">
            <button class="btn btn-sm btn-quiet d-lg-none me-auto" type="button" data-side-toggle aria-controls="side" aria-label="Buka menu"><i class="bi bi-list"></i></button>
            <button class="btn btn-sm btn-quiet" type="button" data-theme-toggle aria-label="Ganti tema terang atau gelap"><i class="bi bi-circle-half"></i></button>
            <div class="dropdown" data-bell="{{ route('notifications.unread') }}">
                <button class="btn btn-sm btn-quiet" type="button" data-bs-toggle="dropdown" aria-label="Notifikasi"><i class="bi bi-bell"></i> <span data-count class="tabular"></span></button>
                <div class="dropdown-menu dropdown-menu-end" style="width: 330px"><div data-latest></div><a class="dropdown-item border-top mt-1" href="{{ route('notifications') }}">Lihat semua</a></div>
            </div>
            <div class="dropdown">
                <button class="btn btn-sm btn-quiet dropdown-toggle" type="button" data-bs-toggle="dropdown">{{ auth()->user()->name }}</button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="px-3 py-1 small muted">{{ auth()->user()->roles->pluck('label')->implode(', ') }}</div>
                    <a class="dropdown-item" href="{{ route('account.show') }}">Akun dan keamanan</a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item">Keluar</button></form>
                </div>
            </div>
        </div>
        <main class="content">
            <div class="page-head"><div><h1>{{ $title }}</h1>@if ($sub)<p>{{ $sub }}</p>@endif</div>@if ($actions)<div class="d-flex flex-wrap gap-2">{{ $actions }}</div>@endif</div>
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>
</x-layout.html>
