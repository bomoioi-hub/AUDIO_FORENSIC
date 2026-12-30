<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureInstalled
{
    /** Installer hanya terbuka selama berkas penanda belum ada; sesudahnya seluruh rute installer menjawab 404. */
    public function handle(Request $request, Closure $next)
    {
        $installed = is_file(config('afai.installed_file'));
        if ($request->is('install', 'install/*')) {
            abort_if($installed, 404);

            return $next($request);
        }
        if (! $installed && ! $request->is('up')) {
            return $request->expectsJson() ? abort(503, 'Aplikasi belum diinstal.') : redirect('/install');
        }

        return $next($request);
    }
}
