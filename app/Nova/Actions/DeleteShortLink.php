<?php

namespace App\Nova\Actions;

use App\Models\ShortLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Actions\DestructiveAction;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Http\Requests\NovaRequest;
use Throwable;

/**
 * Delete a short link that was never tapped and never brought a member.
 *
 * A used name must stay taken, or a new link could inherit the old one's
 * members. Members are counted `withTrashed()`. The refusal names every
 * blocked link and writes nothing; names go through `e()` because Nova renders
 * a danger toast as HTML. The selection is one transaction, as
 * .ai/rules/nova-actions.md requires.
 */
class DeleteShortLink extends DestructiveAction
{
    /**
     * The displayable name of the action.
     *
     * @var \Stringable|string
     */
    public $name = 'Delete Short Link';

    /**
     * Perform the action on the given models.
     *
     * @param  Collection<int, ShortLink>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $blocked = $models->filter(fn (ShortLink $link): bool => $link->clicks > 0 || $link->members()->withTrashed()->exists());

        if ($blocked->isNotEmpty()) {
            return ActionResponse::danger(sprintf(
                'Nothing was deleted. %s has been tapped or has brought members, so its name must stay taken.',
                $blocked->map(fn (ShortLink $link): string => e($link->code))->join(', '),
            ));
        }

        try {
            DB::transaction(fn () => $models->each->delete());
        } catch (Throwable $exception) {
            report($exception);

            return ActionResponse::danger(
                'Nothing was deleted. One of the selected links could not be removed, so the whole selection was rolled back. The failure has been logged.',
            );
        }

        return ActionResponse::message($models->count() === 1
            ? '1 short link deleted.'
            : sprintf('%d short links deleted.', $models->count()));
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
