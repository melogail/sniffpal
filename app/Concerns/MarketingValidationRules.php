<?php

namespace App\Concerns;

use App\Models\ShortLink;
use Closure;
use Illuminate\Validation\Rules\Unique;

/**
 * The rules for a campaign tag, a short link name and a short link
 * destination, shared by both Nova resources and the model's own guard.
 */
trait MarketingValidationRules
{
    /**
     * A campaign tag or link name: lowercase words joined by single hyphens.
     *
     * @return array<int, mixed>
     */
    protected function tagRules(Unique $unique): array
    {
        return ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', $unique];
    }

    /**
     * An on-site path that is not itself a short link.
     *
     * @return array<int, mixed>
     */
    protected function destinationRules(): array
    {
        return [
            'required', 'string', 'max:255',
            fn (string $attribute, mixed $value, Closure $fail) => ShortLink::isOnSitePath((string) $value) || $fail('validation.regex'),
        ];
    }
}
