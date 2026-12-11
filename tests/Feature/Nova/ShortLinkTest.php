<?php

use App\Models\Admin;
use App\Models\Campaign;
use App\Models\ShortLink;
use App\Models\User;
use App\Nova\Filters\ShortLinkChannelFilter;
use App\Nova\Filters\ShortLinkTypeFilter;
use Illuminate\Support\Collection;

beforeEach(function () {
    $this->actingAs(Admin::factory()->create(), 'admin');
});

/**
 * The detail JSON of a link as field name => the whole field payload.
 *
 * @return Collection<string, array<string, mixed>>
 */
function shortLinkDetailFields(object $test, ShortLink $link): Collection
{
    return collect($test->getJson("/nova-api/short-links/{$link->getKey()}")->assertOk()->json('resource.fields'))
        ->keyBy('name');
}

test('the list shows each link with its three numbers', function () {
    seedMarketingResults();

    $rows = collect(novaRows($this->getJson('/nova-api/short-links')->assertOk()))->keyBy('Name');

    expect($rows['launch'])->toMatchArray(['Type' => 'Regular post', 'Clicks' => '212', 'Registered' => '2', 'Listings' => '2'])
        ->and($rows['ad-dog-1'])->toMatchArray(['Type' => 'Paid ad', 'Clicks' => '540', 'Registered' => '1', 'Listings' => '1']);
});

test('the short address is built on the main site and can be copied', function () {
    config(['app.url' => 'https://sniffpal.example']);
    seedMarketingResults();

    $response = $this->getJson('/nova-api/short-links')->assertOk();
    $row      = collect($response->json('resources'))
        ->first(fn (array $row): bool => collect($row['fields'])->contains('value', 'launch'));
    $field    = collect($row['fields'])->firstWhere('name', 'Short address');

    expect($field['value'])->toBe('https://sniffpal.example/go/launch')
        ->and($field['copyable'])->toBeTrue();
});

test('the detail page offers the full tagged address and can copy it', function () {
    config(['app.url' => 'https://sniffpal.example']);
    seedMarketingResults();
    $link  = ShortLink::where('code', 'launch')->firstOrFail();

    $field = shortLinkDetailFields($this, $link)['Full tagged address'];

    expect($field['value'])->toBe('https://sniffpal.example/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch')
        ->and($field['copyable'])->toBeTrue();
});

test('the detail page explains the numbers and the paid-ad fallback in panel help', function () {
    seedMarketingResults();
    $link   = ShortLink::where('code', 'launch')->firstOrFail();

    $panels = collect($this->getJson("/nova-api/short-links/{$link->getKey()}")->assertOk()->json('panels'))->pluck('helpText', 'name');

    expect($panels['Results'])->toContain('Preview robots are left out', 'last tagged link', 'later deleted')
        ->and($panels['Tagged address'])->toContain('if Meta refuses the short address');
});

test('the channel filter narrows the list and is the only Channel filter', function () {
    seedMarketingResults();

    $rows    = novaRows($this->getJson('/nova-api/short-links?filters='.novaFilter(ShortLinkChannelFilter::class, 'facebook_ad'))->assertOk());
    $filters = collect($this->getJson('/nova-api/short-links/filters')->assertOk()->json())->where('name', 'Channel');

    expect(collect($rows)->pluck('Name')->all())->toBe(['ad-dog-1'])
        ->and($filters)->toHaveCount(1);
});

test('a name must be lower-case letters, digits and hyphens', function (string $code) {
    $this->postJson('/nova-api/short-links', ['code' => $code, 'destination' => '/pets', 'channel' => 'facebook_page'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect(ShortLink::count())->toBe(0);
})->with(['Launch', 'launch dec', 'حملة', 'a']);

test('a name cannot be used twice', function () {
    ShortLink::factory()->create(['code' => 'launch']);

    $this->postJson('/nova-api/short-links', ['code' => 'launch', 'destination' => '/pets', 'channel' => 'facebook_page'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

test('the destination must be a page on this site', function (string $destination) {
    $this->postJson('/nova-api/short-links', ['code' => 'launch', 'destination' => $destination, 'channel' => 'facebook_page'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('destination');
})->with(['pets', '//evil.example', 'https://evil.example', '/go/launch']);

test('the channel must be one of the list', function () {
    $this->postJson('/nova-api/short-links', ['code' => 'launch', 'destination' => '/pets', 'channel' => 'tiktok'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channel');
});

test('a new link starts at zero whatever the form sends', function () {
    $this->postJson('/nova-api/short-links', ['code' => 'launch', 'destination' => '/pets', 'channel' => 'facebook_page', 'clicks' => 999])
        ->assertCreated();

    expect(ShortLink::where('code', 'launch')->firstOrFail()->clicks)->toBe(0);
});

test('only the destination and the note can change', function () {
    $link  = ShortLink::factory()->create(['code' => 'launch', 'channel' => 'facebook_page', 'destination' => '/pets', 'campaign_id' => null]);
    $other = Campaign::factory()->create();

    $this->putJson("/nova-api/short-links/{$link->getKey()}", [
        'code'        => 'other',
        'channel'     => 'whatsapp',
        'campaign'    => $other->getKey(),
        'destination' => '/pets?type=adoption',
        'note'        => 'Pinned post',
    ])->assertOk();

    $link->refresh();

    expect($link->destination)->toBe('/pets?type=adoption')
        ->and($link->note)->toBe('Pinned post')
        ->and($link->code)->toBe('launch')
        ->and($link->channel->value)->toBe('facebook_page')
        ->and($link->campaign_id)->toBeNull();
});

test('the type filter separates paid ads from regular posts', function (string $type, array $codes) {
    seedMarketingResults();

    $rows = novaRows($this->getJson('/nova-api/short-links?filters='.novaFilter(ShortLinkTypeFilter::class, $type))->assertOk());

    expect(collect($rows)->pluck('Name')->sort()->values()->all())->toBe($codes);
})->with([
    'paid'    => ['paid', ['ad-dog-1']],
    'regular' => ['regular', ['launch', 'tips-12']],
]);

test('the built-in delete is off', function () {
    $link = ShortLink::factory()->create();

    $this->deleteJson('/nova-api/short-links?resources[]='.$link->getKey());

    $this->assertModelExists($link);
});

test('a tapped link is not deleted', function () {
    $link = ShortLink::factory()->create(['code' => 'tapped', 'clicks' => 1]);

    $this->postJson('/nova-api/short-links/action?action=delete-short-link', ['resources' => [$link->getKey()]])
        ->assertOk()
        ->assertJsonPath('danger', 'Nothing was deleted. tapped has been tapped or has brought members, so its name must stay taken.');

    $this->assertModelExists($link);
});

test('a link that brought a member is not deleted, even a deleted member', function () {
    $link = ShortLink::factory()->create(['code' => 'brought', 'clicks' => 0]);
    User::factory()->create(['utm_content' => 'brought'])->delete();

    $this->postJson('/nova-api/short-links/action?action=delete-short-link', ['resources' => [$link->getKey()]])
        ->assertOk()
        ->assertJsonStructure(['danger']);

    $this->assertModelExists($link);
});

test('every blocked link of a selection is named', function () {
    $first   = ShortLink::factory()->create(['code' => 'one', 'clicks' => 1]);
    $second  = ShortLink::factory()->create(['code' => 'two', 'clicks' => 2]);

    $message = $this->postJson('/nova-api/short-links/action?action=delete-short-link', ['resources' => [$first->getKey(), $second->getKey()]])
        ->assertOk()
        ->json('danger');

    expect($message)->toContain('one')->toContain('two');
});

test('an unused link is deleted', function () {
    $link = ShortLink::factory()->create(['clicks' => 0]);

    $this->postJson('/nova-api/short-links/action?action=delete-short-link', ['resources' => [$link->getKey()]])
        ->assertOk()
        ->assertJsonMissingPath('danger');

    $this->assertModelMissing($link);
});

test('a campaign page lists its links', function () {
    seedMarketingResults();
    $campaign = Campaign::where('tag', 'launch-dec')->firstOrFail();

    $rows     = novaRows($this->getJson("/nova-api/short-links?viaResource=campaigns&viaResourceId={$campaign->getKey()}&viaRelationship=shortLinks&relationshipType=hasMany")->assertOk());

    expect(collect($rows)->pluck('Name')->sort()->values()->all())->toBe(['ad-dog-1', 'launch']);
});
