<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Messages in the language of the app. Stored notifications stay Arabic. */
class ApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->header('X-App-Language') === 'en' ? 'en' : 'ar');

        return $next($request);
    }
}
