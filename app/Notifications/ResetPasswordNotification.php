<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $email,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = rtrim((string) config('bookloop.frontend_url'), '/')
            .'/auth/reset?'.http_build_query([
                'token' => $this->token,
                'email' => $this->email,
            ]);

        return (new MailMessage)
            ->subject('Reset your BookLoop password')
            ->view('emails.reset-password', [
                'name' => $notifiable->name ?? 'there',
                'resetUrl' => $resetUrl,
                'expiresInMinutes' => (int) config('auth.passwords.users.expire', 60),
            ]);
    }
}
