<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $res = $next($request);

        $res->headers->set('X-Content-Type-Options', 'nosniff');
        $res->headers->set('X-Frame-Options', 'DENY');
        $res->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->headers->set('Permissions-Policy', 'geolocation=(), camera=(), microphone=()');
        // Content-Security-Policy: skrip hanya boleh dari server sendiri dan 2 CDN yang dipakai
        $res->headers->set('Content-Security-Policy',
            "default-src 'self'; "
          . "script-src 'self' https://cdn.jsdelivr.net https://unpkg.com; "
          . "style-src 'self' 'unsafe-inline' https://unpkg.com; "
          . "img-src 'self' data: https://*.tile.openstreetmap.org https://unpkg.com; "
          . "connect-src 'self'; frame-ancestors 'none'");

        if (app()->isProduction()) {
            $res->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        return $res;
    }
}