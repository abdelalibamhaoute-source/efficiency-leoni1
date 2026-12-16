<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mot de passe temporaire : le compte doit le changer dans les 3 heures.
 * Passé ce délai, le compte est désactivé et seul l'administrateur peut le réactiver.
 */
class EnsurePasswordIsCurrent
{
    /** Routes accessibles tant que le mot de passe temporaire n'est pas changé. */
    private const ALLOWED = ['api/me', 'api/logout', 'api/profile/password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        if ($user->password_expires_at && now()->greaterThan($user->password_expires_at)) {
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
            AuditLogger::record($user, 'user.locked_password_expired', $user);

            return response()->json([
                'message' => 'Le délai pour changer le mot de passe est dépassé. Votre compte est désactivé : contactez le responsable.',
                'code' => 'password_expired',
            ], 423);
        }

        if ($request->is(...self::ALLOWED)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Vous devez changer votre mot de passe avant de continuer.',
            'code' => 'password_change_required',
            'expires_at' => $user->password_expires_at?->toIso8601String(),
        ], 403);
    }
}
