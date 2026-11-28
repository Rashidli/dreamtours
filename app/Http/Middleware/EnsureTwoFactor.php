<?php

namespace App\Http\Middleware;

use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After the password: people who need two-factor (high-privilege roles, or anyone who turned it on) must set it
 * up, then enter a code once per sign-in, before any admin page. Switched off by config for the test suite and
 * console tools; only the sign-in two-factor screens (two-factor.*) and logout stay reachable — the security page
 * (security.*, where it can be switched off) needs the code first.
 */
class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Console tools that render admin pages (no browser, no person) are not asked; web requests always are.
        $consoleTool = app()->runningInConsole() && !app()->runningUnitTests();
        if (!$user || $consoleTool || !config('auth.two_factor_enforced', true) || $request->routeIs('two-factor.*', 'logout') || !TwoFactor::required($user)) {
            return $next($request);
        }
        if (!TwoFactor::enabled($user)) {
            return $request->expectsJson() ? response()->json(['message' => 'Set up two-factor sign-in first.'], 403) : redirect()->route('two-factor.setup');
        }
        if (!$request->session()->get(TwoFactor::SESSION)) {
            if (!$request->expectsJson()) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return $request->expectsJson() ? response()->json(['message' => 'Enter your two-factor code.'], 403) : redirect()->route('two-factor.challenge');
        }

        return $next($request);
    }
}
