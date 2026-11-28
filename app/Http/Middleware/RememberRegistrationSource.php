<?php

namespace App\Http\Middleware;

use App\Actions\Users\ResolveRegistrationSource;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers where a visitor came from until they register.
 *
 * A session would forget after two idle hours, and somebody who clicks an ad
 * today and registers tomorrow would be recorded as a direct visit; the cookie
 * lasts 30 days. It is encrypted like every cookie not excepted in
 * bootstrap/app.php, so the browser cannot edit it.
 *
 * Only page views (GET) by visitors who are not signed in count: a signed-in
 * member already has a source, and it never changes after registration.
 */
class RememberRegistrationSource
{
    public function __construct(private readonly ResolveRegistrationSource $resolveRegistrationSource) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->user() === null) {
            $source = $this->resolveRegistrationSource->fromVisit($request);

            if ($source !== null) {
                Cookie::queue(
                    ResolveRegistrationSource::COOKIE,
                    (string) json_encode($source),
                    ResolveRegistrationSource::COOKIE_MINUTES,
                );
            }
        }

        return $next($request);
    }
}
