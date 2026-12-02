<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly int $expiresInMinutes,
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
        return (new MailMessage)
            ->subject('Your BookLoop verification code')
            ->view('emails.verify-email', [
                'code' => $this->code,
                'name' => $notifiable->name ?? 'there',
                'expiresInMinutes' => $this->expiresInMinutes,
                'verifyUrl' => rtrim((string) config('bookloop.frontend_url'), '/').'/auth',
            ]);
    }
}
