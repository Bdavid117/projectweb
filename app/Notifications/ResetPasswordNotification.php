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
}
