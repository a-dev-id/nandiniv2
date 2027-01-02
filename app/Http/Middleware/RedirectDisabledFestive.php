<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RedirectDisabledFestive
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (config('features.disable_festive_feature')) {
            // Temporary (302) redirect: the pages return next season, so browsers must not cache it.
            return redirect()->route('home');
        }

        return $next($request);
    }
}
