<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function login(LoginRequest $request): UserResource
    {
        // L'authentification par cookie exige une requête issue de la SPA (domaine « stateful » Sanctum)
        abort_unless($request->hasSession(), 400, 'Connexion réservée à l\'application web.');

        $credentials = [
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'is_active' => true,
        ];

        // Même réponse pour mot de passe erroné, email inconnu ou compte désactivé
        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => ['Identifiants incorrects.']]);
        }

        $request->session()->regenerate();

        $user = Auth::guard('web')->user();
        $this->audit->record('auth.login', $user);

        return new UserResource($user->load('expert'));
    }

    public function logout(Request $request): Response
    {
        $this->audit->record('auth.logout', $request->user());

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('expert'));
    }
}
