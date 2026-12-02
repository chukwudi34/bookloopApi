<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmailVerificationService
{
    public const CODE_LENGTH = 4;

    public const EXPIRES_IN_MINUTES = 15;

    /**
     * Issue a fresh code, store only its hash and email it to the user.
     */
    public function send(User $user): bool
    {
        $code = $this->generateCode();

        $user->forceFill([
            'email_verification_code_hash' => $this->hash($code),
            'email_verification_expires_at' => now()->addMinutes(self::EXPIRES_IN_MINUTES),
        ])->save();

        try {
            $user->notify(new VerifyEmailNotification($code, self::EXPIRES_IN_MINUTES));

            return true;
        } catch (Throwable $exception) {
            Log::error('Could not send the BookLoop verification email.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return bool True when the address is verified after this call.
     */
    public function verify(User $user, string $code): bool
    {
        if ($user->email_verified_at !== null) {
            return true;
        }

        $hash = $user->email_verification_code_hash;
        $expiresAt = $user->email_verification_expires_at;

        if ($hash === null || $expiresAt === null || $expiresAt->isPast()) {
            return false;
        }

        if (! hash_equals($hash, $this->hash($code))) {
            return false;
        }

        $user->forceFill([
            'email_verified_at' => now(),
            'email_verification_code_hash' => null,
            'email_verification_expires_at' => null,
        ])->save();

        return true;
    }

    public function generateCode(): string
    {
        return str_pad((string) random_int(0, (10 ** self::CODE_LENGTH) - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }

    private function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
