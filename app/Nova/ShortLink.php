<?php

namespace App\Nova;

use App\Concerns\MarketingValidationRules;
use App\Enums\ShortLinkChannel;
use App\Nova\Actions\DeleteShortLink;
use App\Nova\Filters\ShortLinkChannelFilter;
use App\Nova\Filters\ShortLinkTypeFilter;
use App\Nova\Policies\ShortLinkPolicy;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Resources\MergeValue;
use Illuminate\Validation\Rule;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Card;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Lenses\Lens;
use Laravel\Nova\Panel;
use Laravel\Nova\ResourceTool;

/**
 * A marketing short link: `/go/<name>` forwards to a page on this site with
 * the channel's tags, and counts taps, registered members and their listings.
 *
 * Only the destination and the note can change after creation. Deleting never
 * goes through Nova's built-in delete: ShortLinkPolicy::delete returns false
 * and Actions\DeleteShortLink refuses a link that was tapped or brought members.
 *
 * @extends \App\Nova\Resource<\App\Models\ShortLink>
 */
class ShortLink extends Resource
{
    use MarketingValidationRules;

    public const RESULTS_HELP = 'Clicks: taps, not people. Preview robots are left out. Registered: website registrations within 30 days of the tap. The last tagged link a person tapped gets the credit. App registrations are not counted. Listings: listings posted by those members, including ones they later deleted.';

    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\ShortLink>
     */
    public static $model      = \App\Models\ShortLink::class;

    /**
     * The Nova-only policy the resource corresponds to.
     *
     * @var class-string<ShortLinkPolicy>
     */
    public static $policy     = ShortLinkPolicy::class;

    /**
     * @var string
     */
    public static $title      = 'code';

    /**
     * @var string
     */
    public static $group      = 'Marketing';

    /**
     * @var array<int, string>
     */
    public static $with       = ['campaign'];

    /**
     * @var array<int, string>
     */
    public static $search     = ['code', 'note'];

    /**
     * Get the fields displayed by the resource.
     *
     * @return array<int, Field|Panel|ResourceTool|MergeValue>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Name', 'code')
                ->sortable()
                ->rules($this->tagRules(Rule::unique('short_links', 'code')))
                ->hideWhenUpdating()
                ->help('Lower-case letters, digits and hyphens. This is what people see after /go/. It cannot be changed or used again later.'),

            Text::make('Short address', fn (): string => $this->resource->shortUrl())
                ->exceptOnForms()
                ->copyable(),

            Text::make('Goes to', 'destination')
                ->rules($this->destinationRules())
                ->help('A page on SniffPal, starting with /. Example: /pets?type=adoption'),

            Select::make('Channel')
                ->options(array_column(ShortLinkChannel::options(), 'label', 'value'))
                ->displayUsingLabels()
                ->rules('required', Rule::enum(ShortLinkChannel::class))
                ->hideWhenUpdating(),

            Text::make('Type', fn (): string => $this->resource->channel->typeLabel())
                ->exceptOnForms(),

            BelongsTo::make('Campaign')
                ->nullable()
                ->filterable()
                ->hideWhenUpdating(),

            Number::make('Clicks')
                ->onlyOnIndex()
                ->sortable(),

            Number::make('Registered', fn (): int => (int) $this->resource->registered_count)
                ->onlyOnIndex(),

            Number::make('Listings', fn (): int => (int) $this->resource->listings_count)
                ->onlyOnIndex(),

            Panel::make('Results', [
                Number::make('Clicks')
                    ->onlyOnDetail(),

                Number::make('Registered', fn (): int => (int) $this->resource->registered_count)
                    ->onlyOnDetail(),

                Number::make('Listings', fn (): int => (int) $this->resource->listings_count)
                    ->onlyOnDetail(),
            ])->help(self::RESULTS_HELP),

            Panel::make('Tagged address', [
                Text::make('Full tagged address', fn (): string => $this->resource->taggedUrl())
                    ->onlyOnDetail()
                    ->copyable(),
            ])->help('Use this in a paid ad if Meta refuses the short address. Registered and Listings still count; Clicks for that ad then come from Ads Manager.'),

            Text::make('Note')
                ->nullable()
                ->rules('nullable', 'string', 'max:255')
                ->hideFromIndex(),
        ];
    }

    /**
     * Build an "index" query for the given resource, with the result counts.
     */
    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->scopes('withResults');
    }

    /**
     * Build a "detail" query for the given resource, with the result counts.
     */
    public static function detailQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->scopes('withResults');
    }

    /**
     * @return array<int, Card>
     */
    public function cards(NovaRequest $request): array
    {
        return [];
    }

    /**
     * @return array<int, Filter>
     */
    public function filters(NovaRequest $request): array
    {
        return [new ShortLinkChannelFilter, new ShortLinkTypeFilter];
    }

    /**
     * @return array<int, Lens>
     */
    public function lenses(NovaRequest $request): array
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @return array<int, Action>
     */
    public function actions(NovaRequest $request): array
    {
        return [
            DeleteShortLink::make()
                ->confirmText('A link that was tapped or brought members keeps its name and cannot be deleted.')
                ->confirmButtonText('Delete short link')
                ->cancelButtonText('Cancel'),
        ];
    }
}
