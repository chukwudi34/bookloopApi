<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Booklist;
use App\Models\ClassLevel;
use App\Models\Listing;
use App\Models\OwnedBook;
use App\Models\School;
use App\Models\Textbook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_exchange_offer_can_be_sent_and_answered(): void
    {
        $proposer = User::factory()->create();
        $recipient = User::factory()->create();

        $offered = Listing::factory()->create(['seller_id' => $proposer->id]);
        $wanted = Listing::factory()->create(['seller_id' => $recipient->id]);

        $response = $this->actingAs($proposer, 'sanctum')->postJson('/api/v1/exchanges', [
            'offered_listing_id' => $offered->uuid,
            'wanted_listing_id' => $wanted->uuid,
            'cash_adjustment_kobo' => 50_000,
            'message' => 'Swap?',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.direction', 'outgoing');

        $exchangeId = $response->json('data.id');

        $this->actingAs($recipient, 'sanctum')
            ->postJson("/api/v1/exchanges/{$exchangeId}/respond", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->actingAs($recipient, 'sanctum')
            ->postJson("/api/v1/exchanges/{$exchangeId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('listings', ['id' => $wanted->id, 'status' => 'sold']);
    }

    public function test_only_the_recipient_can_respond_to_an_exchange(): void
    {
        $proposer = User::factory()->create();
        $recipient = User::factory()->create();
        $other = User::factory()->create();

        $offered = Listing::factory()->create(['seller_id' => $proposer->id]);
        $wanted = Listing::factory()->create(['seller_id' => $recipient->id]);

        $exchangeId = $this->actingAs($proposer, 'sanctum')->postJson('/api/v1/exchanges', [
            'offered_listing_id' => $offered->uuid,
            'wanted_listing_id' => $wanted->uuid,
        ])->json('data.id');

        $this->actingAs($other, 'sanctum')
            ->postJson("/api/v1/exchanges/{$exchangeId}/respond", ['status' => 'accepted'])
            ->assertForbidden();
    }

    public function test_a_donation_can_be_requested_and_receipt_confirmed(): void
    {
        $donor = User::factory()->create();
        $recipient = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $donor->id]);

        $response = $this->actingAs($recipient, 'sanctum')->postJson('/api/v1/donations', [
            'listing_id' => $listing->uuid,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.book_title', $listing->title);

        $donationId = $response->json('data.id');

        $this->actingAs($recipient, 'sanctum')
            ->postJson("/api/v1/donations/{$donationId}/confirm-receipt")
            ->assertOk()
            ->assertJsonPath('data.status', 'collected');
    }

    public function test_a_user_can_add_a_book_to_my_books_and_list_it_for_sale(): void
    {
        $owner = User::factory()->create();

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/my-books', [
            'title' => 'Mathematics Primary 5',
            'class_level_id' => null,
        ]);

        $create->assertCreated()->assertJsonPath('data.title', 'Mathematics Primary 5');

        $bookId = $create->json('data.id');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/my-books/{$bookId}/ready-for-reuse")
            ->assertOk()
            ->assertJsonPath('data.status', 'ready_to_reuse');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/my-books/{$bookId}/list", [
                'price_kobo' => 150_000,
                'condition' => 'Good',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'listed');

        $this->assertDatabaseHas('listings', ['seller_id' => $owner->id, 'price_kobo' => 150_000]);
    }

    public function test_my_books_cannot_be_modified_by_another_user(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $book = OwnedBook::query()->create([
            'user_id' => $owner->id,
            'title' => 'English Language JSS 1',
            'status' => 'active',
        ]);

        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/my-books/{$book->id}", ['status' => 'ready_to_reuse'])
            ->assertForbidden();
    }

    public function test_a_booklist_matches_required_books_with_marketplace_listings(): void
    {
        $school = School::factory()->create(['name' => 'Greenwood Primary School']);
        $classLevel = ClassLevel::query()->create(['name' => 'Primary 5', 'sort_order' => 5]);
        $session = AcademicSession::query()->create(['name' => '2026 / 2027 Session', 'is_current' => true]);

        $textbook = Textbook::factory()->create([
            'title' => 'Mathematics Primary 5',
            'class_level_id' => $classLevel->id,
        ]);

        $listing = Listing::factory()->create([
            'textbook_id' => $textbook->id,
            'class_level_id' => $classLevel->id,
            'price_kobo' => 250_000,
        ]);

        $booklist = Booklist::query()->create([
            'school_id' => $school->id,
            'class_level_id' => $classLevel->id,
            'academic_session_id' => $session->id,
            'name' => 'Primary 5 Booklist',
        ]);

        $booklist->items()->create(['textbook_id' => $textbook->id, 'is_required' => true]);

        $response = $this->getJson("/api/v1/booklists/{$booklist->id}/matches")->assertOk();

        $this->assertSame($listing->uuid, $response->json('data.items.0.matched_listing_id'));
        $this->assertSame(250_000, $response->json('data.items.0.matched_price_kobo'));

        $this->getJson("/api/v1/booklists/{$booklist->id}/availability")
            ->assertOk()
            ->assertJsonPath('data.items.0.available_listings', 1)
            ->assertJsonPath('data.matched', 1);
    }

    public function test_conversations_can_be_started_and_messages_exchanged(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $seller->id]);

        $conversationId = $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/conversations', [
            'listing_id' => $listing->uuid,
            'message' => 'Is this still available?',
        ])->assertCreated()->json('data.id');

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Yes it is!'])
            ->assertCreated()
            ->assertJsonPath('data.sender', 'me');

        $this->actingAs($buyer, 'sanctum')
            ->getJson("/api/v1/conversations/{$conversationId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.messages');
    }
}
