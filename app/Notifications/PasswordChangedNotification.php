<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordChangedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly bool $created = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $subject = $this->created
            ? 'Kata sandi akun ORBIÉ kamu telah dibuat'
            : 'Kata sandi akun ORBIÉ kamu telah diubah';

        $line = $this->created
            ? 'Kata sandi untuk akun '.$notifiable->email.' baru saja dibuat.'
            : 'Kata sandi untuk akun '.$notifiable->email.' baru saja diubah.';

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Hai '.$notifiable->name.',')
            ->line($line)
            ->line('Semua sesi lain sudah dikeluarkan. Kalau ini bukan kamu, segera hubungi tim ORBIÉ.')
            ->action('Buka akun', config('orbie.frontend_url').'/akun');
    }
}
