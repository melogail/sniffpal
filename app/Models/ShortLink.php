<?php

namespace App\Models;

use App\Actions\Users\ResolveRegistrationSource;
use App\Enums\ShortLinkChannel;
use Database\Factories\ShortLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A named `/go/<code>` link that forwards to a page on this site with utm tags.
 *
 * `clicks` stays out of the fillable list: only the redirect counts it.
 *
 * @property int $id
 * @property string $code
 * @property string $destination
 * @property ShortLinkChannel $channel
 * @property int|null $campaign_id
 * @property string|null $note
 * @property int $clicks
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Campaign|null $campaign
 * @property-read int|null $registered_count Set by withResults().
 * @property-read int|null $listings_count Set by withResults().
 */
#[Fillable(['code', 'destination', 'channel', 'campaign_id', 'note'])]
class ShortLink extends Model
{
    /** @use HasFactory<ShortLinkFactory> */
    use HasFactory;

    protected $attributes = ['clicks' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => ShortLinkChannel::class,
            'clicks'  => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * Members who registered through this link.
     *
     * @return HasMany<User, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'utm_content', 'code');
    }

    /**
     * Listings posted by those members.
     *
     * @return HasManyThrough<Pet, User, $this>
     */
    public function listings(): HasManyThrough
    {
        return $this->hasManyThrough(Pet::class, User::class, 'utm_content', 'user_id', 'code', 'id');
    }

    /**
     * Adds `registered_count` and `listings_count`. A listing its owner deleted still counts.
     *
     * @param  Builder<ShortLink>  $query
     */
    #[Scope]
    protected function withResults(Builder $query): void
    {
        $query->withCount([
            'members as registered_count',
            'listings as listings_count' => fn ($pets) => $pets->withTrashed(),
        ]);
    }

    /**
     * The utm tags this link forwards with, in the order they are written.
     *
     * @return array<string, string>
     */
    public function tags(): array
    {
        $tags = ['utm_source' => $this->channel->source(), 'utm_medium' => $this->channel->medium()];

        if ($this->campaign !== null) {
            $tags['utm_campaign'] = $this->campaign->tag;
        }

        return $tags + ['utm_content' => $this->code];
    }

    /**
     * The site-relative path to forward to: the destination, what the visitor
     * arrived with, and this link's tags. Reads `campaign`; callers eager-load it.
     *
     * @param  array<string, mixed>  $carried
     */
    public function target(array $carried = []): string
    {
        $destination = self::isOnSitePath($this->destination) ? $this->destination : '/';

        $parts       = parse_url($destination);
        parse_str($parts['query'] ?? '', $own);

        $withoutUtm  = fn (array $query): array => array_diff_key($query, array_flip(ResolveRegistrationSource::TAGS));
        $query       = array_merge($withoutUtm($carried), $withoutUtm($own), $this->tags());

        return ($parts['path'] ?? '/').'?'.http_build_query($query).(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * An on-site path that is not itself a short link, read as written and as
     * the browser will decode it (`/%67o/x` is `/go/x`). The one definition
     * behind the form rule and the tap-time guard.
     */
    public static function isOnSitePath(string $destination): bool
    {
        return preg_match('~^/(?![/\\\\])\S*\z~', $destination) === 1
            && preg_match('~^/go(/|\?|#|\z)~i', rawurldecode($destination)) !== 1;
    }

    public function shortUrl(): string
    {
        return rtrim(config('app.url'), '/').'/go/'.$this->code;
    }

    public function taggedUrl(): string
    {
        return rtrim(config('app.url'), '/').$this->target();
    }
}
