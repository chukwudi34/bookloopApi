<?php

namespace App\Services\Settlement;

use App\Models\Order;
use App\Models\Settlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SettlementService
{
    public function createForOrder(Order $order): void
    {
        $holdHours = (int) config('bookloop.settlement_hold_hours');

        foreach ($order->items as $item) {
            Settlement::query()->firstOrCreate(
                ['order_item_id' => $item->id],
                [
                    'seller_id' => $item->seller_id,
                    'amount_kobo' => $item->subtotal_kobo,
                    'platform_fee_kobo' => 0,
                    'status' => 'pending',
                    'available_at' => now()->addHours($holdHours),
                ]
            );
        }
    }

    /**
     * Release every settlement for a delivered order.
     */
    public function releaseForOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            Settlement::query()
                ->whereIn('order_item_id', $order->items()->pluck('id'))
                ->where('status', 'pending')
                ->update([
                    'status' => 'available',
                    'released_at' => now(),
                ]);

            $order->items()->update(['settlement_status' => 'released']);
        });
    }

    public function markRefunded(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            Settlement::query()
                ->whereIn('order_item_id', $order->items()->pluck('id'))
                ->whereIn('status', ['pending', 'available'])
                ->update(['status' => 'refunded']);

            $order->items()->update(['settlement_status' => 'refunded']);
        });
    }

    /**
     * Release settlements whose hold period has elapsed.
     */
    public function releaseDue(): int
    {
        $due = Settlement::query()
            ->where('status', 'pending')
            ->whereNotNull('available_at')
            ->where('available_at', '<=', now())
            ->whereHas('orderItem.order', fn ($query) => $query->where('status', 'delivered'))
            ->get();

        foreach ($due as $settlement) {
            $settlement->forceFill(['status' => 'available', 'released_at' => now()])->save();
            $settlement->orderItem?->forceFill(['settlement_status' => 'released'])->save();
        }

        return $due->count();
    }

    /**
     * @return array{available_kobo: int, pending_kobo: int, paid_out_kobo: int}
     */
    public function balancesFor(User $seller): array
    {
        $query = Settlement::query()->where('seller_id', $seller->id);

        return [
            'available_kobo' => (int) (clone $query)->where('status', 'available')->sum('amount_kobo'),
            'pending_kobo' => (int) (clone $query)->where('status', 'pending')->sum('amount_kobo'),
            'paid_out_kobo' => (int) (clone $query)->where('status', 'paid')->sum('amount_kobo'),
        ];
    }
}
