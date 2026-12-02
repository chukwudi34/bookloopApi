<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'phone' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:80'],
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'handle' => ['nullable', 'string', 'max:60', 'unique:users,handle', 'regex:/^@?[A-Za-z0-9_]+$/'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ];
    }
}
