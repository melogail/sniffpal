<?php

namespace App\Nova\Lenses;

use App\Models\User;
use App\Nova\Filters\RegisteredDateFilter;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\LensRequest;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Lenses\Lens;

/**
 * Which channel, campaign and ad brought registrations, and how many of those
 * members went on to post a listing.
 *
 * One row per source / medium / campaign / ad. A visit with no UTM tags is
 * grouped by the site it came from, and members with neither are one row,
 * "Direct or unknown" (which also holds everyone who registered before sources
 * were recorded).
 *
 * ## The rows carry no id, on purpose
 *
 * A row is a group, not a user. The query selects no `id`, so Nova reports
 * `hasId: false` and its table drops the checkbox, the row click and the
 * view / edit / delete controls (`resourceHasId` in Nova's IndexConcerns.js and
 * ResourceTableRow.vue). Selecting `MIN(users.id)` to "give the row a key"
 * would bring all of them back, pointed at an arbitrary member.
 *
 * ## What "posted" counts
 *
 * Members with at least one row in `pets`, soft-deleted listings included: the
 * subquery is raw SQL, so the SoftDeletes scope does not apply. A listing a
 * moderator purged is erased and no longer counts.
 */
class RegistrationSources extends Lens
{
    private const SOURCE  = 'COALESCE(users.utm_source, users.referrer_host)';

    /**
     * @var array<int, string>
     */
    public static $search = [];

    public function name(): string
    {
        return 'Registration sources';
    }

    public function uriKey(): string
    {
        return 'registration-sources';
    }

    /**
     * The default order is busiest source first; the remaining columns only
     * make that order repeatable when two sources tie.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function query(LensRequest $request, Builder $query): Builder
    {
        $query->select([
            DB::raw(self::SOURCE.' AS source'),
            'users.utm_medium',
            'users.utm_campaign',
            'users.utm_content',
            DB::raw('COUNT(*) AS registered'),
            DB::raw('SUM(CASE WHEN EXISTS (SELECT 1 FROM pets WHERE pets.user_id = users.id) THEN 1 ELSE 0 END) AS posted'),
        ])->groupByRaw(self::SOURCE.', users.utm_medium, users.utm_campaign, users.utm_content');

        return $request->withoutTableOrderPrefix()->withOrdering(
            $request->withFilters($query),
            fn (Builder $query): Builder => $query
                ->orderByDesc('registered')
                ->orderBy('source')
                ->orderBy('users.utm_medium')
                ->orderBy('users.utm_campaign')
                ->orderBy('users.utm_content'),
        );
    }

    /**
     * @return array<int, Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            Text::make('Source', 'source')
                ->displayUsing(fn (?string $source): string => $source ?? 'Direct or unknown')
                ->sortable(),

            Text::make('Medium', 'utm_medium')->sortable(),

            Text::make('Campaign', 'utm_campaign')->sortable(),

            Text::make('Ad', 'utm_content')->sortable(),

            Number::make('Registered', 'registered')->sortable(),

            Number::make('Posted', 'posted')
                ->sortable()
                ->help('Members who created at least one listing, including listings they later deleted. A listing purged by a moderator no longer counts.'),

            Text::make('Posted %', fn (User $group): string => round(100 * (int) $group->getAttribute('posted') / max(1, (int) $group->getAttribute('registered'))).'%'),
        ];
    }

    /**
     * @return array<int, Filter>
     */
    public function filters(NovaRequest $request): array
    {
        return [
            new RegisteredDateFilter('from'),
            new RegisteredDateFilter('until'),
        ];
    }
}
