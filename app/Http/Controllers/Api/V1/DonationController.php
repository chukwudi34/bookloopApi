<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DonationResource;
use App\Models\Donation;
use App\Models\Listing;
use App\Notifications\BookLoopNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DonationController
{
    public function index(Request $request): JsonResponse
    {
        $donations = Donation::query()
            ->with(['listing', 'school', 'classLevel', 'donor', 'recipient'])
            ->where(fn ($q) => $q->where('donor_id', $request->user()->id)->orWhere('recipient_id', $request->user()->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(DonationResource::collection($donations), 'Donations retrieved');
    }

    public function show(Request $request, Donation $donation): JsonResponse
    {
        $this->authorizeParticipant($request, $donation);

        return ApiResponse::success(
            DonationResource::make($donation->load(['listing', 'school', 'classLevel', 'donor', 'recipient'])),
            'Donation retrieved'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $listing = Listing::query()
            ->where('uuid', $data['listing_id'])
            ->orWhere('id', is_numeric($data['listing_id']) ? (int) $data['listing_id'] : 0)
            ->firstOrFail();

        abort_if($listing->seller_id === $request->user()->id, 422, 'You cannot request your own donation.');
        abort_unless($listing->isAvailable(), 422, 'This book is no longer available.');

        $donation = Donation::query()->create([
            'donor_id' => $listing->seller_id,
            'recipient_id' => $request->user()->id,
            'listing_id' => $listing->id,
            'school_id' => $listing->school_id,
            'class_level_id' => $listing->class_level_id,
            'book_title' => $listing->title,
            'book_cover_path' => $listing->images()->value('path'),
            'status' => 'requested',
        ]);

        $listing->forceFill(['status' => 'reserved', 'reserved_until' => now()->addDays(7)])->save();

        $donation->donor?->notify(new BookLoopNotification(
            'availability',
            'Donation request received',
            "{$request->user()->name} requested \"{$listing->title}\".",
            '/donations'
        ));

        return ApiResponse::success(
            DonationResource::make($donation->load(['school', 'classLevel', 'donor', 'recipient'])),
            'Donation request submitted',
            201
        );
    }

    public function confirmReceipt(Request $request, Donation $donation): JsonResponse
    {
        abort_unless($donation->recipient_id === $request->user()->id, 403, 'Only the recipient can confirm receipt.');
        abort_if($donation->status === 'collected', 422, 'This donation was already received.');

        $donation->forceFill([
            'status' => 'collected',
            'collected_at' => now(),
        ])->save();

        $donation->listing?->forceFill(['status' => 'sold'])->save();

        $donation->donor?->notify(new BookLoopNotification(
            'availability',
            'Donation collected',
            "\"{$donation->book_title}\" was collected. Thank you for giving it a second life!",
            '/donations'
        ));

        return ApiResponse::success(DonationResource::make($donation->fresh()->load(['school', 'classLevel'])), 'Donation receipt confirmed');
    }

    private function authorizeParticipant(Request $request, Donation $donation): void
    {
        abort_unless(
            in_array($request->user()->id, [$donation->donor_id, $donation->recipient_id], true),
            403,
            'You cannot access this donation.'
        );
    }
}
