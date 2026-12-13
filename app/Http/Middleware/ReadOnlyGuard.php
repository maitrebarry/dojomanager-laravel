<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comptes en lecture seule (vice-présidents de ligue) : toute requête qui modifie quelque chose
 * est refusée, sauf la déconnexion, la langue, le profil et le mot de passe du compte.
 */
class ReadOnlyGuard
{
    private const ALLOWED = ['logout', 'language.update', 'profile.update', 'password.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->isReadOnly() || $request->isMethodSafe() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.read_only.blocked')], 403);
        }

        return back()->with('error', __('messages.read_only.blocked'));
    }
}
