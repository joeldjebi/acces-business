<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accès à l'espace de scan : compte scanner connecté, mot de passe provisoire déjà remplacé.
 */
class EnsureScanner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->isScanner()) {
            return redirect()->route('scan.login');
        }

        if ($user->must_change_password && !$request->routeIs('scan.password', 'scan.password.update', 'scan.logout')) {
            return redirect()->route('scan.password');
        }

        return $next($request);
    }
}
