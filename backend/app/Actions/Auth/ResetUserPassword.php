<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetUserPassword
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  Données validées (token, email, password, password_confirmation)
     * @return string Statut du broker : Password::PASSWORD_RESET en cas de succès
     */
    public function handle(array $data): string
    {
        // is_active est posé par le serveur : un compte désactivé ne peut pas réinitialiser son mot de passe
        $credentials = Arr::only($data, ['email', 'password', 'password_confirmation', 'token']) + ['is_active' => true];

        return Password::reset($credentials, function (User $user, string $password) {
            DB::transaction(function () use ($user, $password) {
                $user->forceFill([
                    'password' => $password, // haché par le cast « hashed »
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                $this->audit->record('auth.password_reset', $user, null, null, $user);
            });

            event(new PasswordReset($user));
        });
    }
}