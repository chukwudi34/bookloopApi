<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ExchangeResource;
use App\Models\Exchange;
use App\Models\Listing;
use App\Notifications\BookLoopNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExchangeController
{
    private const RELATIONS = ['offeredListing.images', 'wantedListing.images', 'proposer', 'recipient'];

    public function index(Request $request): JsonResponse
    {
        $exchanges = Exchange::query()
            ->with(self::RELATIONS)
            ->where(fn ($q) => $q->where('proposer_id', $request->user()->id)->orWhere('recipient_id', $request->user()->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(ExchangeResource::collection($exchanges), 'Exchanges retrieved');
    }

    public function show(Request $request, Exchange $exchange): JsonResponse
    {
        $this->authorizeParticipant($request, $exchange);

        return ApiResponse::success(ExchangeResource::make($exchange->load(self::RELATIONS)), 'Exchange retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'offered_listing_id' => ['required', 'string'],
            'wanted_listing_id' => ['required', 'string'],
            'cash_adjustment_kobo' => ['nullable', 'integer', 'min:0'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $offered = $this->resolveListing($data['offered_listing_id']);
        $wanted = $this->resolveListing($data['wanted_listing_id']);

        abort_unless($offered->seller_id === $request->user()->id, 403, 'You can only offer books you own.');
        abort_if($wanted->seller_id === $request->user()->id, 422, 'You cannot exchange with your own listing.');
        abort_unless($wanted->isAvailable(), 422, 'That book is no longer available for exchange.');

        $exchange = Exchange::query()->create([
            'proposer_id' => $request->user()->id,
            'recipient_id' => $wanted->seller_id,
            'offered_listing_id' => $offered->id,
            'wanted_listing_id' => $wanted->id,
            'cash_adjustment_kobo' => (int) ($data['cash_adjustment_kobo'] ?? 0),
            'message' => $data['message'] ?? null,
            'status' => 'pending',
        ]);

        $exchange->recipient->notify(new BookLoopNotification(
            'exchange',
            'New exchange offer',
            "{$request->user()->name} wants to exchange books with you.",
            '/exchange'
        ));

        return ApiResponse::success(ExchangeResource::make($exchange->load(self::RELATIONS)), 'Exchange offer sent', 201);
    }

    public function respond(Request $request, Exchange $exchange): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['accepted', 'declined'])],
        ]);

        abort_unless($exchange->recipient_id === $request->user()->id, 403, 'Only the recipient can respond.');
        abort_unless($exchange->status === 'pending', 422, 'This offer has already been answered.');

        $exchange->forceFill([
            'status' => $data['status'],
            'responded_at' => now(),
        ])->save();

        $exchange->proposer->notify(new BookLoopNotification(
            'exchange',
            'Exchange offer '.$data['status'],
            "{$request->user()->name} {$data['status']} your exchange offer.",
            '/exchange'
        ));

        return ApiResponse::success(ExchangeResource::make($exchange->load(self::RELATIONS)), 'Exchange offer '.$data['status']);
    }

    public function complete(Request $request, Exchange $exchange): JsonResponse
    {
        $this->authorizeParticipant($request, $exchange);

        abort_unless($exchange->status === 'accepted', 422, 'Only accepted exchanges can be completed.');

        $exchange->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
        ])->save();

        $exchange->offeredListing?->forceFill(['status' => 'sold'])->save();
        $exchange->wantedListing?->forceFill(['status' => 'sold'])->save();

        return ApiResponse::success(ExchangeResource::make($exchange->load(self::RELATIONS)), 'Exchange completed');
    }

    private function authorizeParticipant(Request $request, Exchange $exchange): void
    {
        abort_unless(
            in_array($request->user()->id, [$exchange->proposer_id, $exchange->recipient_id], true),
            403,
            'You cannot access this exchange.'
        );
    }

    private function resolveListing(string $identifier): Listing
    {
        return Listing::query()
            ->where('uuid', $identifier)
            ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0)
            ->firstOrFail();
    }
}
