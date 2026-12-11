<?php

use App\Actions\Users\ResolveRegistrationSource;
use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('registration keeps the language the visitor signed up in', function () {
    $this->withUnencryptedCookie('locale', 'ar')->post(route('register.store'), [
        'name'                  => 'أحمد محمود',
        'email'                 => 'ahmed@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
        'terms'                 => true,
    ]);

    expect(User::where('email', 'ahmed@example.com')->value('locale'))->toBe('ar');
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name'                  => 'Test User',
        'email'                 => 'test@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
        'terms'                 => true,
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));
});

test('registration is refused until the terms are accepted', function () {
    $this->post(route('register.store'), [...registrationForm('no-terms@example.com'), 'terms' => false])
        ->assertSessionHasErrors(['terms' => 'Please agree to the Terms of use and Privacy policy to create an account.']);

    $this->assertGuest();
    expect(User::where('email', 'no-terms@example.com')->exists())->toBeFalse();
});

test('registration saves when the terms were accepted', function () {
    $this->freezeSecond();

    $this->post(route('register.store'), registrationForm('agreed@example.com'));

    expect(User::where('email', 'agreed@example.com')->firstOrFail()->terms_accepted_at)->toEqual(now());
});

/**
 * @return array<string, mixed>
 */
function registrationForm(string $email): array
{
    return [
        'name'                  => 'Test User',
        'email'                 => $email,
        'password'              => 'password',
        'password_confirmation' => 'password',
        'terms'                 => true,
    ];
}

test('registration saves where the visitor came from and forgets the cookie', function () {
    $cookie   = $this->get('/?utm_source=facebook&utm_campaign=launch&utm_content=ad-3')
        ->getCookie(ResolveRegistrationSource::COOKIE);

    $response = $this->withCookie(ResolveRegistrationSource::COOKIE, (string) $cookie->getValue())
        ->post(route('register.store'), registrationForm('from-facebook@example.com'));

    $response->assertCookieExpired(ResolveRegistrationSource::COOKIE);
    expect(User::where('email', 'from-facebook@example.com')->firstOrFail())
        ->utm_source->toBe('facebook')
        ->utm_campaign->toBe('launch')
        ->utm_content->toBe('ad-3')
        ->utm_medium->toBeNull()
        ->referrer_host->toBeNull();
});

test('registration without a remembered source saves none', function () {
    $this->post(route('register.store'), registrationForm('direct@example.com'));

    expect(User::where('email', 'direct@example.com')->firstOrFail()->only([...ResolveRegistrationSource::TAGS, ResolveRegistrationSource::REFERRER]))
        ->each->toBeNull();
});

test('registration succeeds with a damaged source cookie', function (string $cookie) {
    $this->withCookie(ResolveRegistrationSource::COOKIE, $cookie)
        ->post(route('register.store'), registrationForm('damaged@example.com'));

    $this->assertAuthenticated();
    expect(User::where('email', 'damaged@example.com')->firstOrFail()->only([...ResolveRegistrationSource::TAGS, ResolveRegistrationSource::REFERRER]))
        ->each->toBeNull();
})->with([
    'not json'      => ['not json'],
    'not an object' => ['"facebook"'],
    'nested values' => ['{"utm_source":{"a":"b"},"is_active":"0"}'],
]);
