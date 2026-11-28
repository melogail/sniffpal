<?php

use App\Models\User;
use App\Services\FcmService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

const FCM_SEND_URL = 'https://fcm.googleapis.com/v1/projects/sniffpal-test/messages:send';

beforeEach(function () {
    config()->set('services.fcm', ['enabled' => true, 'project_id' => 'sniffpal-test', 'credentials' => 'missing.json']);
    // A cached access token means the service never asks Google in tests.
    Cache::put('fcm.access_token', 'test-token');
    Http::preventStrayRequests();
});

/**
 * Not in beforeEach on purpose: Http::fake() stubs answer first-registered
 * first, so a default there would silently win over a test's own failure
 * response and the fault tests would pass against a 200.
 */
function firebaseAccepts(): void
{
    Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);
}

test('sends a visible notification to each phone of the user', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    phoneFor($user, 'fcm-one');
    phoneFor($user, 'fcm-two');

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Mona sent you a message', 'conversation-12');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->url() === FCM_SEND_URL
        && $request->hasHeader('Authorization', 'Bearer test-token')
        && $request['message']['token'] === 'fcm-one'
        && $request['message']['notification'] === ['title' => 'SniffPal', 'body' => 'Mona sent you a message']
        && $request['message']['android'] === ['priority' => 'high', 'notification' => ['channel_id' => 'sniffpal_default', 'tag' => 'conversation-12']]
        && $request['message']['apns'] === ['payload' => ['aps' => ['sound' => 'default', 'thread-id' => 'conversation-12']], 'headers' => ['apns-collapse-id' => 'conversation-12']]
        && $request['message']['data'] === ['type' => 'message']);
    Http::assertSent(fn (Request $request) => $request['message']['token'] === 'fcm-two');
});

test('a visible notification without a tag carries the sound and no grouping', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'review'], 'SniffPal', 'Mona reviewed you');

    Http::assertSent(fn (Request $request) => $request['message']['apns'] === ['payload' => ['aps' => ['sound' => 'default']]]
        && $request['message']['android'] === ['priority' => 'high', 'notification' => ['channel_id' => 'sniffpal_default']]);
});

test('without a title the push is a silent refresh an iPhone can still receive', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'like']);

    Http::assertSent(function (Request $request) {
        $message = $request['message'];

        return $message['data'] === ['type' => 'like']
            && ! array_key_exists('notification', $message)
            && ! array_key_exists('android', $message)
            && $message['apns'] === [
                'headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'],
                'payload' => ['aps' => ['content-available' => 1]],
            ];
    });
});

test('sends nothing when FCM is switched off', function () {
    firebaseAccepts();
    config()->set('services.fcm.enabled', false);
    $user = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('sends nothing to a user with no registered phone', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    $user->createToken('Pixel');

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('sends nothing to a deactivated account', function () {
    firebaseAccepts();
    $user = User::factory()->inactive()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('a phone whose sign-in is older than the sanctum lifetime receives nothing', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    phoneFor($user, 'fcm-expired');
    $this->travel(366)->days();
    phoneFor($user, 'fcm-fresh');

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['message']['token'] === 'fcm-fresh');
});

test('a phone whose sign-in is past its own expiry receives nothing', function () {
    firebaseAccepts();
    $user = User::factory()->create();
    phoneFor($user)->forceFill(['expires_at' => now()->subMinute()])->save();

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('forgets only the device token Firebase no longer knows', function () {
    Http::fake(fn (Request $request) => $request['message']['token'] === 'fcm-one'
        ? Http::response(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
        : Http::response(['name' => 'ok']));
    $user = User::factory()->create();
    $gone = phoneFor($user, 'fcm-one');
    $kept = phoneFor($user, 'fcm-two');

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($gone->refresh()->push_token)->toBeNull()
        ->and($kept->refresh()->push_token)->toBe('fcm-two');
});

test('a server-side fault keeps the device token', function (int $status) {
    Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['message' => 'nope']], $status)]);
    $user  = User::factory()->create();
    $phone = phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($phone->refresh()->push_token)->toBe('fcm-abc');
})->with([
    'rejected key (401)'  => [401],
    'wrong project (403)' => [403],
    'Firebase down (500)' => [500],
]);

test('a connection failure never leaves the service', function () {
    Http::fake(fn () => throw new ConnectionException('Firebase is unreachable'));
    $user  = User::factory()->create();
    $phone = phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($phone->refresh()->push_token)->toBe('fcm-abc');
});

test('a missing key file sends nothing and throws nothing', function () {
    firebaseAccepts();
    Cache::forget('fcm.access_token');
    $user = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('a 404 that is not Firebase reporting a dead token keeps the device token', function () {
    // What a wrong or unknown project in the URL answers: no UNREGISTERED detail.
    Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND', 'message' => 'Project not found.']], 404)]);
    $user  = User::factory()->create();
    $phone = phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($phone->refresh()->push_token)->toBe('fcm-abc');
});

test('sends nothing while the Firebase project id is missing', function () {
    firebaseAccepts();
    config()->set('services.fcm.project_id', null);
    $user = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    Http::assertNothingSent();
});

test('a dropped connection is tried once more before the push is given up', function () {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        return $attempts === 1
            ? throw new ConnectionException('Resolving timed out')
            : Http::response(['name' => 'ok']);
    });
    $user     = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($attempts)->toBe(2);
});

test('an answer from Firebase is never retried', function () {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        return Http::response(['error' => ['message' => 'nope']], 500);
    });
    $user     = User::factory()->create();
    phoneFor($user);

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Hello');

    expect($attempts)->toBe(1);
});
