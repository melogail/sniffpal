<?php

namespace App\Nova\Filters;

use App\Enums\ShortLinkChannel;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Short links split into paid ads and regular posts, by the channel's medium.
 */
class ShortLinkTypeFilter extends Filter
{
    public $component = 'select-filter';

    public $name      = 'Type';

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        $paid = array_map(fn (ShortLinkChannel $channel): string => $channel->value, ShortLinkChannel::paid());

        return $value === 'paid'
            ? $query->whereIn('channel', $paid)
            : $query->whereNotIn('channel', $paid);
    }

    /**
     * @return array<string, string>
     */
    public function options(NovaRequest $request): array
    {
        return ['Regular post' => 'regular', 'Paid ad' => 'paid'];
    }
}
