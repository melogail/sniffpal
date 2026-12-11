<?php

use App\Models\Admin;
use App\Models\Campaign;
use App\Models\ShortLink;

beforeEach(function () {
    $this->actingAs(Admin::factory()->create(), 'admin');
});

/**
 * Nova shows a Number field as text, so the totals read '752', not 752.
 */
test('the campaign list shows the totals', function () {
    seedMarketingResults();

    $row = novaRows($this->getJson('/nova-api/campaigns')->assertOk())[0];

    expect($row)->toMatchArray(['Links' => '2', 'Clicks' => '752', 'Registered' => '4', 'Listings' => '4']);
});

test('the campaign page splits regular posts and paid ads', function () {
    seedMarketingResults();
    $campaign = Campaign::where('tag', 'launch-dec')->firstOrFail();

    $fields   = collect($this->getJson("/nova-api/campaigns/{$campaign->getKey()}")->assertOk()->json('resource.fields'))
        ->mapWithKeys(fn (array $field): array => [$field['name'] => $field['value']]);

    expect($fields->only(['Regular posts', 'Paid ads', 'Total'])->all())->toBe([
        'Regular posts' => '212 clicks · 2 registered · 2 listings',
        'Paid ads'      => '540 clicks · 2 registered · 2 listings',
        'Total'         => '752 clicks · 4 registered · 4 listings',
    ]);
});

test('the campaign page explains the numbers in panel help', function () {
    seedMarketingResults();
    $campaign = Campaign::where('tag', 'launch-dec')->firstOrFail();

    $help     = collect($this->getJson("/nova-api/campaigns/{$campaign->getKey()}")->assertOk()->json('panels'))->pluck('helpText', 'name');

    expect($help['Results by type'])->toContain('Preview robots are left out', 'last tagged link', 'later deleted');
});

test('a tag must be lower-case letters, digits and hyphens', function (string $tag) {
    $this->postJson('/nova-api/campaigns', ['name' => 'Launch', 'tag' => $tag])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tag');

    expect(Campaign::count())->toBe(0);
})->with(['Launch Dec', 'حملة', 'a', 'launch--dec']);

test('a tag cannot be used twice', function () {
    Campaign::factory()->create(['tag' => 'launch-dec']);

    $this->postJson('/nova-api/campaigns', ['name' => 'Again', 'tag' => 'launch-dec'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tag');
});

test('a tag cannot be changed after creation', function () {
    $campaign = Campaign::factory()->create(['tag' => 'launch-dec']);

    $this->putJson("/nova-api/campaigns/{$campaign->getKey()}", ['name' => 'New name', 'tag' => 'other'])->assertOk();

    expect($campaign->refresh()->only(['name', 'tag']))->toBe(['name' => 'New name', 'tag' => 'launch-dec']);
});

test('the built-in delete is off', function () {
    $campaign = Campaign::factory()->create();

    $this->deleteJson('/nova-api/campaigns?resources[]='.$campaign->getKey());

    $this->assertModelExists($campaign);
});

test('a campaign with links is not deleted', function () {
    $campaign = Campaign::factory()->create(['name' => 'Launch <b>Dec</b>']);
    $link     = ShortLink::factory()->for($campaign)->create();

    $this->postJson('/nova-api/campaigns/action?action=delete-campaign', ['resources' => [$campaign->getKey()]])
        ->assertOk()
        ->assertJsonPath('danger', 'Nothing was deleted. Launch &lt;b&gt;Dec&lt;/b&gt; still has 1 short link(s). Delete or keep those links first.');

    $this->assertModelExists($campaign);
    $this->assertModelExists($link);
});

test('an empty campaign is deleted', function () {
    $campaign = Campaign::factory()->create();

    $this->postJson('/nova-api/campaigns/action?action=delete-campaign', ['resources' => [$campaign->getKey()]])
        ->assertOk()
        ->assertJsonMissingPath('danger');

    $this->assertModelMissing($campaign);
});

test('a guest cannot reach it', function () {
    auth('admin')->logout();

    $this->getJson('/nova-api/campaigns')->assertUnauthorized();
});
