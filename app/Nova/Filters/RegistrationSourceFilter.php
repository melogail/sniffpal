<?php

namespace App\Nova\Filters;

use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Members by where they registered from: a `utm_source`, or the referring site
 * when the link carried no tags — the same "Source" the Registration sources
 * report groups by.
 */
class RegistrationSourceFilter extends Filter
{
    /** The option for members with no recorded source. No real source is empty. */
    public const NONE    = '-';

    private const SOURCE = 'COALESCE(users.utm_source, users.referrer_host)';

    public $component    = 'select-filter';

    public $name         = 'Registration source';

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        return $value === self::NONE
            ? $query->whereNull('users.utm_source')->whereNull('users.referrer_host')
            : $query->whereRaw(self::SOURCE.' = ?', [$value]);
    }

    /**
     * Every source on record, then the option for none.
     *
     * @return array<string, string>
     */
    public function options(NovaRequest $request): array
    {
        return User::query()
            ->selectRaw(self::SOURCE.' AS source')
            ->whereRaw(self::SOURCE.' IS NOT NULL')
            ->distinct()
            ->orderBy('source')
            ->pluck('source', 'source')
            ->put('Direct or unknown', self::NONE)
            ->all();
    }
}
