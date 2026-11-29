<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Correo de recuperación de contraseña en español (#46). El enlace es de un solo uso y caduca. */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Restablecer contraseña · Trayectoria Estudiantil')
            ->greeting('Hola, '.$notifiable->name)
            ->line('Recibimos una solicitud para restablecer la contraseña de su cuenta en Trayectoria Estudiantil.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line("El enlace caduca en {$minutes} minutos y solo se puede usar una vez.")
            ->line('Si usted no lo solicitó, ignore este mensaje: su contraseña no cambiará.')
            ->salutation('Coordinación del programa');
    }
}
