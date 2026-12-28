<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExistingAccountNotification extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kamu sudah punya akun ORBIÉ')
            ->greeting('Hai '.$notifiable->name.',')
            ->line('Email ini sudah terdaftar di ORBIÉ. Silakan masuk menggunakan kata sandi kamu, atau lewat Google.')
            ->action('Masuk', config('orbie.frontend_url').'/masuk')
            ->line('Kalau ini bukan kamu, abaikan email ini.');
    }
}
