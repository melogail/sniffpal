<?php

namespace App\Actions\Users;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Works out where a visitor, and later the account they register, came from.
 *
 * The answer is up to six values: the five UTM tags of the last tagged link the
 * visitor opened, and the site an untagged link was on. `fromVisit()` decides
 * what a page view is worth remembering (Http\Middleware\RememberRegistrationSource
 * puts it in a 30-day cookie); the cookie is read back at registration.
 *
 * Every value passes through `clean()`, and a value that fails it is dropped,
 * never rejected: nothing a visitor's URL, headers or cookie can hold may stop
 * or fail a registration.
 *
 * Any second way of creating accounts (social sign-in was one until 2026-11-19)
 * must take its source from here too, or every account it creates is recorded
 * as a direct visit.
 */
class ResolveRegistrationSource
{
    public const COOKIE         = 'registration_source';

    /** Thirty days, in minutes. */
    public const COOKIE_MINUTES = 43200;

    /**
     * The most the cookie's JSON may weigh. Encrypted, 700 bytes becomes a
     * Set-Cookie line of about 1.6 KB (measured), which leaves room beside the session and
     * XSRF cookies inside nginx's default 4 KB header buffer (the 502 recorded in
     * bootstrap/app.php) and stays under the 4,096 bytes a browser will store.
     */
    private const COOKIE_BYTES  = 700;

    public const TAGS           = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public const REFERRER       = 'referrer_host';

    /**
     * Networks that add their own click id to a link, for links nobody tagged.
     * Facebook's in-app browser often sends no referrer at all, so without this
     * a link pasted into a Facebook group looks like a direct visit.
     */
    private const CLICK_IDS     = ['fbclid' => 'facebook', 'gclid' => 'google'];

    /**
     * The source to store on an account being registered.
     *
     * The mobile app has no cookie and sends the tags with the registration
     * itself (`$input`); the website's visitor carries them in the cookie.
     * Input wins when it holds a usable tag. A cookie that does not decode to
     * an object is no source, not an error.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, string>
     */
    public function handle(array $input, Request $request): array
    {
        $fromInput = $this->clean(Arr::only($input, self::TAGS));

        if ($fromInput !== []) {
            return $fromInput;
        }

        $cookie    = $request->cookie(self::COOKIE);
        $decoded   = is_string($cookie) ? json_decode($cookie, true) : null;

        return is_array($decoded) ? $this->clean($decoded) : [];
    }

    /**
     * Keep the known keys whose value is usable text: trimmed, lower-cased so
     * `Facebook` and `facebook` are one row in the report, and cut to the
     * column's 255 characters.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    public function clean(array $values): array
    {
        $clean = [];

        foreach ([...self::TAGS, self::REFERRER] as $key) {
            $value = $values[$key] ?? null;

            if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
                continue;
            }

            $value = mb_substr(mb_strtolower(trim($value)), 0, 255);

            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * The cookie's value for a source, never heavier than COOKIE_BYTES.
     *
     * Unescaped, so an Arabic campaign name costs two bytes a character and not
     * the six of a `\uXXXX` escape. Real tags fit as they are; when a link was
     * built to be huge, the longest value is halved until the whole fits, which
     * keeps every tag present rather than dropping the cookie.
     *
     * @param  array<string, string>  $source
     */
    public function encode(array $source): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        while (strlen($json = (string) json_encode($source, $flags)) > self::COOKIE_BYTES) {
            $longest          = collect($source)->sortByDesc(fn (string $value): int => strlen($value))->keys()->first();
            $source[$longest] = mb_substr($source[$longest], 0, intdiv(mb_strlen($source[$longest]), 2));
        }

        return $json;
    }

    /**
     * What this page view should be remembered as, or null to leave any
     * existing cookie alone. A tagged link always wins, as it does in Google
     * Analytics; a bare referrer only counts when nothing is remembered yet.
     *
     * @return array<string, string>|null
     */
    public function fromVisit(Request $request): ?array
    {
        $referrer = $this->clean([self::REFERRER => $this->externalReferrerHost($request)]);
        $tags     = $this->clean(Arr::only($request->query(), self::TAGS));

        if ($tags !== []) {
            return [...$tags, ...$referrer];
        }

        foreach (self::CLICK_IDS as $parameter => $network) {
            $clickId = $request->query($parameter);

            if (is_string($clickId) && $clickId !== '') {
                return ['utm_source' => $network, 'utm_medium' => 'untagged', ...$referrer];
            }
        }

        if ($referrer !== [] && $request->cookie(self::COOKIE) === null) {
            return $referrer;
        }

        return null;
    }

    /**
     * The host of the page that linked here, when it is somebody else's site.
     *
     * Our own host and its subdomains (the Nova and docs hosts) are navigation,
     * not a source. One leading `www.`, `m.`, `l.` or `lm.` label is removed so
     * Facebook's link shims and mobile site all read `facebook.com`.
     */
    private function externalReferrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = mb_strtolower($host);

        foreach ([$request->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)] as $own) {
            if (is_string($own) && $own !== '' && ($host === $own || str_ends_with($host, '.'.$own))) {
                return null;
            }
        }

        return preg_replace('/^(www|m|l|lm)\./', '', $host);
    }
}
