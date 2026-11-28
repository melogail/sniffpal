---
name: sniffpal-push-notifications
description: Use when designing, building, changing, reviewing or debugging phone push notifications in SniffPal (FCM, Firebase, APNs, iPhone or Android push, push token, a new notification event, push text, a silent refresh, a notification that never arrives, arrives without sound or opens the wrong screen), in the Laravel app or the Flutter app.
---

# SniffPal push notifications

Push reaches a phone when the app is in the background or closed, and makes an open app refresh at once. The website itself uses Reverb, not push.

Repositories: web `/home/asciisd/sites/sniffpal`, mobile `/home/asciisd/mobile-apps/sniffpal` (Dart package `petconnect`).

## First: is it built?

`grep -rn push_token app database routes` in web, and `ls lib/features/push` in mobile.

- Nothing found: build it from the plan pair, task by task: `docs/superpowers/plans/2026-11-27-fcm-website.md` and `docs/superpowers/plans/2026-11-27-fcm-mobile-app.md`. They hold the signatures, test lists, owner steps (W1–W7, M1–M11) and the device table. If they are missing, ask the owner; do not invent those.
- Found: the code is the truth; this page is the set of rules it must keep.

## Owner decisions

| Decision | Value |
| --- | --- |
| Platforms | Android and iPhone, one server message for both |
| Visible push (banner) | New message (`message`), comment or reply (both `comment`), ticket reply or close (both `ticket`), review (`review`), moderation warning or content removal (both `moderation`) |
| Silent push (refresh only, no banner, no sound) | Like (`like`), the reporter's report result (`ReportResolvedNotification`, `report_resolved`), and any other stored member notification type |
| Never sent | Admin report alerts (`ReportFiledNotification`: its notifiable is an `Admin`, and the listener acts on `User` only), account deactivation (mail only, so it never reaches the `database` channel) |
| Text | Title `config('app.name')`; body is the in-app sentence. No message, comment or review text and no moderator note. What the sentence already names is allowed: the other member's display name and the listing name. A ticket push never names its subject (owner, 2026-11-28) |
| Who receives | Active account, and only phones whose sign-in is still valid. A phone receives exactly as long as it is signed in |
| In-app on/off switch | None; the phone's notification settings control it |
| Server switch | `FCM_ENABLED`, default false |

**When a request makes a silent type visible, adds user-written text to a push, or sends to anyone in "Never sent":** it reverses a row above. Before writing code, name the row, say what changes for users (private text on lock screens; unlike and re-like would buzz again), and get an explicit yes from the owner (Mohamed), not from a teammate on the owner's behalf. Then update this table and the plans in the same change. A deadline changes how fast you ask, not whether you ask.

## Contract (both repos must match these names)

**Server**

| Item | Value |
| --- | --- |
| Flow | `$user->notify()` → database row → `NotificationSent` → `Listeners/SendPushNotification` → `Services/FcmService` → Firebase. No notification class is edited and none has a `toFcm()` |
| Token storage | `personal_access_tokens.push_token` (`string(512)`, nullable, indexed), so every path that deletes a sign-in also stops push |
| Route | `PUT /api/v1/me/push-token` `{"token"}` → 204; `auth:sanctum` (not `verified`); limiter `push-tokens` (10 per minute); rule `required\|string\|max:512` |
| Registering | `Actions/Notifications/RegisterPushToken` nulls the same token on every other row first: a phone belongs to the last account |
| Package | `google/auth` only (signs the server in to Google). The send is one `Http` call to FCM HTTP v1. Do not add a Firebase SDK or notification-channel package |
| Config | `services.fcm.enabled` / `project_id` / `credentials` from `FCM_ENABLED`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS`; key file at `storage/app/private/firebase.json` (git-ignored, never committed) |
| `FcmService::sendToUser` | `(User $user, array $data, ?string $title = null, ?string $body = null, ?string $tag = null): void`. Never throws: a Firebase fault must not break the action that caused it. A failed connection (DNS, reset) is tried once more; an answer from Firebase is never retried |
| Who receives | Decided in `FcmService`'s token query: `isActive()` user; rows with a `push_token` whose `expires_at` is null or future and whose `created_at` is newer than `config('sanctum.expiration')` minutes (today 525600 = one year; when that config is null only `expires_at` applies). This is the same test Sanctum applies to the bearer token, so a phone that can no longer call the API can no longer receive. The daily prune is not the guard |
| Listener | Not queued: it runs inside the queued notification job, right after the row is stored. Acts on channel `database` and a `User` only. Visible types are its `VISIBLE` list (`message`, `comment`, `review`, `ticket`, `moderation`); every other type goes out silent. The push body is built here: the payload's `message_key`, or `<message_key>_push` when `lang/*.json` has that key (tickets use it to drop the subject) |
| Language | `__($key, $replace, $notifiable->preferredLocale())`. Always pass the third argument. `toArray()` keeps keys, never rendered text |
| Data map (strings, nulls omitted) | `type`, `notification_id`, `recipient_id`, `url`, `conversation_id`, `commentable_type`, `commentable_id`, `likeable_type`, `likeable_id`, `reviewable_id`, `ticket_id` |
| Visible message | `notification` title + body; `android.priority` `high`; `android.notification.channel_id` `sniffpal_default`; `apns.payload.aps.sound` `default` (without it an iPhone shows the banner silently) |
| Replace older message | For type `message` only (other types have no tag): `conversation-{id}` in three places: `android.notification.tag`, `apns.payload.aps.thread-id`, `apns.headers.apns-collapse-id` |
| Silent message | `data` only (no `notification`, no `android`), plus `apns.headers` `apns-push-type: background` and `apns-priority: 5`, and `apns.payload.aps.content-available: 1`. Without that block an iPhone never receives it. iOS delivers it at once to an open app and at its own pace to a closed one |
| Dead tokens | Only Firebase's `UNREGISTERED` answer (HTTP 404 with `error.details[].errorCode`) clears that row's `push_token`. Any other failure (a bare 404 from a wrong project, 401, 403, 500) is logged without the token and clears nothing. Nothing is sent while `FCM_PROJECT_ID` is empty |

**Mobile** (`lib/features/push/`)

| Item | Value |
| --- | --- |
| Packages | `firebase_core` ^5.1.0, `firebase_messaging` ^17.0.1. No local-notification package |
| Files | `push_service.dart` (`PushMessage`, `PushService`, `pushServiceProvider`) is the only Firebase code besides `main.dart`; `push_controller.dart` wires it to the app. No Dart code branches on the platform |
| Failure | No config file, init failure, refused permission or any error leaves the service null or silent and the app working and signed in |
| Register | When the account becomes signed in: `token()`, then `PUT /me/push-token`. Again on every token refresh. On an iPhone the first `token()` is often null (Apple's token arrives late); the refresh event registers it |
| Sign out, 401, account deletion | `deleteToken()` on the phone; on the server the sign-in row (and its `push_token`) is deleted by the logout itself. After a sign-out with no network both calls fail, so the app deletes the token again on its next launch with nobody signed in. Known limit: until that launch (or until another account registers from the phone, or the sign-in expires) the old account's banners can still appear. Register and delete run on one future chain so a quick account switch cannot delete the new token |
| Wrong account | Ignore a foreground message or tap whose `recipient_id` differs from the signed-in account |
| Foreground | Refresh badges, notification list and (for messages) inbox. If that chat is open, `poll()` it and show nothing. Otherwise, when the push has a body, show an in-app `SnackBar` with a "View" action. A silent push shows nothing |
| Tap | Route from `AppNotification.target` (never navigate to the raw `url`); mark read. Moderation has no target: open `${AppConfig.webBaseUrl}/guidelines` |
| Cold start | Hold the tap until sign-in has loaded. Open a launch message once only: Android hands the same one over again each time the app is reopened, so its `notification_id` is remembered in preferences (`petconnect.opened_push`) |
| Android | Channel `sniffpal_default` (high) created in `MainActivity`; white `ic_notification`; `POST_NOTIFICATIONS`; Google services Gradle plugin applied only when `android/app/google-services.json` exists |
| iOS | Bundle ID `com.asciisd.sniffpal`; iOS 15.0 minimum (project and `ios/Podfile`); `Runner.entitlements` with `aps-environment`; `UIBackgroundModes` → `remote-notification` in `Info.plist`; `ios/Runner/GoogleService-Info.plist` added to the Runner target in Xcode. `AppDelegate.swift` is not edited |
| Apple side (owner) | Paid Apple Developer membership (a free Apple ID cannot sign the push capability), an APNs authentication key (`.p8`) uploaded in Firebase → Project settings → Cloud Messaging, a Team chosen in Xcode. A Mac is required; the iPhone build has not been verified until someone runs it there |

## Adding or changing an event

1. Write the server test first, through `$user->notify(...)` with `Http::fake`: `message.notification.body` equals `__($key, $replace, $locale)`, `message.data` carries what the app routes on, and the raw request contains no user-written text. Give each test its own `Http::fake`: a default fake in `beforeEach` answers first and hides a test's failure response.
2. A new stored notification type is pushed silent with no code change. To make it visible (owner yes first), add its `type` to `SendPushNotification::VISIBLE`; the body needs no code, because the listener translates the payload's own `message_key` and `message_replace`. If the in-app sentence quotes user-written text, add a `<message_key>_push` sentence without it to both `lang/en.json` and `lang/ar.json`. Steps 3 and 4 apply to silent types too.
3. Add to the listener's data keys every field `AppNotification.target` reads for that type.
4. Add the `message_key` to `lang/en.json` and `lang/ar.json`, and add its case to the mobile app's `notifications_screen.dart` with a string in both ARB files (`lib/l10n/app_en.arb`, `app_ar.arb`).
5. Update `.ai/plans/notifications.md`, the plans and the decisions table.

## A push did not arrive

Check in order; stop at the first failure.

1. Sender and recipient are different accounts. The phone is signed in as an active recipient, and that chat is not open on screen (an open chat shows the message, not a banner). A like never shows a banner.
2. The server runs the push code and migration; the installed app was built with its Firebase config file and its `API_BASE_URL` points at that server.
3. `php artisan config:show services.fcm`: enabled, project id set, key file present at the credentials path. After any env change: `php artisan config:cache`, then restart the worker.
4. A worker is running. Horizon defines supervisors only for `production` and `local`: under any other `APP_ENV` it processes nothing.
5. The recipient has a new `notifications` row. Push is sent in the same job, right after the row is stored.
6. The `personal_access_tokens` row for that phone's sign-in (a user has one row per signed-in device) has a `push_token` and is still valid (the "Who receives" row). If not, check permission and the registration call.
7. The log has a `FCM` warning with Firebase's status and message: `SENDER_ID_MISMATCH` or 403 means the server key and the app are from different Firebase projects; 404 `UNREGISTERED` means a stale token (already cleared, and not logged); a 404 without it means a wrong `FCM_PROJECT_ID`; 401 means a rejected key. A missing key file is not a warning: it is an exception in the log (`file does not exist`).
8. On Android, `adb shell dumpsys package com.asciisd.sniffpal | grep stopped=` must say `false`: a force-stopped app receives nothing until it is opened again. `adb shell dumpsys notification --noredact` lists what the phone is showing, and `adb logcat -b events | grep notification_` shows each arrival and tap.
9. Send a Firebase console test message to that token. If the phone shows it, the fault is on the server. If the phone shows nothing, the fault is on the phone: continue below.

**Android only:** notification permission, the `sniffpal_default` channel not muted, battery restrictions, Do Not Disturb.

**iPhone only:** a real iPhone, not the simulator; permission allowed in Settings → Notifications; the APNs key is uploaded in Firebase for this bundle ID and Team; the build has the Push Notifications capability and `GoogleService-Info.plist` in the Runner target; the `push_token` row exists (an iPhone registers only after Apple issues its token, so open the app once more). Banner but no sound: the `apns` sound is missing from the message. Likes not refreshing an open app: the silent `apns` block is missing. A silent push to a closed iPhone app may be delayed or dropped by iOS; that is expected.

For a phone on the local network: `php artisan serve --host=0.0.0.0 --port=8000`, `php artisan queue:work`, and pass the current LAN IP as `API_BASE_URL` and `WEB_BASE_URL` dart-defines. `sniffpal.test` does not resolve on the phone.

## Before calling it done

Web: affected Pest files, `vendor/bin/pint --format agent <changed files>`, `vendor/bin/phpstan analyse --no-progress`, `graphify update .`; update `docs/api/endpoints.md` and the API-only limiter comment in `RateLimitServiceProvider` when a route or limiter changed. Mobile: `flutter analyze`, `flutter test`, debug APK build, and the device table in Task 6 of the mobile plan. State what was not tried on a real Android phone and on a real iPhone.
