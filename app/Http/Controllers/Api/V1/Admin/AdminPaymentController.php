<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\PaymentResource;
use App\Http\Resources\RefundResource;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\Settlement;
use App\Services\Paystack\PaystackException;
use App\Services\Paystack\PaystackService;
use App\Services\Settlement\SettlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminPaymentController
{
    public function __construct(
        private readonly PaystackService $paystack,
        private readonly SettlementService $settlements,
    ) {}

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->with('order')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(PaymentResource::collection($payments), 'Payments retrieved');
    }

    public function refunds(Request $request): JsonResponse
    {
        $refunds = Refund::query()
            ->with(['payment', 'order'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(RefundResource::collection($refunds), 'Refunds retrieved');
    }

    public function approveRefund(Request $request, Refund $refund): JsonResponse
    {
        abort_if(in_array($refund->status, ['processed', 'processing'], true), 422, 'This refund is already being processed.');

        $payment = $refund->payment;
        abort_if($payment === null, 422, 'The refund has no associated payment.');
        abort_unless($payment->isSuccessful(), 422, 'Only successful payments can be refunded.');

        try {
            $result = $this->paystack->refund(
                $payment->provider_reference ?? $payment->reference,
                $refund->amount_kobo,
                $refund->reason ?? ''
            );
        } catch (PaystackException $e) {
            return ApiResponse::error($e->getMessage(), 502);
        }

        DB::transaction(function () use ($refund, $payment, $result, $request): void {
            $refund->forceFill([
                'status' => 'processing',
                'approved_by' => $request->user()->id,
                'provider_refund_id' => Arr::get($result, 'id'),
                'gateway_response' => $result,
            ])->save();

            if ($refund->amount_kobo >= $payment->amount_kobo) {
                $payment->forceFill(['status' => 'refunded'])->save();
                $payment->order?->forceFill(['status' => 'refunded'])->save();
                $this->settlements->markRefunded($payment->order);
            }

            AuditLog::query()->create([
                'user_id' => $request->user()->id,
                'action' => 'admin.refund.approve',
                'subject_type' => Refund::class,
                'subject_id' => $refund->id,
                'meta' => ['amount_kobo' => $refund->amount_kobo],
                'ip_address' => $request->ip(),
            ]);
        });

        return ApiResponse::success(
            RefundResource::make($refund->fresh()->load(['payment', 'order'])),
            'Refund submitted to Paystack'
        );
    }

    public function rejectRefund(Request $request, Refund $refund): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $refund->forceFill([
            'status' => 'rejected',
            'approved_by' => $request->user()->id,
        ])->save();

        return ApiResponse::success(
            RefundResource::make($refund->fresh()),
            'Refund rejected'
        );
    }

    public function settlements(Request $request): JsonResponse
    {
        $settlements = Settlement::query()
            ->with(['seller', 'orderItem'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('seller_id'), fn ($q) => $q->where('seller_id', $request->integer('seller_id')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        $settlements->getCollection()->transform(fn (Settlement $settlement) => [
            'id' => $settlement->id,
            'seller_id' => $settlement->seller_id,
            'seller_name' => $settlement->seller?->name,
            'order_item_id' => $settlement->order_item_id,
            'amount_kobo' => $settlement->amount_kobo,
            'platform_fee_kobo' => $settlement->platform_fee_kobo,
            'status' => $settlement->status,
            'available_at' => $settlement->available_at?->toIso8601String(),
        ]);

        return ApiResponse::success(
            $settlements->items(),
            'Settlements retrieved',
            200,
            ApiResponse::metaFromPaginator($settlements)
        );
    }

    public function payouts(Request $request): JsonResponse
    {
        $payouts = Payout::query()
            ->with('seller')
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        $payouts->getCollection()->transform(fn (Payout $payout) => [
            'id' => $payout->id,
            'seller_id' => $payout->user_id,
            'seller_name' => $payout->seller?->name,
            'amount_kobo' => $payout->amount_kobo,
            'status' => $payout->status,
            'reference' => $payout->reference,
            'processed_at' => $payout->processed_at?->toIso8601String(),
        ]);

        return ApiResponse::success(
            $payouts->items(),
            'Payouts retrieved',
            200,
            ApiResponse::metaFromPaginator($payouts)
        );
    }

    public function storePayout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'seller_id' => ['required', 'integer', 'exists:users,id'],
            'amount_kobo' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $available = Settlement::query()
            ->where('seller_id', $data['seller_id'])
            ->where('status', 'available')
            ->lockForUpdate()
            ->get();

        $totalAvailable = (int) $available->sum('amount_kobo');

        if ($data['amount_kobo'] > $totalAvailable) {
            return ApiResponse::error(
                'Payout exceeds the seller available balance.',
                422,
                ['amount_kobo' => ["Available balance is {$totalAvailable} kobo."]]
            );
        }

        $payout = DB::transaction(function () use ($data, $available): Payout {
            $payout = Payout::query()->create([
                'user_id' => $data['seller_id'],
                'amount_kobo' => $data['amount_kobo'],
                'status' => 'pending',
                'reference' => 'PO-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4))),
                'note' => $data['note'] ?? null,
            ]);

            $remaining = $data['amount_kobo'];

            foreach ($available as $settlement) {
                if ($remaining <= 0) {
                    break;
                }

                $settlement->forceFill([
                    'status' => 'paid',
                    'payout_id' => $payout->id,
                ])->save();

                $remaining -= $settlement->amount_kobo;
            }

            return $payout;
        });

        return ApiResponse::success($payout, 'Payout created', 201);
    }

    public function completePayout(Request $request, Payout $payout): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['completed', 'failed'])],
        ]);

        $payout->forceFill([
            'status' => $data['status'],
            'processed_by' => $request->user()->id,
            'processed_at' => now(),
        ])->save();

        return ApiResponse::success($payout->fresh(), 'Payout updated');
    }
}
