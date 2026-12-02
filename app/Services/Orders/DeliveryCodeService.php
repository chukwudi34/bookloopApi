<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderHandoverCodeNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeliveryCodeService
{
    public const CODE_LENGTH = 4;

    /**
     * Create the handover code for a paid order and email it to every seller in
     * the order. The code is encrypted in the database so sellers can read it
     * again from their orders screen.
     */
    public function issue(Order $order): void
    {
        if ($order->delivery_code !== null || $order->delivered_at !== null) {
            return;
        }

        $code = $this->generateCode();

        $order->forceFill([
            'delivery_code' => $code,
            'delivery_code_issued_at' => now(),
        ])->save();

        $this->emailSellers($order, $code);
    }

    /**
     * Send the existing handover code to the sellers again.
     */
    public function resend(Order $order): bool
    {
        if ($order->delivered_at !== null || $order->delivery_code === null) {
            return false;
        }

        return $this->emailSellers($order, $order->delivery_code);
    }

    /**
     * A single use code; it is cleared as soon as the buyer confirms receipt.
     */
    public function verify(Order $order, string $code): bool
    {
        if ($order->delivery_code === null) {
            return false;
        }

        if (! hash_equals($order->delivery_code, $code)) {
            return false;
        }

        $order->forceFill([
            'delivery_code' => null,
            'delivered_at' => now(),
            'status' => 'delivered',
        ])->save();

        return true;
    }

    public function generateCode(): string
    {
        return str_pad(
            (string) random_int(0, (10 ** self::CODE_LENGTH) - 1),
            self::CODE_LENGTH,
            '0',
            STR_PAD_LEFT
        );
    }

    private function emailSellers(Order $order, string $code): bool
    {
        $order->loadMissing('items.seller', 'user');

        $sellers = $order->items
            ->map(fn ($item) => $item->seller)
            ->filter()
            ->unique('id');

        $sent = false;

        foreach ($sellers as $seller) {
            /** @var User $seller */
            try {
                $seller->notify(new OrderHandoverCodeNotification(
                    code: $code,
                    order: $order,
                    buyerName: $order->user?->name ?? 'A BookLoop parent',
                ));
                $sent = true;
            } catch (Throwable $exception) {
                Log::error('Could not email the BookLoop handover code.', [
                    'order_id' => $order->id,
                    'seller_id' => $seller->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $sent;
    }
}
