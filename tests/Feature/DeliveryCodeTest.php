<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OrderHandoverCodeNotification;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DeliveryCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_paying_an_order_emails_each_seller_a_handover_code(): void
    {
        Notification::fake();

        [$buyer, $seller, $order, $payment] = $this->paidOrder(200_000);

        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $order->refresh();

        $this->assertMatchesRegularExpression('/^\d{4}$/', $order->delivery_code);
        $this->assertNotNull($order->delivery_code_issued_at);

        Notification::assertSentTo($seller, OrderHandoverCodeNotification::class, function ($notification) use ($seller): bool {
            $mail = $notification->toMail($seller);

            $this->assertSame('emails.order-handover-code', $mail->view);
            $this->assertMatchesRegularExpression('/^\d{4}$/', $mail->viewData['code']);

            return true;
        });
    }

    public function test_the_buyer_confirms_receipt_with_the_emailed_code(): void
    {
        Notification::fake();

        [$buyer, $seller, $order, $payment] = $this->paidOrder(150_000);

        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $order->refresh();

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => '0000'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertNull($order->fresh()->delivered_at);

        $code = $this->issuedCode($seller);
        $this->assertNotNull($code);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => $code])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $delivered = $order->fresh();

        $this->assertNotNull($delivered->delivered_at);
        $this->assertNull($delivered->delivery_code);

        // The code cannot be reused.
        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => $code])
            ->assertOk();
    }

    public function test_a_code_is_required_to_confirm_receipt(): void
    {
        Notification::fake();

        [$buyer, , $order, $payment] = $this->paidOrder(100_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertNull($order->fresh()->delivered_at);
    }

    public function test_another_user_cannot_confirm_the_delivery(): void
    {
        Notification::fake();

        [, $seller, $order, $payment] = $this->paidOrder(100_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $stranger = User::factory()->create();

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => '1234'])
            ->assertForbidden();
    }

    public function test_sellers_see_their_order_and_its_handover_code(): void
    {
        Notification::fake();

        [, $seller, $order, $payment] = $this->paidOrder(200_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $response = $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/orders')
            ->assertOk()
            ->assertJsonPath('data.0.reference', $order->reference)
            ->assertJsonPath('data.0.can_resend_code', true);

        $this->assertMatchesRegularExpression('/^\d{4}$/', $response->json('data.0.delivery_code'));

        // A user with no listings sold in the order sees nothing.
        $stranger = User::factory()->create();
        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/seller/orders')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_seller_can_resend_the_handover_code(): void
    {
        Notification::fake();

        [, $seller, $order, $payment] = $this->paidOrder(180_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $code = $this->issuedCode($seller);

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/v1/seller/orders/{$order->id}/resend-code")
            ->assertOk()
            ->assertJsonPath('data.delivery_code', $code);

        Notification::assertSentToTimes($seller, OrderHandoverCodeNotification::class, 2);
    }

    public function test_seller_orders_show_payout_status_pending_then_released(): void
    {
        Notification::fake();

        [$buyer, $seller, $order, $payment] = $this->paidOrder(200_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/orders')
            ->assertOk()
            ->assertJsonPath('data.0.payout_status', 'pending')
            ->assertJsonPath('data.0.payout_amount_kobo', 200_000);

        $code = $this->issuedCode($seller);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => $code])
            ->assertOk();

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/orders')
            ->assertOk()
            ->assertJsonPath('data.0.payout_status', 'released');
    }

    public function test_seller_earnings_track_pending_and_released_amounts(): void
    {
        Notification::fake();

        [$buyer, $seller, $order, $payment] = $this->paidOrder(150_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/earnings')
            ->assertOk()
            ->assertJsonPath('data.pending_kobo', 150_000)
            ->assertJsonPath('data.available_kobo', 0)
            ->assertJsonPath('data.earned_kobo', 150_000);

        $code = $this->issuedCode($seller);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => $code])
            ->assertOk();

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/earnings')
            ->assertOk()
            ->assertJsonPath('data.pending_kobo', 0)
            ->assertJsonPath('data.available_kobo', 150_000)
            ->assertJsonPath('data.released_kobo', 150_000)
            ->assertJsonPath('data.earned_kobo', 150_000);
    }

    public function test_only_a_seller_in_the_order_can_resend_the_code(): void
    {
        Notification::fake();

        [$buyer, , $order, $payment] = $this->paidOrder(120_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/seller/orders/{$order->id}/resend-code")
            ->assertForbidden();
    }

    public function test_delivered_orders_hide_the_handover_code_from_sellers(): void
    {
        Notification::fake();

        [$buyer, $seller, $order, $payment] = $this->paidOrder(90_000);
        app(CheckoutService::class)->markOrderPaid($order, $payment);
        $code = $this->issuedCode($seller);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/confirm-delivery", ['code' => $code])
            ->assertOk();

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/v1/seller/orders')
            ->assertOk()
            ->assertJsonPath('data.0.delivery_code', null)
            ->assertJsonPath('data.0.can_resend_code', false);
    }

    /**
     * @return array{0: User, 1: User, 2: Order, 3: Payment}
     */
    private function paidOrder(int $priceKobo): array
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => $priceKobo, 'quantity' => 1]);
        $seller = User::query()->findOrFail($listing->seller_id);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid]);

        $created = $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/orders', [
            'delivery_option' => 'community',
            'delivery_address' => '12 Adeola Street, Ijebu Ode',
            'payment_method' => 'paystack',
        ])->assertCreated();

        $order = Order::query()->findOrFail($created->json('data.id'));

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'reference' => 'BL-DELIVERY-'.$order->id,
            'amount_kobo' => $order->total_kobo,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        return [$buyer, $seller, $order, $payment];
    }

    private function issuedCode(User $seller): ?string
    {
        $code = null;

        Notification::assertSentTo($seller, OrderHandoverCodeNotification::class, function ($notification) use ($seller, &$code): bool {
            $code = $notification->toMail($seller)->viewData['code'];

            return true;
        });

        return $code;
    }
}
