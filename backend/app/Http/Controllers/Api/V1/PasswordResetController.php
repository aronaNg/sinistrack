<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ResetUserPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        // On ignore volontairement le statut : la réponse est la même pour tout le monde
        Password::sendResetLink([
            'email' => $request->validated('email'),
            'is_active' => true,
        ]);

        return response()->json([
            'message' => "Si un compte actif correspond à cette adresse, un email de réinitialisation vient d'être envoyé.",
        ]);
    }

    public function reset(ResetPasswordRequest $request, ResetUserPassword $action): JsonResponse
    {
        $status = $action->handle($request->validated());

        if ($status !== Password::PASSWORD_RESET) {
            // Jeton invalide, expiré, adresse inconnue ou compte désactivé : même message
            throw ValidationException::withMessages([
                'email' => ['Ce lien de réinitialisation est invalide ou a expiré.'],
            ]);
        }

        return response()->json([
            'message' => 'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.',
        ]);
    }
}