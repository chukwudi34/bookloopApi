<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bookloop.paystack.secret_key' => 'sk_test_bookloop',
            'bookloop.paystack.webhook_secret' => 'sk_test_bookloop',
            'bookloop.paystack.base_url' => 'https://api.paystack.co',
            'bookloop.paystack.callback_url' => 'http://localhost:3000/checkout/callback',
        ]);
    }

    public function test_a_buyer_can_add_a_book_to_the_cart(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => 250_000]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid])
            ->assertCreated()
            ->assertJsonPath('data.subtotal_kobo', 250_000)
            ->assertJsonPath('data.item_count', 1);
    }

    public function test_cart_rejects_more_copies_than_are_available(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['quantity' => 1]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid, 'quantity' => 2])
            ->assertStatus(422);
    }

    public function test_checkout_summary_calculates_totals_server_side(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => 200_000]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid]);

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/v1/checkout/summary?delivery_option=home')
            ->assertOk()
            ->assertJsonPath('data.subtotal_kobo', 200_000)
            ->assertJsonPath('data.delivery_fee_kobo', 100_000)
            ->assertJsonPath('data.total_kobo', 300_000);
    }

    public function test_an_order_is_created_with_database_prices(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => 150_000]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid]);

        $response = $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/orders', [
            'delivery_option' => 'community',
            'delivery_address' => '12 Adeola Street, Ijebu Ode',
            'payment_method' => 'paystack',
            'total_kobo' => 1, // ignored: backend recalculates
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subtotal_kobo', 150_000)
            ->assertJsonPath('data.delivery_fee_kobo', 30_000)
            ->assertJsonPath('data.total_kobo', 180_000)
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_an_order_cannot_be_created_for_an_empty_cart(): void
    {
        $buyer = User::factory()->create();

        $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/orders', [
            'delivery_option' => 'community',
            'delivery_address' => '12 Adeola Street',
        ])->assertStatus(422);
    }

    public function test_a_seller_cannot_buy_their_own_listing(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $seller->id]);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid]);

        $this->actingAs($seller, 'sanctum')->postJson('/api/v1/orders', [
            'delivery_option' => 'community',
            'delivery_address' => 'Somewhere',
        ])->assertStatus(422);
    }

    public function test_payment_initialisation_returns_a_paystack_authorization_url(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/abc123',
                    'access_code' => 'abc123',
                    'reference' => 'ref-1',
                ],
            ]),
        ]);

        [$buyer, $order] = $this->orderForBuyer(200_000);

        $response = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/payments/initialize', ['order_id' => $order->id]);

        $response->assertOk()
            ->assertJsonPath('data.authorization_url', 'https://checkout.paystack.com/abc123');

        // 200,000 kobo of books + 30,000 kobo community delivery.
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'amount_kobo' => 230_000,
            'status' => 'pending',
        ]);

        Http::assertSent(fn ($request) => $request['amount'] === $order->total_kobo && $request['currency'] === 'NGN');
    }

    public function test_successful_verification_marks_the_order_paid_and_reduces_stock(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => 200_000, 'quantity' => 1]);
        $order = $this->createOrder($buyer, $listing);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'reference' => 'BL-TEST-1',
            'amount_kobo' => 230_000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 230_000,
                    'currency' => 'NGN',
                    'reference' => $payment->reference,
                    'channel' => 'card',
                ],
            ]),
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/payments/verify', ['reference' => $payment->reference])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'success']);
        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'status' => 'sold', 'quantity' => 0]);
        $this->assertDatabaseHas('settlements', ['seller_id' => $listing->seller_id, 'amount_kobo' => 200_000]);
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_verification_fails_when_the_amount_does_not_match(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create();
        $order = $this->createOrder($buyer, $listing);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'reference' => 'BL-TEST-2',
            'amount_kobo' => 230_000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => ['status' => 'success', 'amount' => 100, 'currency' => 'NGN', 'reference' => 'BL-TEST-2'],
            ]),
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/payments/verify', ['reference' => $payment->reference])
            ->assertStatus(422);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function test_failed_paystack_status_is_rejected(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create();
        $order = $this->createOrder($buyer, $listing);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'reference' => 'BL-TEST-3',
            'amount_kobo' => $order->total_kobo,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => ['status' => 'failed', 'amount' => $order->total_kobo, 'currency' => 'NGN'],
            ]),
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/payments/verify', ['reference' => $payment->reference])
            ->assertStatus(422);
    }

    public function test_webhooks_with_an_invalid_signature_are_rejected(): void
    {
        $this->call(
            'POST',
            '/api/v1/payments/webhook',
            [],
            [],
            [],
            ['HTTP_X_PAYSTACK_SIGNATURE' => 'not-a-real-signature', 'CONTENT_TYPE' => 'application/json'],
            json_encode(['event' => 'charge.success', 'data' => ['reference' => 'BL-TEST-4']])
        )->assertStatus(401);

        $this->assertDatabaseCount('paystack_webhook_events', 0);
    }

    public function test_duplicate_webhook_events_are_processed_once(): void
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => 200_000]);
        $order = $this->createOrder($buyer, $listing);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $buyer->id,
            'reference' => 'BL-TEST-5',
            'amount_kobo' => 230_000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 230_000,
                    'currency' => 'NGN',
                    'reference' => $payment->reference,
                    'channel' => 'card',
                ],
            ]),
        ]);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => ['id' => 90210, 'reference' => $payment->reference],
        ]);

        $signature = hash_hmac('sha512', $payload, 'sk_test_bookloop');

        $send = fn () => $this->call(
            'POST',
            '/api/v1/payments/webhook',
            [],
            [],
            [],
            ['HTTP_X_PAYSTACK_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'],
            $payload
        );

        $send()->assertOk();
        $send()->assertOk();

        $this->assertDatabaseCount('paystack_webhook_events', 1);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'success']);
        Http::assertSentCount(1);
    }

    public function test_initialisation_fails_cleanly_without_a_secret_key(): void
    {
        config(['bookloop.paystack.secret_key' => null]);

        [$buyer, $order] = $this->orderForBuyer(100_000);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/payments/initialize', ['order_id' => $order->id])
            ->assertStatus(502)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function orderForBuyer(int $priceKobo): array
    {
        $buyer = User::factory()->create();
        $listing = Listing::factory()->create(['price_kobo' => $priceKobo]);

        return [$buyer, $this->createOrder($buyer, $listing)];
    }

    private function createOrder(User $buyer, Listing $listing): Order
    {
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/v1/cart/items', ['listing_id' => $listing->uuid]);

        $response = $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/orders', [
            'delivery_option' => 'community',
            'delivery_address' => '12 Adeola Street, Ijebu Ode',
            'payment_method' => 'paystack',
        ]);

        return Order::query()->findOrFail($response->json('data.id'));
    }
}
