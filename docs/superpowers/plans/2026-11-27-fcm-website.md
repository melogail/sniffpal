# FCM on the Website (Laravel) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Whenever SniffPal stores an in-app notification for a user, the same event is sent through Firebase Cloud Messaging (FCM) to every phone that user is signed in on, as a visible notification or as a silent "refresh now" signal.

**Architecture:** One listener (`SendPushNotification`) hears Laravel's `NotificationSent` event for the `database` channel and decides what to say. One service (`FcmService`) is the only code that talks to Firebase. The phone's FCM token is stored on the Sanctum sign-in row, so every existing sign-out path also stops pushes. No notification class is edited.

**Tech Stack:** Laravel 13.31, Sanctum 4.3, Pest 5, `google/auth` 1.55 (dry run 2026-11-27: installs `google/auth`, `firebase/php-jwt`, `psr/cache`), FCM HTTP v1 through Laravel's `Http` client.

**Spec:** No separate spec file. "Decisions" below is the spec; the mobile half is `docs/superpowers/plans/2026-11-27-fcm-mobile-app.md`. This pair replaces `2026-11-25-mobile-push-notifications.md`.

---

## How it works

```
web or mobile action → existing Action → $user->notify(...)        (unchanged)
   ├─ database row  → in-app list (web + mobile)                   (unchanged)
   ├─ broadcast     → website updates live through Reverb           (unchanged)
   └─ NotificationSent(database) → SendPushNotification → FcmService → Firebase → phone   (new)
```

- **Mobile → website** is already live: the API controllers call the same Actions as the web controllers, so the same Reverb broadcasts fire (read in `.ai/plans/api-v1.md`, not re-run). The website needs no change and does not use FCM.
- **Website → mobile** is the new part. A visible push shows on the phone when the app is closed or in the background. Every push, visible or silent, makes an open app refresh its badges, notification list, inbox and open chat at once instead of waiting for the 30 s poll.

## What changed from the 2026-11-25 plan

| 2026-11-25 | Now | Why |
| --- | --- | --- |
| `laravel-notification-channels/fcm` + `kreait` packages | `google/auth` only | You asked for an FCM service in the project; the HTTP call is one request |
| `SendsPush` trait in 5 notification classes + `ForgetDeadPushToken` listener | `FcmService` + one listener, no notification class touched | Fewer places to read |
| Likes and report results: nothing sent | Sent as silent refresh (no banner, no sound) | "Real-time update" |
| One combined plan | Website plan + mobile plan | Requested |
| Android only | Android and iPhone: every push carries an `apns` block | Requested 2026-11-27 |
| An expired sign-in could receive pushes until pruned (about a day) | A phone receives pushes only while its sign-in is valid | Requested 2026-11-27 |

## What you (the owner) must do

| # | Action | Blocks |
| --- | --- | --- |
| W1 | Approve the new package `google/auth` (official Google library, signs the server into Firebase) | Task 2 |
| W2 | Approve two new standard Laravel folders: `app/Services`, `app/Listeners` | Tasks 2, 3 |
| W3 | Create a Firebase project at console.firebase.google.com (name "SniffPal"; Google Analytics can stay off). Same project as mobile step M3 | Task 5 |
| W4 | Firebase console → Project settings → General → copy **Project ID** into `.env` as `FCM_PROJECT_ID` | Task 5 |
| W5 | Firebase console → Project settings → Service accounts → **Generate new private key**. Save the file as `storage/app/private/firebase.json` on your machine and on the production server (the folder is already git-ignored). Never commit it or paste it anywhere | Task 5 |
| W6 | Firebase console → Project settings → Cloud Messaging: confirm "Firebase Cloud Messaging API (V1)" shows **Enabled** (default for new projects) | Task 5 |
| W7 | Production must run a queue worker (Horizon) | Release |

Tasks 1–4 are built and tested without W3–W7.

## Decisions (spec)

1. Android phones and iPhones. The website keeps Reverb; no browser push. The server sends one message shape that serves both; the Apple account steps are in the mobile plan (M7–M11).
2. **Visible push:** new message, comment, reply, ticket reply or close, review, moderation warning or content removal.
3. **Silent push (data only, no banner):** like, report result. *(new; needs your yes)*
4. **Never sent:** admin report alerts, account-deactivation mail.
5. Visible text: title is the app name (`config('app.name')`), body is the existing in-app sentence in the recipient's `preferredLocale()`. No message text, comment text, review text or moderator note. A ticket push uses its own sentence without the ticket subject (`notifications.ticket_answered_push`, `notifications.ticket_closed_push`; owner, 2026-11-28): the listener prefers `<message_key>_push` when the catalogue has it.
6. A phone belongs to the account that registered it last.
7. FCM is off unless `.env` has `FCM_ENABLED=true`. A Firebase failure never breaks the action that caused it.
8. Mobile polling stays as a fallback.
9. A phone receives pushes exactly as long as it is signed in: only sign-in rows Sanctum would still accept are sent to (`expires_at` null or in the future, and `created_at` newer than `sanctum.expiration` minutes). Sign-out, password change, deactivation and deletion already remove or disable the row.
10. iPhone: a visible push plays the default sound and groups by conversation; a silent push is a background push (`content-available`), which iOS delivers at once to an open app and only when it chooses to a closed one.

## Global Constraints

- Read `.ai/rules/index.md` and every rule file matching a path before editing it.
- Controllers validate, delegate, respond. Logic lives in Actions. Create files with `php artisan make:* --no-interaction`.
- Stored notification payloads (`toArray()`) are not changed. Translate with the explicit third `$locale` argument of `__()`.
- All configuration is read through `config('services.fcm.*')`, fed from `.env`: `FCM_ENABLED`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS`. No `env()` outside `config/`.
- Android channel ID is exactly `sniffpal_default` here and in the mobile app.
- Every mutating route has a named limiter.
- After PHP changes: `vendor/bin/pint --format agent <changed files>`, `vendor/bin/phpstan analyse --no-progress` (0 errors), `graphify update .`.
- Commit only on branch `push-notifications`.

## Review Focus

1. Shared phone: A signs out offline, B signs in on it. A's pushes must not reach it (Task 1).
2. Firebase down, key file missing or FCM off: messaging, commenting and liking behave as before (Tasks 2, 3).
3. No user-written text leaves the server in a push (Task 3).
4. Deactivated account receives nothing (Task 2).
5. A server fault (wrong key, 401, 500) must not wipe stored tokens; only "token no longer exists" does (Task 2).
6. A sign-in older than `sanctum.expiration`, or past its `expires_at`, receives nothing even before the daily prune removes it (Task 2).

## File Structure

| File | Responsibility |
| --- | --- |
| `database/migrations/*_add_push_token_to_personal_access_tokens_table.php` | `push_token` string(512), nullable, indexed |
| `app/Actions/Notifications/RegisterPushToken.php` | Give a device token to exactly one sign-in |
| `app/Http/Requests/Notification/RegisterPushTokenRequest.php` | Validate it |
| `app/Http/Controllers/Api/V1/PushTokenController.php` | `update` |
| `app/Services/FcmService.php` | The only code that talks to Firebase |
| `app/Listeners/SendPushNotification.php` | Turn a stored notification into a push |
| `config/services.php`, `.env`, `.env.example`, `phpunit.xml` | Configuration |

---

## Task 1: Register a push token

**Files:** Create the migration, Action, Request, Controller above. Modify `routes/api.php` (beside `me/badges`, inside `auth:sanctum`, not behind `verified`), `app/Providers/RateLimitServiceProvider.php`. Test: `tests/Feature/Http/Controllers/Api/V1/PushTokenControllerTest.php`.

**Interfaces — Produces:**
- Route `PUT /api/v1/me/push-token`, name `api.v1.me.push-token.update`, limiter `push-tokens` (10 per minute, keyed like the other per-user limiters), body `{"token": string}` (`required|string|max:512`), reply 204.
- `RegisterPushToken::handle(PersonalAccessToken $accessToken, string $token): void` — in one transaction: set `push_token = null` on every other row holding `$token`, then `forceFill` it on `$accessToken`.
- Column `personal_access_tokens.push_token`.

- [x] **Step 1:** In web, `gh pr view 72 --json state`. Branch `push-notifications` from `main` if merged, otherwise from `launch-prerequisites`.
- [x] **Step 2: Write the failing tests.** Use real tokens (`$user->createToken('Pixel')`, `$this->withToken(...)`), not `Sanctum::actingAs`.

```php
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

    expect($old->accessToken->refresh()->push_token)->toBeNull();
});
```
Also: no bearer token → 401; empty and 513-character values → `assertJsonValidationErrors('token')`; after `api.v1.auth.logout` no row holds the push token.

- [x] **Step 3:** `php artisan test --compact --filter=PushTokenControllerTest`. Expected: FAIL, route not defined.
- [x] **Step 4:** Implement to the interfaces. The controller takes the row from the signed-in user's `currentAccessToken()`. Comment in `routes/api.php` that this route has no web twin; update the comment in `RateLimitServiceProvider` that counts the API-only limiters.
- [x] **Step 5:** `php artisan test --compact --filter='PushToken|RateLimit|DatabaseIndexShape|AuthTest'`. Expected: PASS.
- [x] **Step 6:** Commit `feat(api): register a push token per sign-in`.

## Task 2: `FcmService` (needs W1, W2)

**Files:** Create `app/Services/FcmService.php` (`php artisan make:class Services/FcmService`). Modify `composer.json`, `config/services.php`, `.env`, `.env.example`, `phpunit.xml`. Test: `tests/Feature/Services/FcmServiceTest.php`.

**Interfaces**
- Consumes: `personal_access_tokens.push_token`.
- Produces:
  - Config block and env lines:

```php
// config/services.php
'fcm' => [
    'enabled'     => (bool) env('FCM_ENABLED', false),
    'project_id'  => env('FCM_PROJECT_ID'),
    'credentials' => env('FCM_CREDENTIALS', 'storage/app/private/firebase.json'),
],
```
```dotenv
# .env and .env.example
FCM_ENABLED=false
FCM_PROJECT_ID=
FCM_CREDENTIALS=storage/app/private/firebase.json
```
  `phpunit.xml`: `<env name="FCM_ENABLED" value="false"/>`.

  - `FcmService::sendToUser(User $user, array $data, ?string $title = null, ?string $body = null, ?string $tag = null): void`
    - Returns at once when FCM is disabled, the user is not `isActive()`, or the user has no valid sign-in row with a `push_token`. Valid means Sanctum would still accept it: `expires_at` is null or in the future, and, when `config('sanctum.expiration')` is set, `created_at` is newer than that many minutes ago.
    - For each token, `Http::withToken($accessToken)->timeout(5)->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", ['message' => $message])`.
    - `$message` always has `'token'` and `'data' => $data`.
    - Visible (`$title !== null`): also `'notification' => ['title' => $title, 'body' => $body]`, `'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'sniffpal_default']]` and `'apns' => ['payload' => ['aps' => ['sound' => 'default']]]`. When `$tag !== null`, the tag is added three times so a newer message replaces the older one on both platforms: `android.notification.tag`, `apns.payload.aps.thread-id` and `apns.headers.apns-collapse-id`.
    - Silent (`$title === null`): no `notification` and no `android`; `'apns' => ['headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'], 'payload' => ['aps' => ['content-available' => 1]]]`. Without it an iPhone never receives a data-only message.
    - Reply with `error.details[].errorCode` = `UNREGISTERED` (Firebase's 404 for a dead token): set that row's `push_token` to null. Any other failed reply, including a 404 without that code: `Log::warning` with status and `error.message`, never the token. An empty `project_id` counts as disabled. The Google sign-in request has the same 5 s timeout. A failed connection is retried once (`->retry(2, 200, ...)` on `ConnectionException` only); an answer from Firebase never is.
    - The whole method is wrapped in `try { ... } catch (Throwable $e) { report($e); }`. It never throws.
  - Access token: `Cache::remember('fcm.access_token', now()->addMinutes(50), ...)` around `(new ServiceAccountCredentials('https://www.googleapis.com/auth/firebase.messaging', base_path(config('services.fcm.credentials'))))->fetchAuthToken()['access_token']` (`Google\Auth\Credentials\ServiceAccountCredentials`).

- [x] **Step 1:** `composer require google/auth`. Expected: `google/auth` 1.55.x, `firebase/php-jwt`, `psr/cache` added, nothing else.
- [x] **Step 2: Write the failing tests.**

```php
beforeEach(function () {
    config()->set('services.fcm', ['enabled' => true, 'project_id' => 'sniffpal-test', 'credentials' => 'missing.json']);
    Cache::put('fcm.access_token', 'test-token');   // the service never asks Google in tests
    Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);
});

// Defined once, in tests/Pest.php, because Task 3 uses it too.
function phoneFor(User $user, string $token = 'fcm-abc'): PersonalAccessToken
{
    return tap($user->createToken('Pixel')->accessToken, fn (PersonalAccessToken $row) => $row->forceFill(['push_token' => $token])->save());
}

test('sends a visible notification to each phone of the user', function () {
    $user = User::factory()->create();
    phoneFor($user, 'fcm-one');
    phoneFor($user, 'fcm-two');

    app(FcmService::class)->sendToUser($user, ['type' => 'message'], 'SniffPal', 'Mona sent you a message', 'conversation-12');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/sniffpal-test/messages:send'
        && $request->hasHeader('Authorization', 'Bearer test-token')
        && $request['message']['token'] === 'fcm-one'
        && $request['message']['notification'] === ['title' => 'SniffPal', 'body' => 'Mona sent you a message']
        && $request['message']['android'] === ['priority' => 'high', 'notification' => ['channel_id' => 'sniffpal_default', 'tag' => 'conversation-12']]
        && $request['message']['apns'] === ['payload' => ['aps' => ['sound' => 'default', 'thread-id' => 'conversation-12']], 'headers' => ['apns-collapse-id' => 'conversation-12']]
        && $request['message']['data'] === ['type' => 'message']);
});
```
Also, one test each:
- no title → the request has `message.data`, neither `message.notification` nor `message.android`, and `message.apns` equal to the silent block above.
- a visible push without a tag → `message.apns` is exactly `['payload' => ['aps' => ['sound' => 'default']]]` and `android.notification` has no `tag`.
- a sign-in created 366 days ago (`$this->travel(366)->days()` after `phoneFor`) and a sign-in whose `expires_at` is in the past → `Http::assertNothingSent()`; a second, fresh phone of the same user still receives.
- FCM disabled, a user with no phone, a deactivated user → `Http::assertNothingSent()`.
- Firebase answers 404 for `fcm-one` and 200 for `fcm-two` → only the first row's `push_token` is null.
- Firebase answers 401 or 500 → the token stays.
- a connection failure (`Http::fake` throwing `ConnectionException`) → no exception leaves `sendToUser`.
- `Cache::forget('fcm.access_token')` with the missing key file → no exception, nothing sent.

- [x] **Step 3:** `php artisan test --compact --filter=FcmServiceTest`. Expected: FAIL, class not found.
- [x] **Step 4:** Implement to the interfaces.
- [x] **Step 5:** Run the filter again, then Pint and PHPStan on the changed files. Expected: PASS, 0 errors.
- [x] **Step 6:** Commit `feat(notifications): FCM service`.

## Task 3: Push every stored notification

**Files:** Create `app/Listeners/SendPushNotification.php` (`php artisan make:listener SendPushNotification --event='Illuminate\Notifications\Events\NotificationSent'`; auto-discovered, not queued: it already runs inside the queued notification job). Test: `tests/Feature/Notifications/PushNotificationsTest.php`.

**Interfaces**
- Consumes: `FcmService::sendToUser(...)`.
- Produces: `SendPushNotification::handle(NotificationSent $event): void`
  - Does nothing unless `$event->channel === 'database'` and `$event->notifiable instanceof User`.
  - `$payload = $event->notification->toArray($event->notifiable)`.
  - `$data`: these payload keys only, nulls dropped, values cast to string — `type`, `url`, `conversation_id`, `commentable_type`, `commentable_id`, `likeable_type`, `likeable_id`, `reviewable_id`, `ticket_id` — plus `notification_id` (`$event->notification->id`) and `recipient_id`.
  - Visible when `type` is one of `private const VISIBLE = ['message', 'comment', 'review', 'ticket', 'moderation']`: title `config('app.name')`; body `__($payload['message_key'], $replace, $locale)` where `$locale` is the user's `preferredLocale()` and `$replace` is `message_replace` with an empty `name` swapped for `__('notifications.someone', [], $locale)`; tag `conversation-{id}` for `message`, otherwise null.
  - Any other type: title, body and tag null (silent).

- [x] **Step 1: Write the failing tests.** Use `phoneFor()` from `tests/Pest.php` and repeat Task 2's `beforeEach` in this file. Build each notification the way its existing notification test does.

```php
test('a new message reaches the phone in the reader language without its text', function () {
    $recipient = User::factory()->create(['locale' => 'ar']);
    phoneFor($recipient);
    $message = Message::factory()->create(['content' => 'secret words']);

    $recipient->notify(new NewMessageNotification($message));

    $stored = $recipient->notifications()->sole();
    Http::assertSent(fn (Request $request) => $request['message']['notification']['body'] === __('notifications.new_message', ['name' => $message->sender->name], 'ar')
        && $request['message']['notification']['title'] === config('app.name')
        && $request['message']['android']['notification']['tag'] === "conversation-{$message->conversation_id}"
        && $request['message']['data']['conversation_id'] === (string) $message->conversation_id
        && $request['message']['data']['recipient_id'] === (string) $recipient->id
        && $request['message']['data']['notification_id'] === $stored->id
        && ! str_contains($request->body(), 'secret words'));
});
```
Also, one test each:
- dataset over comment, review, ticket reply, moderation warning: one request whose body equals the translated `message_key`, and the request body contains neither the excerpt nor the moderator note.
- like and report result: one request without `message.notification`.
- admin report alert (`ReportFiledNotification`) and the account-deactivation notice: `Http::assertNothingSent()`.
- a sender with an empty name → body uses `notifications.someone`.
- FCM disabled → the database notification is stored and `Http::assertNothingSent()`.
- Firebase connection failure → the database notification is still stored and no exception is thrown.

- [x] **Step 2:** `php artisan test --compact --filter=PushNotificationsTest`. Expected: FAIL.
- [x] **Step 3:** Implement to the interface.
- [x] **Step 4:** `php artisan test --compact --filter='Notification|Comment|Messag|Review|Ticket|Report|Like|TranslationCatalogue'`, then Pint and PHPStan. Expected: PASS, 0 errors.
- [x] **Step 5:** Commit `feat(notifications): push stored notifications to phones`.

## Task 4: Records

- [x] **Step 1:** Update `.ai/plans/notifications.md` (close the push item), `.ai/plans/api-v1.md` and `docs/api/endpoints.md` (the new route).
- [x] **Step 2:** Rewrite the "Contract" server table, the decisions table and the plan paths in `.claude/skills/sniffpal-push-notifications/SKILL.md` to match this plan (`FcmService`, `SendPushNotification`, `services.fcm.*`, silent types). Delete `docs/superpowers/plans/2026-11-25-mobile-push-notifications.md` (**not done**: the session was not permitted to delete it; the owner removes it).
- [x] **Step 3:** `graphify update .`; run the full suite (`php artisan test --compact`).
- [x] **Step 4:** Commit `docs: record FCM push`.

## Task 5: Switch on and release (needs W3–W7 and the mobile plan finished)

- [ ] **Step 1:** Local `.env`: `FCM_ENABLED=true`, `FCM_PROJECT_ID=<W4>`; key file in place (W5); `php artisan migrate`; `php artisan config:clear`.
- [ ] **Step 2:** Run the device table in Task 6 of the mobile plan.
- [ ] **Step 3:** Production, after your approval: deploy, `php artisan migrate --force`, place the key file, set the three env values, `php artisan optimize`, `php artisan horizon:terminate`. Repeat one message check against production. If nothing is processed, check `APP_ENV`: Horizon defines supervisors only for `production` and `local`.
- [ ] **Step 4:** Rollback if needed: `FCM_ENABLED=false`, `php artisan optimize`, restart Horizon. The column and route can stay.
- [ ] **Step 5:** Open the pull request.

---

## Not in this plan

| Item | Note |
| --- | --- |
| Live comment threads on a listing you do not own, message edits, deletes and pins | Mobile keeps polling these (6 s in an open chat). Would need FCM topics; separate plan |
| Browser push on the website | Reverb already covers the open website |
| Keeping a phone signed in past one year | Sanctum sign-ins last one year from sign-in (`sanctum.expiration` = 525600). After that the app asks for the password again and pushes stop until it does. Not changed here |
| iPhone app-icon badge number | Would need an unread count in every push |
