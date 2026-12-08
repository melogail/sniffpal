<?php

use App\Concerns\MarketingValidationRules;
use App\Models\Campaign;
use App\Models\ShortLink;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

test('a campaign link forwards with all four tags', function () {
    $link = ShortLink::factory()->for(Campaign::factory()->create(['tag' => 'launch-dec']))
        ->create(['code' => 'launch', 'destination' => '/']);

    expect($link->target())->toBe('/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch');
});

test('a link with no campaign sends no campaign tag', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets']);

    expect($link->target())->toBe('/pets?utm_source=facebook&utm_medium=page&utm_content=tips-12');
});

test('the destination keeps its own query and fragment, and the link tags replace its utm tags', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets?type=adoption&utm_source=old#list']);

    expect($link->target())->toBe('/pets?type=adoption&utm_source=facebook&utm_medium=page&utm_content=tips-12#list');
});

test('what the visitor arrived with is carried, except utm tags, and the destination wins a clash', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets?type=adoption']);

    expect($link->target(['fbclid' => 'abc', 'type' => 'sale', 'utm_source' => 'evil', 'utm_term' => 'x', 'utm_campaign' => 'y']))
        ->toBe('/pets?fbclid=abc&type=adoption&utm_source=facebook&utm_medium=page&utm_content=tips-12');
});

test('a stored destination that is not an on-site path forwards to the home page', function (string $destination) {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => $destination]);

    expect($link->target())->toBe('/?utm_source=facebook&utm_medium=page&utm_content=tips-12');
})->with(['//evil.example/x', 'https://evil.example', '/\\evil.example', 'pets', '/go/other', '/%67o/x', '/go%2Fother']);

test('addresses shown to the owner are built on the main site, whatever host asked', function () {
    config(['app.url' => 'https://sniffpal.example/']);
    $link = ShortLink::factory()->create(['code' => 'launch', 'destination' => '/']);

    expect($link->shortUrl())->toBe('https://sniffpal.example/go/launch')
        ->and($link->taggedUrl())->toBe('https://sniffpal.example/?utm_source=facebook&utm_medium=page&utm_content=launch');
});

test('the form rules accept what the factories make and refuse the rest', function (string $field, string $value, bool $passes) {
    $rules      = new class
    {
        use MarketingValidationRules;

        public function tag(): array
        {
            return $this->tagRules(Rule::unique('short_links', 'code'));
        }

        public function destination(): array
        {
            return $this->destinationRules();
        }
    };

    $fieldRules = $field === 'tag' ? $rules->tag() : $rules->destination();

    expect(Validator::make([$field => $value], [$field => $fieldRules])->passes())->toBe($passes);
})->with([
    ['tag', 'launch-dec', true], ['tag', 'a1', true],
    ['tag', 'a', false], ['tag', 'Launch', false], ['tag', 'launch dec', false], ['tag', 'حملة', false],
    ['tag', '-launch', false], ['tag', 'launch--dec', false], ['tag', str_repeat('a', 41), false],
    ['destination', '/', true], ['destination', '/pets?type=adoption', true], ['destination', '/pets/123', true],
    ['destination', 'pets', false], ['destination', '//evil.example', false], ['destination', 'https://evil.example', false],
    ['destination', '/\\evil.example', false], ['destination', '/go/other', false], ['destination', '/go', false],
    ['destination', '/'.str_repeat('a', 255), false],
    ['destination', "/pets\n", false], ['destination', '/go%2Fother', false], ['destination', '/%67o/x', false],
]);

test('a duplicate link name or campaign tag fails its unique rule', function () {
    $link     = ShortLink::factory()->create();
    $campaign = Campaign::factory()->create();
    $rules    = new class
    {
        use MarketingValidationRules;

        public function forTag(string $table, string $column): array
        {
            return $this->tagRules(Rule::unique($table, $column));
        }
    };

    expect(Validator::make(['code' => $link->code], ['code' => $rules->forTag('short_links', 'code')])->passes())->toBeFalse()
        ->and(Validator::make(['tag' => $campaign->tag], ['tag' => $rules->forTag('campaigns', 'tag')])->passes())->toBeFalse()
        ->and(Validator::make(['code' => $link->code], ['code' => $rules->forTag('short_links', 'code')])->errors()->first('code'))->toContain('taken');
});
