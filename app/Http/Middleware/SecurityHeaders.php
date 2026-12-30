<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next)
    {
        config(['session.lifetime' => $this->settings->int('session_timeout')]);
        $r = $next($request);
        foreach ([
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; connect-src 'self' blob:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
        ] as $k => $v) {
            $r->headers->set($k, $v);
        }
        if (! $r->headers->has('Cache-Control') || str_contains((string) $r->headers->get('Content-Type'), 'text/html')) {
            $r->headers->set('Cache-Control', 'no-store, private');
        }

        return $r;
    }
}
