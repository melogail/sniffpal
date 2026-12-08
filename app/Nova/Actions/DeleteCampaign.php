<?php

namespace App\Nova\Actions;

use App\Models\Campaign;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Actions\DestructiveAction;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Http\Requests\NovaRequest;
use Throwable;

/**
 * Delete a campaign, but only once none of its short links is left.
 *
 * The refusal names the campaign and writes nothing. The name goes through
 * `e()` because Nova renders a danger toast as HTML; see DeleteCategory. The
 * selection is one transaction and a failure is a sentence, as
 * .ai/rules/nova-actions.md requires.
 */
class DeleteCampaign extends DestructiveAction
{
    /**
     * The displayable name of the action.
     *
     * @var \Stringable|string
     */
    public $name = 'Delete Campaign';

    /**
     * Perform the action on the given models.
     *
     * @param  Collection<int, Campaign>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $blocked = $models->first(fn (Campaign $campaign): bool => $campaign->shortLinks()->exists());

        if ($blocked !== null) {
            return ActionResponse::danger(sprintf(
                'Nothing was deleted. %s still has %d short link(s). Delete or keep those links first.',
                e($blocked->name),
                $blocked->shortLinks()->count(),
            ));
        }

        try {
            DB::transaction(fn () => $models->each->delete());
        } catch (Throwable $exception) {
            report($exception);

            return ActionResponse::danger(
                'Nothing was deleted. One of the selected campaigns could not be removed, so the whole selection was rolled back. The failure has been logged.',
            );
        }

        return ActionResponse::message($models->count() === 1
            ? '1 campaign deleted.'
            : sprintf('%d campaigns deleted.', $models->count()));
    }

    /**
     * Get the fields available on the action.
     *
     * @return array<int, Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
