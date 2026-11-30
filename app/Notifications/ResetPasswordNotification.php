<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** RF-04: correo con el enlace para restablecer la contraseña, en español y con el plazo de caducidad que fija `config/auth.php`. */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Restablezca su contraseña · Trayectoria Estudiantil')
            ->greeting('Hola, '.$notifiable->name)
            ->line('Recibimos una solicitud para restablecer la contraseña de su cuenta.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line("Este enlace caduca en {$minutes} minutos y solo puede usarse una vez.")
            ->line('Si usted no lo pidió, ignore este mensaje: su contraseña no cambiará.')
            ->salutation('Coordinación académica');
    }

    /**
     * El enlace con el token se arma SIEMPRE desde `APP_URL`. El generador de URL de Laravel usaría el host de la petición, y ese lo controla
     * quien la envía (cabecera `Host` o `X-Forwarded-Host`): con un `Host` falso el correo, auténtico y con un token válido, apuntaría al
     * servidor del atacante, que leería el token cuando la víctima pulse el botón.
     */
    protected function resetUrl($notifiable): string
    {
        return rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);
    }
}
