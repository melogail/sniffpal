<?php

use App\Actions\Users\ResolveRegistrationSource;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * The decoded `registration_source` cookie a response set, or null when it set none.
 *
 * @return array<string, string>|null
 */
function sourceCookie(TestResponse $response): ?array
{
    $cookie = $response->getCookie(ResolveRegistrationSource::COOKIE);

    return $cookie === null ? null : json_decode((string) $cookie->getValue(), true);
}

it('remembers the tags of a tagged link, trimmed and lower-cased', function () {
    $response = $this->get('/?utm_source=Facebook&utm_medium=%20Paid%20&utm_campaign=Launch-Dec&utm_content=Ad-3');

    $response->assertOk();
    expect(sourceCookie($response))->toBe([
        'utm_source'   => 'facebook',
        'utm_medium'   => 'paid',
        'utm_campaign' => 'launch-dec',
        'utm_content'  => 'ad-3',
    ]);
});

it('keeps the cookie for 30 days', function () {
    $cookie = $this->get('/?utm_source=facebook')->getCookie(ResolveRegistrationSource::COOKIE);

    expect($cookie->getExpiresTime())->toBeBetween(now()->addDays(30)->subMinute()->timestamp, now()->addDays(30)->addMinute()->timestamp);
});

it('replaces an earlier source when a later tagged link is opened', function () {
    $response = $this->withCookie(ResolveRegistrationSource::COOKIE, json_encode(['utm_source' => 'whatsapp']))
        ->get('/?utm_source=facebook');

    expect(sourceCookie($response))->toBe(['utm_source' => 'facebook']);
});

it('records an untagged click id as its network', function (string $query, string $source) {
    expect(sourceCookie($this->get('/?'.$query)))->toBe(['utm_source' => $source, 'utm_medium' => 'untagged']);
})->with([
    'facebook' => ['fbclid=abc', 'facebook'],
    'google'   => ['gclid=abc', 'google'],
]);

it('records the site an untagged link was on', function () {
    $response = $this->withHeader('Referer', 'https://l.facebook.com/l.php?u=x')->get('/');

    expect(sourceCookie($response))->toBe(['referrer_host' => 'facebook.com']);
});

it('adds the referring site to a tagged link', function () {
    $response = $this->withHeader('Referer', 'https://www.instagram.com/p/x')->get('/?utm_source=instagram');

    expect(sourceCookie($response))->toBe(['utm_source' => 'instagram', 'referrer_host' => 'instagram.com']);
});

it('does not let an untagged link replace a source already remembered', function () {
    $response = $this->withCookie(ResolveRegistrationSource::COOKIE, json_encode(['utm_source' => 'facebook']))
        ->withHeader('Referer', 'https://www.google.com/')
        ->get('/');

    $response->assertCookieMissing(ResolveRegistrationSource::COOKIE);
});

it('records nothing for a referrer that is not another site', function (?string $referer) {
    $response = $referer === null ? $this->get('/') : $this->withHeader('Referer', $referer)->get('/');

    $response->assertOk()->assertCookieMissing(ResolveRegistrationSource::COOKIE);
})->with([
    'no referrer'       => [null],
    'the site itself'   => ['https://sniffpal.test/pets'],
    'its own subdomain' => ['https://admin.sniffpal.test/resources/users'],
    'not a url'         => ['not a url'],
]);

it('ignores a tag that is not text', function () {
    $this->get('/?utm_source[]=x')->assertOk()->assertCookieMissing(ResolveRegistrationSource::COOKIE);
});

it('cuts a tag to 255 characters', function () {
    $response = $this->get('/?utm_campaign='.str_repeat('a', 300));

    expect(sourceCookie($response))->toBe(['utm_campaign' => str_repeat('a', 255)]);
});

it('records nothing for a visitor who is already signed in', function () {
    $this->actingAs(User::factory()->create())
        ->get('/?utm_source=facebook')
        ->assertCookieMissing(ResolveRegistrationSource::COOKIE);
});

it('records nothing for a request that is not a page view', function () {
    $this->post(route('login.store').'?utm_source=facebook', ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertCookieMissing(ResolveRegistrationSource::COOKIE);
});

it('lets the tags win when the link also carries a click id', function () {
    $response = $this->get('/?utm_source=facebook&utm_medium=paid&fbclid=abc');

    expect(sourceCookie($response))->toBe(['utm_source' => 'facebook', 'utm_medium' => 'paid']);
});

it('remembers a tagged link to a page that sends a guest to sign in', function () {
    $response = $this->get(route('pets.create', ['utm_source' => 'facebook', 'utm_campaign' => 'list-your-pet']));

    $response->assertRedirect(route('login'));
    expect(sourceCookie($response))->toBe(['utm_source' => 'facebook', 'utm_campaign' => 'list-your-pet']);
});

it('keeps Arabic tags readable instead of escaping them', function () {
    $campaign = str_repeat('حملة ', 12).'ديسمبر';

    $response = $this->get('/?utm_source=facebook&utm_campaign='.urlencode($campaign));

    expect(sourceCookie($response))->toBe(['utm_source' => 'facebook', 'utm_campaign' => $campaign]);
    expect($response->getCookie(ResolveRegistrationSource::COOKIE)->getValue())->toContain('حملة');
});

it('keeps the cookie small however long the tags are', function (string $character) {
    $long     = urlencode(str_repeat($character, 300));

    $response = $this->withHeader('Referer', 'https://'.str_repeat('a', 60).'.example.com/')
        ->get("/?utm_source={$long}&utm_medium={$long}&utm_campaign={$long}&utm_content={$long}&utm_term={$long}");

    $header   = collect($response->headers->all('set-cookie'))
        ->first(fn (string $line): bool => str_starts_with($line, ResolveRegistrationSource::COOKIE.'='));

    expect(strlen($header))->toBeLessThan(2048)
        ->and(sourceCookie($response))->toHaveKeys([...ResolveRegistrationSource::TAGS, ResolveRegistrationSource::REFERRER]);
})->with([
    'ascii'  => ['a'],
    'arabic' => ['ح'],
]);
