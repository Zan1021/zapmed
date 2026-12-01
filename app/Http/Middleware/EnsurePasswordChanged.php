<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account created with an emailed temporary password may only use the profile page
 * (to set its own password), the 2FA challenge and logout until the password is changed.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('profile', 'logout', 'two-factor.*') || $request->is('livewire/*')) {
            return $next($request);
        }

        return redirect()->route('profile');
    }
}
