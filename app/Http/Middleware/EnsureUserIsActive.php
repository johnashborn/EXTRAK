<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            return $this->signOut($request, 'Your account is deactivated.');
        }

        // The password was cleared for a new link: whoever is still signed in with the old one has to use the link.
        // Demo sign-in needs no password, so it is left alone there.
        if ($user !== null && $user->password === null && $user->auth_provider === 'local' && ! config('extrack.demo') && ! $request->routeIs('invites.*')) {
            return $this->signOut($request, 'Use the new link you were sent to set a password.');
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message): Response
    {
        // Not logout(): that also changes the remember_token, which the person's new link is made from.
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->withErrors(['email' => $message]);
    }
}
