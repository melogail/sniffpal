<?php

use App\Enums\ShortLinkChannel;
use App\Models\Campaign;
use App\Models\Pet;
use App\Models\ShortLink;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * First-party routes: no host of their own and not a vendor dashboard. Nova
 * answers on every host while NOVA_DOMAIN is unset, so it is dropped by path.
 *
 * @return Collection<int, Route>
 */
function applicationRoutes(): Collection
{
    return collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => $route->getDomain() === null
            && preg_match('#^(nova|nova-api|nova-vendor|horizon|telescope|pulse|_boost|_debugbar|sanctum|broadcasting|storage|livewire)(/|$)#', $route->uri()) !== 1)
        ->values();
}

/**
 * The middleware a route really runs, groups expanded and priority-sorted,
 * as "Class" or "Class:params" strings.
 *
 * @return list<string>
 */
function routeMiddleware(Route $route): array
{
    return array_values(array_filter(app('router')->gatherRouteMiddleware($route), 'is_string'));
}

/**
 * Sign the user in on a phone that has registered for push: a real Sanctum
 * row carrying a Firebase token, the way RegisterPushToken leaves it.
 */
function phoneFor(User $user, string $token = 'fcm-abc'): PersonalAccessToken
{
    return tap(
        $user->createToken('Pixel')->accessToken,
        fn (PersonalAccessToken $row) => $row->forceFill(['push_token' => $token])->save(),
    );
}

/**
 * The marketing report fixture: campaign `launch-dec` with a page link and a paid
 * link, plus a link without a campaign, and the members and listings they brought.
 */
function seedMarketingResults(): void
{
    $campaign = Campaign::factory()->create(['tag' => 'launch-dec']);

    ShortLink::factory()->for($campaign)->create(['code' => 'launch', 'channel' => ShortLinkChannel::FacebookPage, 'clicks' => 212]);
    ShortLink::factory()->for($campaign)->create(['code' => 'ad-dog-1', 'channel' => ShortLinkChannel::FacebookAd, 'clicks' => 540]);
    ShortLink::factory()->create(['code' => 'tips-12', 'channel' => ShortLinkChannel::FacebookPage, 'clicks' => 48]);

    $member   = function (?string $content, ?string $medium, ?string $campaignTag, int $listings = 0): User {
        $user = User::factory()->create(['utm_content' => $content, 'utm_medium' => $medium, 'utm_campaign' => $campaignTag]);
        Pet::factory()->count($listings)->for($user)->create();

        return $user;
    };

    $a        = $member('launch', 'page', 'launch-dec', 2);
    $a->pets()->first()->delete();
    $member('launch', 'page', 'launch-dec');
    $member('ad-dog-1', 'paid', 'launch-dec', 1);
    $member('ads-manager-ad', 'paid', 'launch-dec', 1);
    $member('launch', 'page', 'launch-dec', 1)->delete();
    $member('tips-12', 'page', null);
    $member(null, null, null, 1);
}

/**
 * Nova's `filters` query parameter for one filter key and value.
 */
function novaFilter(string $key, string $value): string
{
    return base64_encode((string) json_encode([[$key => $value]]));
}

/**
 * The rows of a Nova listing, each as field name => shown value. Nova shows a
 * Number field as text, so counts read '3', not 3.
 *
 * @return list<array<string, mixed>>
 */
function novaRows(TestResponse $response): array
{
    return collect($response->json('resources'))
        ->map(fn (array $row): array => collect($row['fields'])
            ->mapWithKeys(fn (array $field): array => [$field['name'] => $field['displayedAs'] ?? $field['value']])
            ->all())
        ->all();
}
