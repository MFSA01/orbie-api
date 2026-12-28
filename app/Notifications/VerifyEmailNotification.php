<?php

namespace App\Notifications;

use App\Auth\VerificationLink;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly VerificationLink $links) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi email ORBIÉ')
            ->greeting('Hai '.$notifiable->name.',')
            ->line('Terima kasih sudah mendaftar di ORBIÉ. Klik tombol di bawah untuk memverifikasi email kamu. Tautan ini berlaku selama 60 menit.')
            ->action('Verifikasi email', $this->links->emailUrl($notifiable))
            ->line('Kalau kamu tidak merasa mendaftar, abaikan email ini.');
    }
}
