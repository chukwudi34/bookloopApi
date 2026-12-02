<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderHandoverCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly Order $order,
        private readonly string $buyerName,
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
            ->subject("Handover code for order {$this->order->reference}")
            ->view('emails.order-handover-code', [
                'code' => $this->code,
                'name' => $notifiable->name ?? 'there',
                'reference' => $this->order->reference,
                'buyerName' => $this->buyerName,
                'total' => '₦'.number_format($this->order->total_kobo / 100),
                'itemCount' => $this->order->items->sum('quantity'),
                'ordersUrl' => rtrim((string) config('bookloop.frontend_url'), '/').'/orders',
            ]);
    }
}
