<?php

namespace App\Actions\ShortLinks;

use App\Actions\Users\ResolveRegistrationSource;
use App\Models\ShortLink;

/**
 * Work out where a `/go/<code>` tap goes, and count it when a person made it.
 *
 * A tap is never refused: an unknown code goes to the home page with what the
 * visitor arrived with (minus `utm_*`, which only a known link may set), and a
 * count that fails is reported, not raised, so the forward still happens. The
 * counter is incremented atomically without touching `updated_at`, for the
 * reason Pets\RecordPetView documents.
 *
 * Robots (link-preview fetchers, crawlers, scripts, an empty agent) get the
 * same forward as people and are only left out of the count. In-app browsers
 * (`FBAN`, `FB_IAB`, `Instagram`) are people and do not match.
 */
class FollowShortLink
{
    private const ROBOT_AGENT = '/bot|crawl|spider|preview|facebookexternalhit|facebookcatalog|meta-external|whatsapp|slack|discord|skype|curl|wget|python-requests|okhttp|go-http-client|axios|java\/|headless/i';

    /**
     * @param  array<string, mixed>  $carried
     * @return string The site-relative path to forward to.
     */
    public function handle(string $code, array $carried, ?string $userAgent, bool $counts): string
    {
        $link = ShortLink::with('campaign')->where('code', mb_strtolower($code))->first();

        if ($link === null) {
            $query = array_diff_key($carried, array_flip(ResolveRegistrationSource::TAGS));

            return '/'.($query === [] ? '' : '?'.http_build_query($query));
        }

        if ($counts && ! $this->isRobot($userAgent)) {
            rescue(fn () => ShortLink::withoutTimestamps(fn () => $link->increment('clicks')));
        }

        return $link->target($carried);
    }

    private function isRobot(?string $userAgent): bool
    {
        return $userAgent === null || $userAgent === '' || preg_match(self::ROBOT_AGENT, $userAgent) === 1;
    }
}
