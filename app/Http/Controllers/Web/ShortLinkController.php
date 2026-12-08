<?php

namespace App\Http\Controllers\Web;

use App\Actions\ShortLinks\FollowShortLink;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * `GET go/{code?}`: forwards a marketing short link to a tagged page on this
 * site. Three decisions are recorded here so they are not undone:
 *
 * - No `$this->authorize()`. A short link belongs to no member; the Nova policy
 *   governs it on the admin guard, and the forward is public by purpose.
 * - The GET writes, on purpose (design, "The forward"): the tap is the event,
 *   and a link click cannot be split onto a POST. Prefetches, HEAD requests and
 *   robots are forwarded and not counted, and the limiter bounds the rest.
 * - The cap answers with the forward, never a 429 (see `uncounted()`): a person
 *   behind a shared carrier address must still arrive.
 */
class ShortLinkController extends Controller
{
    public function show(Request $request, FollowShortLink $follow): RedirectResponse
    {
        $prefetch = str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')
            || str_contains(strtolower((string) $request->header('X-Purpose')), 'preview')
            || strtolower((string) $request->header('X-Moz')) === 'prefetch';

        return $this->forward($request, $follow, $request->isMethod('GET') && ! $prefetch);
    }

    /**
     * The same forward without the count; what the limiter answers past its cap.
     */
    public function uncounted(Request $request): RedirectResponse
    {
        return $this->forward($request, app(FollowShortLink::class), false);
    }

    private function forward(Request $request, FollowShortLink $follow, bool $counts): RedirectResponse
    {
        $path = $follow->handle(
            (string) $request->route('code'),
            $request->query(),
            $request->userAgent(),
            $counts,
        );

        return redirect()->to($path, 302, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
