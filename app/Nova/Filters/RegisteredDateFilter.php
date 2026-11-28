<?php

namespace App\Nova\Filters;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\DateFilter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * One end of a registration-date range, both ends inclusive.
 *
 * Nova keys a filter by its class, so two instances of one class would be the
 * same filter; `key()` tells the two ends apart.
 */
class RegisteredDateFilter extends DateFilter
{
    /**
     * @param  'from'|'until'  $bound
     */
    public function __construct(private readonly string $bound) {}

    public function name(): string
    {
        return $this->bound === 'from' ? 'Registered from' : 'Registered until';
    }

    public function key(): string
    {
        return 'registered-'.$this->bound;
    }

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        return $query->whereDate('users.created_at', $this->bound === 'from' ? '>=' : '<=', $value);
    }
}
