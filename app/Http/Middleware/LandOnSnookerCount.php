<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard shows sales. A user whose only access is the snooker count is sent straight to
 * it instead, whether they log in or open /dashboard.
 */
class LandOnSnookerCount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $user->onlyCanView('snooker_count')) {
            return redirect()->route('snooker-count');
        }

        return $next($request);
    }
}
