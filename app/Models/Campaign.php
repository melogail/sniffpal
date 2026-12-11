<?php

namespace App\Models;

use App\Enums\ShortLinkChannel;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A marketing campaign: the `utm_campaign` tag its short links forward with.
 *
 * @property int $id
 * @property string $name
 * @property string $tag
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $links_count Set by withResults().
 * @property-read int|string|null $clicks_total Set by withResults(); null without links.
 * @property-read int|string|null $paid_clicks Set by withResults(); null without paid links.
 * @property-read int|null $registered_count Set by withResults().
 * @property-read int|null $paid_registered_count Set by withResults().
 * @property-read int|null $listings_count Set by withResults().
 * @property-read int|null $paid_listings_count Set by withResults().
 */
#[Fillable(['name', 'tag'])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    /**
     * @return HasMany<ShortLink, $this>
     */
    public function shortLinks(): HasMany
    {
        return $this->hasMany(ShortLink::class);
    }

    /**
     * Every member tagged with this campaign, whether or not a short link brought them.
     *
     * @return HasMany<User, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'utm_campaign', 'tag');
    }

    /**
     * @return HasManyThrough<Pet, User, $this>
     */
    public function listings(): HasManyThrough
    {
        return $this->hasManyThrough(Pet::class, User::class, 'utm_campaign', 'user_id', 'tag', 'id');
    }

    /**
     * Adds the link, click, member and listing totals, each with its paid share
     * (`utm_medium` = paid for people, a paid channel for clicks). A listing its owner deleted still counts.
     *
     * @param  Builder<Campaign>  $query
     */
    #[Scope]
    protected function withResults(Builder $query): void
    {
        $paidChannels = array_map(fn (ShortLinkChannel $channel): string => $channel->value, ShortLinkChannel::paid());

        $query
            ->withCount([
                'shortLinks as links_count',
                'members as registered_count',
                'members as paid_registered_count' => fn (Builder $users) => $users->where('users.utm_medium', 'paid'),
                'listings as listings_count'       => fn ($pets) => $pets->withTrashed(),
                'listings as paid_listings_count'  => fn ($pets) => $pets->withTrashed()->where('users.utm_medium', 'paid'),
            ])
            ->withSum('shortLinks as clicks_total', 'clicks')
            ->withSum(['shortLinks as paid_clicks' => fn (Builder $links) => $links->whereIn('channel', $paidChannels)], 'clicks');
    }
}
