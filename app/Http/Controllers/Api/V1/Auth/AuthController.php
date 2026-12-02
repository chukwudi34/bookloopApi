<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\Auth\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function register(RegisterRequest $request, EmailVerificationService $verification): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data, $request): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'city' => $data['city'] ?? null,
                'school_id' => $data['school_id'] ?? null,
                'handle' => isset($data['handle']) ? ltrim($data['handle'], '@') : null,
                'response_time_label' => 'Active today',
            ]);

            NotificationPreference::query()->firstOrCreate(['user_id' => $user->id]);

            $user->forceFill(['last_seen_at' => now()])->save();

            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'auth.register',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'ip_address' => $request->ip(),
            ]);

            return $user;
        });

        $token = $user->createToken($request->string('device_name')->toString() ?: 'bookloop-web')->plainTextToken;

        $verificationSent = $verification->send($user);

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user->load('school'))->withPrivateFields(),
            'email_verification_sent' => $verificationSent,
        ], $verificationSent
            ? 'Account created. Check your email for the verification code.'
            : 'Account created, but we could not send the verification email. Request a new code from the app.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        $user->forceFill(['last_seen_at' => now()])->save();

        $token = $user->createToken($request->string('device_name')->toString() ?: 'bookloop-web')->plainTextToken;

        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'auth.login',
            'ip_address' => $request->ip(),
        ]);

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user->load(['school', 'children.school', 'children.classLevel', 'children.academicSession']))->withPrivateFields(),
        ], 'Signed in successfully');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(
            UserResource::make($user->load(['school', 'children.school', 'children.classLevel', 'children.academicSession'])),
            'Authenticated user retrieved'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'auth.logout',
            'ip_address' => $request->ip(),
        ]);

        return ApiResponse::success(null, 'Signed out successfully');
    }
}
