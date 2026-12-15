<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /** Le lien pointe vers la page React (même origine que l'API). */
    protected function resetUrl($notifiable): string
    {
        return rtrim(config('app.url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe Sinistrack')
            ->greeting('Bonjour,')
            ->line('Une réinitialisation de mot de passe a été demandée pour votre compte.')
            ->action('Réinitialiser mon mot de passe', $url)
            ->line("Ce lien est valable {$minutes} minutes et ne peut être utilisé qu'une seule fois.")
            ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez cet email : votre mot de passe ne sera pas modifié.")
            ->salutation("L'équipe Sinistrack");
    }
}