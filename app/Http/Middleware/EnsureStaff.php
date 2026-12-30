<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureStaff
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (! $u->is_active) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }

            return $request->expectsJson() ? abort(403, 'Akun tidak aktif.') : redirect()->route('login')->withErrors(['email' => 'Akun Anda tidak aktif. Hubungi administrator.']);
        }
        abort_unless($u->isStaff(), 403);
        if ($this->settings->bool('require_2fa') && ! $u->two_factor_confirmed_at && ! $request->routeIs('account.*')) {
            return redirect()->route('account.show')->with('error', 'Aktifkan verifikasi dua langkah sebelum melanjutkan.');
        }

        return $next($request);
    }
}
