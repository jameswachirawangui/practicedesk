<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Limits the request to the signed-in person's firm, and signs out anyone who has been deactivated. */
class SetFirm
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $user->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Please sign in again.'], 401)
                : redirect()->route('login')->withErrors(['email' => 'Your account is not active. Ask a partner at your firm.']);
        }
        Tenant::set($user->firm);
        try {
            return $next($request);
        } finally {
            // Nothing carries over where one process serves many requests. Streamed downloads set it again.
            if (! app()->runningUnitTests()) {
                app()->terminating(fn () => Tenant::set(null));
            }
        }
    }
}
