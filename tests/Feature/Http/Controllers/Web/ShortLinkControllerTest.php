<?php

use App\Actions\Users\ResolveRegistrationSource;
use App\Models\Campaign;
use App\Models\ShortLink;
use App\Models\User;

/**
 * `GET go/{code?}`: forwards a marketing link to a tagged page on this site and
 * counts the tap. Whatever goes wrong, the visitor is still forwarded.
 */
const PHONE_CHROME = 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
const TAGGED_HOME  = '/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch';

beforeEach(function () {
    $this->link = ShortLink::factory()->for(Campaign::factory()->create(['tag' => 'launch-dec']))
        ->create(['code' => 'launch', 'destination' => '/']);
    $this->withHeader('User-Agent', PHONE_CHROME);
});

test('a tap forwards to the tagged page and is counted', function () {
    $this->get('/go/launch')
        ->assertStatus(302)
        ->assertRedirect(TAGGED_HOME)
        ->assertHeader('X-Robots-Tag', 'noindex');

    expect($this->link->fresh()->clicks)->toBe(1);
});

test('the forward is not cached', function () {
    $this->get('/go/launch')->assertHeader('Cache-Control', 'no-store, private');
});

test('the name is not case sensitive', function () {
    $this->get('/go/LAUNCH')->assertRedirect(TAGGED_HOME);

    expect($this->link->fresh()->clicks)->toBe(1);
});

test('what the visitor arrived with is carried', function () {
    $this->get('/go/launch?fbclid=abc&utm_source=evil')
        ->assertRedirect('/?fbclid=abc&utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch');
});

test('an array in the address does not break the forward', function () {
    $this->get('/go/launch?utm_source[]=x&a[]=1')->assertStatus(302);

    expect($this->link->fresh()->clicks)->toBe(1);
});

test('an unknown or mangled name goes home', function (string $path) {
    $this->get($path)->assertRedirect('/');

    expect((int) ShortLink::sum('clicks'))->toBe(0);
})->with(['/go/nope', '/go/launch.', '/go/launch)', '/go', '/go/a/b']);

test('an unknown name still carries the click id', function () {
    $this->get('/go/nope?fbclid=abc&utm_source=x')->assertRedirect('/?fbclid=abc');
});

test('preview robots are forwarded and not counted', function (string $agent) {
    $this->withHeader('User-Agent', $agent)->get('/go/launch')->assertRedirect(TAGGED_HOME);

    expect($this->link->fresh()->clicks)->toBe(0);
})->with([
    'facebook' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'meta'     => 'meta-externalagent/1.1',
    'whatsapp' => 'WhatsApp/2.23.20.0 A',
    'telegram' => 'TelegramBot (like TwitterBot)',
    'google'   => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'curl'     => 'curl/8.5.0',
    'okhttp'   => 'okhttp/4.12.0',
    'go'       => 'Go-http-client/2.0',
    'axios'    => 'axios/1.7.2',
    'java'     => 'Java/17.0.9',
    'empty'    => '',
]);

test('in-app browsers are people', function (string $agent) {
    $this->withHeader('User-Agent', $agent)->get('/go/launch')->assertRedirect(TAGGED_HOME);

    expect($this->link->fresh()->clicks)->toBe(1);
})->with([
    'facebook ios'     => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/21F90 [FBAN/FBIOS;FBAV/489.0;FBBV/600000;FBDV/iPhone14,5;FBMD/iPhone;FBSN/iOS;FBSV/17.5;FBLC/en_US;FBOP/5]',
    'facebook android' => 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/489.0.0.0;]',
    'instagram'        => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/21F90 Instagram 359.0.0.0.0 (iPhone14,5; iOS 17_5)',
]);

test('a HEAD request is forwarded and not counted', function () {
    $this->call('HEAD', '/go/launch')->assertStatus(302);

    expect($this->link->fresh()->clicks)->toBe(0);
});

test('a browser prefetch is forwarded and not counted', function (string $header, string $value, string $agent = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 Safari/537.36') {
    $this->withHeaders([$header => $value, 'User-Agent' => $agent])->get('/go/launch')->assertRedirect(TAGGED_HOME);

    expect($this->link->fresh()->clicks)->toBe(0);
})->with([
    'sec-purpose' => ['Sec-Purpose', 'prefetch;prerender'],
    'purpose'     => ['Purpose', 'prefetch'],
    'x-purpose'   => ['X-Purpose', 'preview', 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/489.0.0.0;]'],
    'x-moz'       => ['X-Moz', 'prefetch'],
]);

test('past the cap a tap is forwarded and not counted', function () {
    foreach (range(1, 11) as $tap) {
        $this->get('/go/launch')->assertStatus(302)->assertRedirect(TAGGED_HOME);
    }

    expect($this->link->fresh()->clicks)->toBe(10);
});

test('a failing count never blocks the forward', function () {
    ShortLink::updating(fn () => throw new RuntimeException('database is down'));

    $this->get('/go/launch')->assertRedirect(TAGGED_HOME);
});

test('a tap does not age the link', function () {
    $this->link->forceFill(['updated_at' => now()->subYear()])->saveQuietly();
    $before = $this->link->fresh()->updated_at;

    $this->get('/go/launch');

    expect($this->link->fresh())->clicks->toBe(1)->updated_at->equalTo($before)->toBeTrue();
});

test('a signed-in member is counted too', function () {
    $this->actingAs(User::factory()->create())->get('/go/launch')->assertRedirect(TAGGED_HOME);

    expect($this->link->fresh()->clicks)->toBe(1);
});

test('a tap followed by a registration saves the link on the new member', function () {
    $location = $this->get('/go/launch')->headers->get('Location');
    $cookie   = $this->get($location)->getCookie(ResolveRegistrationSource::COOKIE);

    $this->withCookie(ResolveRegistrationSource::COOKIE, (string) $cookie->getValue())
        ->post(route('register.store'), [
            'name'                  => 'Test User',
            'email'                 => 'tapped@example.com',
            'password'              => 'password',
            'password_confirmation' => 'password',
            'terms'                 => true,
        ]);

    expect(User::where('email', 'tapped@example.com')->firstOrFail())
        ->utm_source->toBe('facebook')
        ->utm_medium->toBe('page')
        ->utm_campaign->toBe('launch-dec')
        ->utm_content->toBe('launch');
});
