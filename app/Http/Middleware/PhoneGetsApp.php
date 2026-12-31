<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends phones from the home page to the web build of the guest app (public/app).
 * ?web=1 keeps the full website on that phone, ?web=0 goes back to the app.
 */
class PhoneGetsApp
{
    private const COOKIE = 'full_site';

    public function handle(Request $request, Closure $next): Response
    {
        $choice = $request->query('web');

        if ($choice === '1') {
            return $next($request)->withCookie(cookie(self::COOKIE, '1', 60 * 24 * 365));
        }

        if (! $this->wantsApp($request, $choice)) {
            return $next($request);
        }

        $response = redirect(url('app').'/')->withHeaders(['Vary' => 'User-Agent', 'Cache-Control' => 'no-store']);

        return $choice === '0' ? $response->withoutCookie(self::COOKIE) : $response;
    }

    private function wantsApp(Request $request, mixed $choice): bool
    {
        // Only after the app has been built and uploaded
        if (! is_file(public_path('app/index.html'))) {
            return false;
        }

        $agent = (string) $request->userAgent();
        $isPhone = preg_match('/iPhone|iPod|Android.+Mobile/i', $agent) === 1;
        // Search engines keep indexing the website
        $isBot = preg_match('/bot|crawl|spider|facebookexternalhit/i', $agent) === 1;

        if (! $isPhone || $isBot) {
            return false;
        }

        if ($choice === '0') {
            return true;
        }

        $staff = $request->user() && $request->user()->role !== 'guest';

        // A search on the website (?city=...) or a message after an action stays on the website
        return ! $staff
            && ! $request->cookie(self::COOKIE)
            && $request->query() === []
            && ! $request->session()->hasAny(['success', 'error']);
    }
}
