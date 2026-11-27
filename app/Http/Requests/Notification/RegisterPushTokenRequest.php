<?php

namespace App\Http\Requests\Notification;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the Firebase (FCM) token a phone registers after sign-in.
 *
 * No `authorize()`: the row written is the caller's own sign-in, and the
 * Form Request validates only (.ai/rules/controllers.md).
 */
class RegisterPushTokenRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:512'],
        ];
    }

    public function pushToken(): string
    {
        return (string) $this->validated('token');
    }
}
