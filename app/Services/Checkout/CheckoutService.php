<?php

namespace App\Services\Checkout;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Settlement\SettlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly SettlementService $settlements,
        private readonly DeliveryCodeService $deliveryCodes,
    ) {}

    public function cartFor(User $user): Cart
    {
        return Cart::query()->firstOrCreate(['user_id' => $user->id]);
    }

    /**
     * Build the checkout summary the frontend renders before paying.
     *
     * @return array{items: array<int, array<string, mixed>>, subtotal_kobo: int, delivery_fee_kobo: int, discount_kobo: int, total_kobo: int, delivery_option: string}
     */
    public function summary(User $user, string $deliveryOption = 'community', int $discountKobo = 0): array
    {
        $cart = $this->cartFor($user);
        $cart->load('items.listing.seller');

        $items = [];
        $subtotal = 0;

        foreach ($cart->items as $item) {
            $listing = $item->listing;

            if ($listing === null) {
                continue;
            }

            $lineTotal = $listing->price_kobo * $item->quantity;
            $subtotal += $lineTotal;

            $items[] = [
                'listing_id' => $listing->uuid,
                'title' => $listing->title,
                'seller_id' => $listing->seller_id,
                'seller_name' => $listing->seller?->name,
                'unit_price_kobo' => $listing->price_kobo,
                'quantity' => $item->quantity,
                'subtotal_kobo' => $lineTotal,
                'available' => $listing->isAvailable() && $listing->quantity >= $item->quantity,
                'status' => $listing->status,
            ];
        }

        $deliveryFee = (int) (config('bookloop.delivery_fees_kobo')[$deliveryOption]
            ?? config('bookloop.delivery_fees_kobo.community'));

        return [
            'items' => $items,
            'subtotal_kobo' => $subtotal,
            'delivery_fee_kobo' => $deliveryFee,
            'discount_kobo' => $discountKobo,
            'total_kobo' => max(0, $subtotal + $deliveryFee - $discountKobo),
            'delivery_option' => $deliveryOption,
        ];
    }

    /**
     * @param  array{delivery_option: string, delivery_address: string, payment_method: string, discount_kobo?: int}  $data
     */
    public function createOrder(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data): Order {
            $cart = $this->cartFor($user);
            $cart->load('items');

            if ($cart->items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['Your cart is empty.']]);
            }

            $subtotal = 0;
            $prepared = [];

            foreach ($cart->items as $item) {
                /** @var Listing $listing */
                $listing = Listing::query()
                    ->whereKey($item->listing_id)
                    ->lockForUpdate()
                    ->first();

                if ($listing === null) {
                    throw ValidationException::withMessages([
                        'cart' => ['One of the books in your cart is no longer available.'],
                    ]);
                }

                if (! $listing->isAvailable()) {
                    throw ValidationException::withMessages([
                        'cart' => ["\"{$listing->title}\" is no longer available."],
                    ]);
                }

                if ($listing->quantity < $item->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ["Only {$listing->quantity} copy(ies) of \"{$listing->title}\" remain."],
                    ]);
                }

                if ($listing->seller_id === $user->id) {
                    throw ValidationException::withMessages([
                        'cart' => ['You cannot buy your own listing.'],
                    ]);
                }

                $lineTotal = $listing->price_kobo * $item->quantity;
                $subtotal += $lineTotal;

                $prepared[] = ['listing' => $listing, 'quantity' => $item->quantity, 'line_total' => $lineTotal];
            }

            $deliveryOption = (string) $data['delivery_option'];
            $deliveryFee = (int) (config('bookloop.delivery_fees_kobo')[$deliveryOption]
                ?? config('bookloop.delivery_fees_kobo.community'));
            $discount = max(0, (int) ($data['discount_kobo'] ?? 0));
            $total = max(0, $subtotal + $deliveryFee - $discount);

            $order = Order::query()->create([
                'reference' => $this->generateReference(),
                'user_id' => $user->id,
                'subtotal_kobo' => $subtotal,
                'delivery_fee_kobo' => $deliveryFee,
                'discount_kobo' => $discount,
                'total_kobo' => $total,
                'currency' => (string) config('bookloop.currency'),
                'delivery_option' => $deliveryOption,
                'delivery_address' => (string) $data['delivery_address'],
                'payment_method' => (string) ($data['payment_method'] ?? 'paystack'),
                'status' => 'pending',
            ]);

            foreach ($prepared as $row) {
                /** @var Listing $listing */
                $listing = $row['listing'];

                $order->items()->create([
                    'listing_id' => $listing->id,
                    'seller_id' => $listing->seller_id,
                    'title' => $listing->title,
                    'cover_path' => $listing->images()->value('path'),
                    'unit_price_kobo' => $listing->price_kobo,
                    'quantity' => $row['quantity'],
                    'subtotal_kobo' => $row['line_total'],
                    'settlement_status' => 'pending',
                ]);
            }

            return $order->load('items');
        });
    }

    /**
     * Apply a verified payment to an order. Safe to call repeatedly.
     */
    public function markOrderPaid(Order $order, Payment $payment): void
    {
        DB::transaction(function () use ($order, $payment): void {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $payment->forceFill([
                'status' => 'success',
                'paid_at' => $payment->paid_at ?? now(),
                'verified_at' => now(),
            ])->save();

            if (! $locked->isPaid()) {
                $locked->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
            }

            foreach ($locked->items()->with('listing')->get() as $item) {
                $listing = $item->listing;

                if ($listing === null) {
                    continue;
                }

                $remaining = max(0, $listing->quantity - $item->quantity);

                $listing->forceFill([
                    'quantity' => $remaining,
                    'status' => $remaining > 0 ? $listing->status : 'sold',
                ])->save();

                // Delivered second-hand books become reusable books in My Books.
                $locked->user?->ownedBooks()->firstOrCreate(
                    ['textbook_id' => $listing->textbook_id, 'listing_id' => $listing->id],
                    [
                        'title' => $listing->title,
                        'cover_path' => $item->cover_path,
                        'class_level_id' => $listing->class_level_id,
                        'status' => 'active',
                        'acquired_at' => now(),
                    ]
                );
            }

            $this->settlements->createForOrder($locked);

            $this->clearCart($locked->user);
        });

        // Outside the transaction: emails the seller the handover code the buyer
        // must enter to confirm receipt and release the payout.
        $this->deliveryCodes->issue($order->refresh());
    }

    public function clearCart(?User $user): void
    {
        if ($user === null) {
            return;
        }

        $cart = Cart::query()->where('user_id', $user->id)->first();

        if ($cart === null) {
            return;
        }

        CartItem::query()->where('cart_id', $cart->id)->delete();
    }

    public function generateReference(): string
    {
        return 'BL-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    }
}
