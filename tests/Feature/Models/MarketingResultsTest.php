<?php

use App\Models\Campaign;
use App\Models\ShortLink;

test('a link counts the members it brought and their listings', function () {
    seedMarketingResults();

    $rows = ShortLink::query()->withResults()->get()->keyBy('code');

    expect([$rows['launch']->registered_count, $rows['launch']->listings_count])->toBe([2, 2])
        ->and([$rows['ad-dog-1']->registered_count, $rows['ad-dog-1']->listings_count])->toBe([1, 1])
        ->and([$rows['tips-12']->registered_count, $rows['tips-12']->listings_count])->toBe([1, 0]);
});

test('a campaign totals its links and every member tagged with it, split by paid', function () {
    seedMarketingResults();

    $campaign = Campaign::query()->withResults()->sole();

    expect($campaign)
        ->links_count->toBe(2)
        ->registered_count->toBe(4)
        ->paid_registered_count->toBe(2)
        ->listings_count->toBe(4)
        ->paid_listings_count->toBe(2)
        ->and((int) $campaign->clicks_total)->toBe(752)
        ->and((int) $campaign->paid_clicks)->toBe(540);
});

test('a campaign with no links reads zero, not null', function () {
    $campaign = Campaign::factory()->create();

    expect((int) Campaign::query()->withResults()->find($campaign->id)->clicks_total)->toBe(0);
});
