<?php

namespace App\Http\Requests\Auth;

use App\Actions\Users\ResolveRegistrationSource;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The fields a token registration carries beyond what Fortify's
 * CreateNewUser validates itself: only the device the token is minted for.
 * Name, email, password and the `terms` agreement are validated by
 * CreateNewUser so the two sign-up paths can never drift apart.
 *
 * The optional `utm_*` tags are passed through without a rule on purpose:
 * ResolveRegistrationSource drops a value it cannot use, because where a
 * registration came from must never be a reason to refuse it.
 */
class RegisterRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }

    public function deviceName(): string
    {
        return (string) $this->validated('device_name');
    }

    /**
     * @return array<string, mixed>
     */
    public function accountInput(): array
    {
        return $this->only(['name', 'email', 'password', 'password_confirmation', 'terms', ...ResolveRegistrationSource::TAGS]);
    }
}
