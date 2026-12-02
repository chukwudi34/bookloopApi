<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController
{
    public function __construct(private readonly EmailVerificationService $verification) {}

    /**
     * Verify the email address with the 4-digit code from the email.
     */
    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'digits:'.EmailVerificationService::CODE_LENGTH],
        ]);

        $user = $request->user();

        if (! $this->verification->verify($user, $data['code'])) {
            return ApiResponse::error('That code is invalid or has expired. Request a new one.', 422);
        }

        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'auth.email_verified',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return ApiResponse::success(
            UserResource::make($user->load('school'))->withPrivateFields(),
            'Email verified successfully.'
        );
    }

    /**
     * Verify through the signed link (kept for links issued before code login).
     */
    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return ApiResponse::error('This verification link is invalid.', 403);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill([
                'email_verified_at' => now(),
                'email_verification_code_hash' => null,
                'email_verification_expires_at' => null,
            ])->save();
        }

        return ApiResponse::success(null, 'Email verified successfully.');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return ApiResponse::success(null, 'Email is already verified.');
        }

        if (! $this->verification->send($user)) {
            return ApiResponse::error(
                'We could not send the verification email right now. Please try again shortly.',
                502
            );
        }

        return ApiResponse::success(
            ['expires_in_minutes' => EmailVerificationService::EXPIRES_IN_MINUTES],
            'A new verification code is on its way.'
        );
    }
}
