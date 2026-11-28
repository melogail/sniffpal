<?php

use App\Models\Admin;
use App\Models\Pet;
use App\Models\User;
use App\Nova\Filters\RegistrationSourceFilter;
use Illuminate\Testing\TestResponse;

const FACEBOOK_AD = ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'launch', 'utm_content' => 'ad-3'];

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

/**
 * Three accounts from one Facebook ad (one with a live listing, one whose only
 * listing was deleted by its owner, one with none), one from an untagged Google
 * link, two with no source (one with a listing), and a deleted account from the
 * same ad that must not be counted.
 */
function seedRegistrationSources(): void
{
    [$posted, $deletedListing] = User::factory()->count(3)->create([...FACEBOOK_AD, 'created_at' => now()->subDays(10)]);
    Pet::factory()->for($posted)->create();
    Pet::factory()->for($deletedListing)->create()->delete();

    User::factory()->create(['referrer_host' => 'google.com']);

    [$direct]                  = User::factory()->count(2)->create();
    Pet::factory()->for($direct)->create();

    User::factory()->create(FACEBOOK_AD)->delete();
}

beforeEach(function () {
    $this->actingAs(Admin::factory()->create(), 'admin');
});

test('the registration sources report counts registrations and posters per source', function () {
    seedRegistrationSources();

    $response = $this->getJson('/nova-api/users/lens/registration-sources')->assertOk();

    expect(novaRows($response))->toBe([
        ['Source' => 'facebook', 'Medium' => 'paid', 'Campaign' => 'launch', 'Ad' => 'ad-3', 'Registered' => '3', 'Posted' => '2', 'Posted %' => '67%'],
        ['Source' => 'Direct or unknown', 'Medium' => null, 'Campaign' => null, 'Ad' => null, 'Registered' => '2', 'Posted' => '1', 'Posted %' => '50%'],
        ['Source' => 'google.com', 'Medium' => null, 'Campaign' => null, 'Ad' => null, 'Registered' => '1', 'Posted' => '0', 'Posted %' => '0%'],
    ]);
});

test('a row of the report is a group, so it offers no way to open or change a user', function () {
    seedRegistrationSources();

    $this->getJson('/nova-api/users/lens/registration-sources')
        ->assertOk()
        ->assertJsonPath('hasId', false);
});

test('the report can be limited to registrations in a date range', function (string $bound, string $date, int $facebook) {
    seedRegistrationSources();
    User::factory()->create([...FACEBOOK_AD, 'created_at' => now()->subDays(2)]);

    $response = $this->getJson('/nova-api/users/lens/registration-sources?filters='.novaFilter("registered-{$bound}", $date))->assertOk();

    expect(collect(novaRows($response))->firstWhere('Source', 'facebook')['Registered'])->toBe((string) $facebook);
})->with([
    'from'                 => ['from', fn () => now()->subDays(5)->toDateString(), 1],
    'until'                => ['until', fn () => now()->subDays(5)->toDateString(), 3],
    'from the day itself'  => ['from', fn () => now()->subDays(10)->toDateString(), 4],
    'until the day itself' => ['until', fn () => now()->subDays(10)->toDateString(), 3],
]);

test('the report counts its rows for the pager', function () {
    seedRegistrationSources();

    $this->getJson('/nova-api/users/lens/registration-sources/count')->assertOk()->assertJsonPath('count', 3);
});

test('a user shows where they registered from', function () {
    $user   = User::factory()->create([...FACEBOOK_AD, 'utm_term' => 'puppies', 'referrer_host' => 'facebook.com']);

    $fields = collect($this->getJson("/nova-api/users/{$user->getKey()}")->assertOk()->json('resource.fields'))
        ->pluck('value', 'attribute');

    expect($fields->only(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'referrer_host'])->all())->toBe([
        'utm_source'    => 'facebook',
        'utm_medium'    => 'paid',
        'utm_campaign'  => 'launch',
        'utm_content'   => 'ad-3',
        'utm_term'      => 'puppies',
        'referrer_host' => 'facebook.com',
    ]);
});

test('editing a user in Nova cannot change where they registered from', function () {
    $user = User::factory()->create(FACEBOOK_AD);

    $this->putJson("/nova-api/users/{$user->getKey()}", ['name' => 'Edited Name', 'locale' => $user->locale, 'utm_source' => 'changed'])
        ->assertOk();

    expect($user->fresh())->name->toBe('Edited Name')->utm_source->toBe('facebook');
});

test('the users list can be filtered by source', function (string $value, int $expected) {
    seedRegistrationSources();

    $response = $this->getJson('/nova-api/users?filters='.novaFilter(RegistrationSourceFilter::class, $value))->assertOk();

    expect($response->json('resources'))->toHaveCount($expected);
})->with([
    'a tagged source'   => ['facebook', 3],
    'a referring site'  => ['google.com', 1],
    'direct or unknown' => [RegistrationSourceFilter::NONE, 2],
]);

test('the source filter offers every source on record', function () {
    seedRegistrationSources();

    $filter = collect($this->getJson('/nova-api/users/filters')->assertOk()->json())
        ->firstWhere('class', RegistrationSourceFilter::class);

    expect(collect($filter['options'])->pluck('value', 'label')->all())->toBe([
        'facebook'          => 'facebook',
        'google.com'        => 'google.com',
        'Direct or unknown' => RegistrationSourceFilter::NONE,
    ]);
});
