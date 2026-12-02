<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\Listing;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_marketplace_lists_only_available_books_by_default(): void
    {
        Listing::factory()->create(['title' => 'Available Book']);
        Listing::factory()->sold()->create(['title' => 'Sold Book']);

        $this->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Available Book')
            ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }

    public function test_listings_can_be_searched_by_title_and_class_level(): void
    {
        $primaryFive = ClassLevel::query()->create(['name' => 'Primary 5', 'sort_order' => 5]);
        $jssOne = ClassLevel::query()->create(['name' => 'JSS 1', 'sort_order' => 7]);

        Listing::factory()->create(['title' => 'Mathematics Primary 5', 'class_level_id' => $primaryFive->id]);
        Listing::factory()->create(['title' => 'Mathematics JSS 1', 'class_level_id' => $jssOne->id]);

        $this->getJson('/api/v1/listings?q=Mathematics&class_level=Primary 5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Mathematics Primary 5');
    }

    public function test_a_seller_can_publish_a_listing(): void
    {
        $seller = User::factory()->create();

        $response = $this->actingAs($seller, 'sanctum')->postJson('/api/v1/listings', [
            'title' => 'Basic Science Primary 5',
            'author' => 'STAN',
            'class_level' => 'Primary 5',
            'subject' => 'Basic Science',
            'school' => 'Greenwood Primary School',
            'city' => 'Ijebu Ode',
            'condition' => 'Used',
            'condition_detail' => 'Good Condition',
            'listing_mode' => 'Sale',
            'price_kobo' => 200_000,
            'original_price_kobo' => 350_000,
            'description' => 'Neat copy.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.price_kobo', 200_000)
            ->assertJsonPath('data.class_level', 'Primary 5')
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('listings', ['seller_id' => $seller->id, 'price_kobo' => 200_000]);
        $this->assertDatabaseHas('class_levels', ['name' => 'Primary 5']);
        $this->assertDatabaseHas('subjects', ['name' => 'Basic Science']);
        $this->assertNotSame('', (string) $response->json('data.id'));
    }

    public function test_a_seller_cannot_update_another_sellers_listing(): void
    {
        $listing = Listing::factory()->create();
        $intruder = User::factory()->create();

        $this->actingAs($intruder, 'sanctum')
            ->putJson("/api/v1/listings/{$listing->uuid}", [
                'title' => 'Hijacked',
                'condition' => 'Good',
                'listing_mode' => 'sale',
            ])
            ->assertForbidden();
    }

    public function test_a_listing_can_be_paused_and_reactivated_by_its_owner(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $seller->id]);

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/v1/listings/{$listing->uuid}/pause")
            ->assertOk()
            ->assertJsonPath('data.status', 'paused');

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/v1/listings/{$listing->uuid}/activate")
            ->assertOk()
            ->assertJsonPath('data.status', 'available');
    }

    public function test_listing_detail_includes_seller_and_gallery(): void
    {
        $subject = Subject::query()->create(['name' => 'Mathematics', 'slug' => 'mathematics']);
        $listing = Listing::factory()->create(['subject_id' => $subject->id]);
        $listing->images()->create(['path' => 'listings/cover.jpg', 'sort_order' => 0]);

        $this->getJson("/api/v1/listings/{$listing->uuid}")
            ->assertOk()
            ->assertJsonPath('data.id', $listing->uuid)
            ->assertJsonPath('data.subject', 'Mathematics')
            ->assertJsonStructure(['data' => ['seller' => ['id', 'name'], 'gallery']]);
    }

    public function test_unknown_listings_return_a_json_404(): void
    {
        $this->getJson('/api/v1/listings/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
