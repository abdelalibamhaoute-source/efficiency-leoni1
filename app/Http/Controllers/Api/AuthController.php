<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Authentifier un utilisateur et générer un token Sanctum.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        /** @var User|null $user */
        $user = User::with('team')->where('email', $request->email)->first();

        // Le mot de passe est vérifié AVANT l'état du compte : un visiteur anonyme
        // ne doit pas savoir qu'un e-mail existe ou qu'un compte est désactivé.
        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        // Mot de passe temporaire non changé dans le délai : le compte est désactivé.
        if ($user->must_change_password && $user->password_expires_at && now()->greaterThan($user->password_expires_at)) {
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
            \App\Services\AuditLogger::record($user, 'user.locked_password_expired', $user);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Votre compte est désactivé.'], 403);
        }

        // Session unique : les anciens jetons sont révoqués.
        $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Connexion réussie.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Retourner les informations de l'utilisateur connecté.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('team');

        return response()->json(['user' => $this->userPayload($user)]);
    }

    /**
     * Déconnecter l'utilisateur courant.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * Représentation de l'utilisateur renvoyée au client (aucun champ sensible).
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => $user->is_active,
            'must_change_password' => (bool) $user->must_change_password,
            'password_expires_at' => $user->password_expires_at?->toIso8601String(),
            'team' => $user->team ? ['id' => $user->team->id, 'name' => $user->team->name] : null,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ];
    }
}
