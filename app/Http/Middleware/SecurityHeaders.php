<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $captcha = config('services.recaptcha.enabled')
            && $request->routeIs('login', 'login.*', 'password.recovery.create');

        $policy = [
            "default-src 'self'",
            "script-src 'nonce-{$nonce}' 'strict-dynamic'",
            "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com",
            "font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com",
            "img-src 'self' data:",
            "connect-src 'self'".($captcha ? ' https://www.google.com/recaptcha/' : ''),
            "frame-src 'self'".($captcha ? ' https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/' : ''),
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
        ];

        if ($request->isSecure()) {
            $policy[] = 'upgrade-insecure-requests';
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Content-Security-Policy', implode('; ', $policy));
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), bluetooth=(), hid=(), serial=(), accelerometer=(), gyroscope=(), magnetometer=(), display-capture=(), midi=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Embedder-Policy', 'require-corp');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // Dynamic responses contain accounts, orders, receipts, or CSRF tokens.
        // Static assets served by the web server retain their normal caching.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
