<?php

namespace App\Nova;

use App\Concerns\MarketingValidationRules;
use App\Nova\Actions\DeleteCampaign;
use App\Nova\Policies\CampaignPolicy;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Resources\MergeValue;
use Illuminate\Validation\Rule;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Card;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Lenses\Lens;
use Laravel\Nova\Panel;
use Laravel\Nova\ResourceTool;

/**
 * A marketing campaign: its tag travels in every short link and decides which
 * registrations and listings count toward it.
 *
 * Deleting never goes through Nova's built-in delete: CampaignPolicy::delete
 * returns false and Actions\DeleteCampaign refuses while links remain.
 *
 * @extends \App\Nova\Resource<\App\Models\Campaign>
 */
class Campaign extends Resource
{
    use MarketingValidationRules;

    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Campaign>
     */
    public static $model  = \App\Models\Campaign::class;

    /**
     * The Nova-only policy the resource corresponds to.
     *
     * @var class-string<CampaignPolicy>
     */
    public static $policy = CampaignPolicy::class;

    /**
     * @var string
     */
    public static $title  = 'name';

    /**
     * @var string
     */
    public static $group  = 'Marketing';

    /**
     * @var array<int, string>
     */
    public static $search = ['id', 'name', 'tag'];

    /**
     * Get the fields displayed by the resource.
     *
     * @return array<int, Field|Panel|ResourceTool|MergeValue>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Name')
                ->sortable()
                ->rules('required', 'string', 'max:255'),

            Text::make('Tag')
                ->sortable()
                ->rules($this->tagRules(Rule::unique('campaigns', 'tag')))
                ->hideWhenUpdating()
                ->help('Lower-case letters, digits and hyphens. Travels in every link of this campaign and cannot be changed later.'),

            Number::make('Links', 'links_count')->exceptOnForms(),

            Number::make('Clicks', fn (): int => (int) $this->resource->clicks_total)
                ->exceptOnForms()
                ->help('Taps, not people. Preview robots are left out.'),

            Number::make('Registered', 'registered_count')
                ->exceptOnForms()
                ->help('Website registrations within 30 days of the tap. The last tagged link a person tapped gets the credit. App registrations are not counted.'),

            Number::make('Listings', 'listings_count')
                ->exceptOnForms()
                ->help('Listings posted by those members, including ones they later deleted.'),

            HasMany::make('Short links', 'shortLinks', ShortLink::class),

            new Panel('Results by type', [
                Text::make('Regular posts', fn (): string => $this->results(
                    (int) $this->resource->clicks_total - (int) $this->resource->paid_clicks,
                    (int) $this->resource->registered_count - (int) $this->resource->paid_registered_count,
                    (int) $this->resource->listings_count - (int) $this->resource->paid_listings_count,
                ))->onlyOnDetail(),

                Text::make('Paid ads', fn (): string => $this->results(
                    (int) $this->resource->paid_clicks,
                    (int) $this->resource->paid_registered_count,
                    (int) $this->resource->paid_listings_count,
                ))->onlyOnDetail(),

                Text::make('Total', fn (): string => $this->results(
                    (int) $this->resource->clicks_total,
                    (int) $this->resource->registered_count,
                    (int) $this->resource->listings_count,
                ))->onlyOnDetail(),
            ]),
        ];
    }

    /**
     * One line of the results panel.
     */
    protected function results(int $clicks, int $registered, int $listings): string
    {
        return sprintf('%d clicks · %d registered · %d listings', $clicks, $registered, $listings);
    }

    /**
     * Build an "index" query for the given resource, with the result totals.
     */
    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->scopes('withResults');
    }

    /**
     * Build a "detail" query for the given resource, with the result totals.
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
        return [];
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
            DeleteCampaign::make()
                ->confirmText('A campaign can only be deleted once it has no short links.')
                ->confirmButtonText('Delete campaign')
                ->cancelButtonText('Cancel'),
        ];
    }
}
