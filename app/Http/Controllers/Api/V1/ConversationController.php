<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Notifications\BookLoopNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController
{
    private const RELATIONS = ['buyer', 'seller', 'listing.images'];

    public function index(Request $request): JsonResponse
    {
        $conversations = Conversation::query()
            ->forUser($request->user())
            ->with(self::RELATIONS)
            ->with(['messages' => fn ($q) => $q->latest()->limit(1)])
            ->orderByDesc('last_message_at')
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(ConversationResource::collection($conversations), 'Conversations retrieved');
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);

        $conversation->load([...self::RELATIONS, 'messages.sender']);

        return ApiResponse::success(ConversationResource::make($conversation), 'Conversation retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'string'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $listing = Listing::query()
            ->where('uuid', $data['listing_id'])
            ->orWhere('id', is_numeric($data['listing_id']) ? (int) $data['listing_id'] : 0)
            ->firstOrFail();

        abort_if($listing->seller_id === $request->user()->id, 422, 'You cannot message yourself about your own listing.');

        $conversation = Conversation::query()->firstOrCreate(
            [
                'listing_id' => $listing->id,
                'buyer_id' => $request->user()->id,
                'seller_id' => $listing->seller_id,
            ],
            ['last_message_at' => now()]
        );

        if (! empty($data['message'])) {
            $this->createMessage($conversation, $request->user()->id, $data['message'], null);
        }

        return ApiResponse::success(
            ConversationResource::make($conversation->load([...self::RELATIONS, 'messages.sender'])),
            'Conversation started',
            $conversation->wasRecentlyCreated ? 201 : 200
        );
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'offer_amount_kobo' => ['nullable', 'integer', 'min:0'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $attachment = $request->hasFile('attachment')
            ? $request->file('attachment')->store('messages/'.$conversation->id, 'public')
            : null;

        $message = $this->createMessage(
            $conversation,
            $request->user()->id,
            $data['body'],
            isset($data['offer_amount_kobo']) ? (int) $data['offer_amount_kobo'] : null,
            $attachment
        );

        $recipient = $conversation->buyer_id === $request->user()->id
            ? $conversation->seller
            : $conversation->buyer;

        $recipient?->notify(new BookLoopNotification(
            isset($data['offer_amount_kobo']) ? 'offer' : 'message',
            $request->user()->name,
            $data['body'],
            '/messages/'.$conversation->id
        ));

        return ApiResponse::success(
            MessageResource::make($message),
            'Message sent',
            201
        );
    }

    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeParticipant($request, $conversation);

        $conversation->messages()
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(['unread_count' => 0], 'Conversation marked as read');
    }

    private function createMessage(Conversation $conversation, int $senderId, string $body, ?int $offerKobo, ?string $attachment = null): Message
    {
        $message = $conversation->messages()->create([
            'sender_id' => $senderId,
            'body' => $body,
            'offer_amount_kobo' => $offerKobo,
            'attachment_path' => $attachment,
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        return $message;
    }

    private function authorizeParticipant(Request $request, Conversation $conversation): void
    {
        abort_unless(
            in_array($request->user()->id, [$conversation->buyer_id, $conversation->seller_id], true) || $request->user()->is_admin,
            403,
            'You cannot access this conversation.'
        );
    }
}
