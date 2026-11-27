<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * Real bearer tokens throughout, not Sanctum::actingAs(): the push token is
 * stored on the sign-in row that made the request, and actingAs() has none.
 */

test('stores the device token on the sign-in that sent it', function () {
    $new = User::factory()->create()->createToken('Pixel');

    $this->withToken($new->plainTextToken)
        ->putJson(route('api.v1.me.push-token.update'), ['token' => 'fcm-abc'])
        ->assertNoContent();

    expect($new->accessToken->refresh()->push_token)->toBe('fcm-abc');
});

test('moves a device token away from the account that held it before', function () {
    $old = User::factory()->create()->createToken('Pixel');
    $old->accessToken->forceFill(['push_token' => 'fcm-abc'])->save();
    $new = User::factory()->create()->createToken('Pixel');

    $this->withToken($new->plainTextToken)
        ->putJson(route('api.v1.me.push-token.update'), ['token' => 'fcm-abc'])
        ->assertNoContent();

    expect($old->accessToken->refresh()->push_token)->toBeNull()
        ->and($new->accessToken->refresh()->push_token)->toBe('fcm-abc');
});

test('requires a token', function () {
    $this->putJson(route('api.v1.me.push-token.update'), ['token' => 'fcm-abc'])->assertUnauthorized();
});

test('rejects a device token that is empty or too long', function (string $token) {
    $signIn = User::factory()->create()->createToken('Pixel');

    $this->withToken($signIn->plainTextToken)
        ->putJson(route('api.v1.me.push-token.update'), ['token' => $token])
        ->assertJsonValidationErrors('token');

    expect($signIn->accessToken->refresh()->push_token)->toBeNull();
})->with([
    'empty'          => [''],
    '513 characters' => [str_repeat('a', 513)],
]);

test('signing out leaves no sign-in holding the device token', function () {
    $signIn = User::factory()->create()->createToken('Pixel');
    $signIn->accessToken->forceFill(['push_token' => 'fcm-abc'])->save();

    $this->withToken($signIn->plainTextToken)->postJson(route('api.v1.auth.logout'))->assertNoContent();

    expect(PersonalAccessToken::query()->where('push_token', 'fcm-abc')->exists())->toBeFalse();
});

test('is limited to ten registrations a minute', function () {
    $signIn = User::factory()->create()->createToken('Pixel');

    foreach (range(1, 10) as $attempt) {
        $this->withToken($signIn->plainTextToken)
            ->putJson(route('api.v1.me.push-token.update'), ['token' => 'fcm-abc'])
            ->assertNoContent();
    }

    $this->withToken($signIn->plainTextToken)
        ->putJson(route('api.v1.me.push-token.update'), ['token' => 'fcm-abc'])
        ->assertTooManyRequests();
});
