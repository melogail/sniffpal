# FCM in the Mobile App (Flutter) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A signed-in Android or iPhone user gets a phone notification for SniffPal events, tapping it opens the right screen, and an open app refreshes at once when anything arrives.

**Architecture:** Two files. `push_service.dart` is the only file that imports Firebase. `push_controller.dart` connects it to the app: it registers the phone's token with the server after sign-in, refreshes the existing providers when a message arrives, and routes taps through the existing `AppNotification.target`. Without Firebase configuration the service is `null` and the app behaves as it does today.

**Tech Stack:** Flutter 3.41, Riverpod 2.6, go_router 17, `firebase_core ^5.1.0`, `firebase_messaging ^17.0.1` (dry run 2026-11-27; both need iOS 15.0 or newer, read from their podspecs), Google services Gradle plugin, CocoaPods.

**Spec:** "Decisions" in `/home/asciisd/sites/sniffpal/docs/superpowers/plans/2026-11-27-fcm-website.md`. The server contract is copied below so this plan can be read alone.

**Repository:** `/home/asciisd/mobile-apps/sniffpal` (Dart package name `petconnect`, unchanged). All paths below are relative to it.

---

## Server contract (built by the website plan)

| Item | Value |
| --- | --- |
| Register | `PUT /me/push-token` body `{"token": "<fcm token>"}` → 204. Signed-in, no email verification needed |
| Visible push | `notification.title`, `notification.body` (already translated), Android channel `sniffpal_default`, tag `conversation-{id}` for messages. iPhone: default sound, same tag as thread and collapse id |
| Silent push | data only (likes, report results). iPhone: sent as a background push, so it arrives at once only while the app is open |
| Who receives | Only phones whose sign-in is still valid. After sign-out, a password change elsewhere or the one-year expiry, nothing is sent |
| Data (all strings) | `type`, `notification_id`, `recipient_id`, and when present `url`, `conversation_id`, `commentable_type`, `commentable_id`, `likeable_type`, `likeable_id`, `reviewable_id`, `ticket_id` |

## What you (the owner) must do

| # | Action | Blocks |
| --- | --- | --- |
| M1 | Approve committing the current mobile work (55 changed files, one commit on `main`) | Task 1 |
| M2 | Confirm the Android application ID. Proposed: `com.asciisd.sniffpal`. It is permanent once published, and Firebase is registered against it | Task 2 |
| M3 | In the Firebase project (website step W3): Add app → Android → package name from M2 → download `google-services.json` → save it as `android/app/google-services.json`. Skip the console's "add SDK" steps; this plan does them | Task 6 |
| M4 | Approve the two packages in Tech Stack | Task 3 |
| M5 | Say whether `google-services.json` and `GoogleService-Info.plist` are committed. Recommended: yes, the repository is private and Google documents the file as not secret; otherwise a fresh clone builds without push | Task 3 |
| M6 | Android phone unlocked with USB debugging on | Task 6 |
| M7 | iPhone only: an Apple Developer Program membership (paid; a free Apple ID cannot sign an app that has the push capability) and a Mac with Xcode | Task 6 |
| M8 | Confirm the iOS bundle ID. Proposed: the same `com.asciisd.sniffpal` | Task 2 |
| M9 | developer.apple.com → Certificates, IDs & Profiles → Keys → new key with "Apple Push Notifications service (APNs)" → download the `.p8` once, note its Key ID and your Team ID. Then Firebase console → Project settings → Cloud Messaging → Apple app configuration → upload the APNs authentication key. Never commit the `.p8` | Task 6 |
| M10 | Firebase project → Add app → iOS → bundle ID from M8 → download `GoogleService-Info.plist` → save it as `ios/Runner/GoogleService-Info.plist`. Skip the console's SDK steps | Task 6 |
| M11 | On the Mac: `flutter pub get`, open `ios/Runner.xcworkspace`, select Runner → Signing & Capabilities → choose your Team; confirm "Push Notifications" and "Background Modes → Remote notifications" are listed; drag `GoogleService-Info.plist` into the Runner folder in Xcode with target "Runner" ticked; connect a real iPhone | Task 6 |

Tasks 1–5 are built and tested without M3, M6 and M7–M11. The iPhone build itself is **not verified**: it needs the Mac (M7).

**Where configuration lives:** Firebase's values stay in `android/app/google-services.json` and `ios/Runner/GoogleService-Info.plist`, the files Firebase gives you. Nothing is hard-coded in Dart, and no new `--dart-define` is needed. `API_BASE_URL` and `WEB_BASE_URL` in `lib/core/config/app_config.dart` are unchanged.

## Global Constraints

- Only `lib/features/push/push_service.dart` and `lib/main.dart` import a Firebase package.
- Every visible string goes in both `lib/l10n/app_en.arb` and `lib/l10n/app_ar.arb`.
- Android channel ID is exactly `sniffpal_default` (manifest, `MainActivity`, server).
- iOS minimum version is 15.0. No Dart code branches on the platform: the same `PushService` and `PushController` serve both.
- The app must start, sign in and work when Firebase is missing, fails or permission is refused.
- Polling intervals in `AppConfig` are not changed.
- Run `flutter analyze` and `flutter test` before each commit. Commit only after M1.

## Review Focus

1. Permission refused, or no `google-services.json`: the app starts and signs in normally (Tasks 3, 4).
2. A push addressed to another account (shared phone) is ignored (Task 4).
3. App opened cold from a notification while sign-in is loading: lands on the target, not on login (Task 4).
4. A message for the chat that is open: no banner, the message appears (Task 4).
5. Sign-out while offline: the phone stops receiving (Task 4).
6. iPhone just after install: Apple has not issued its token yet, so `token()` is null at sign-in; the phone must register when the token arrives (Task 4).

## File Structure

| File | Responsibility |
| --- | --- |
| `lib/features/push/push_service.dart` | `PushMessage`, `PushService` (Firebase), `pushServiceProvider` |
| `lib/features/push/push_controller.dart` | Register the token, live refresh, banner, tap routing |
| `lib/features/auth/data/auth_repository.dart` | `registerPushToken()` |
| `lib/app/app.dart`, `lib/main.dart` | Wiring |
| `android/…` | Gradle plugin, permission, channel, icon |
| `ios/…` | Bundle ID, push entitlement, background mode, iOS 15 minimum, Podfile |

---

## Task 1: Baseline commit and branch (needs M1)

- [x] **Step 1:** `flutter analyze && flutter test`. Expected: no issues, all tests pass.
- [x] **Step 2:** `git status --short`; confirm no secret or build output is listed, then commit everything as `fix: realign with web and add splash screen`.
- [x] **Step 3:** `git switch -c push-notifications`.

## Task 2: Final application ID (needs M2, M8)

**Files:** `android/app/build.gradle.kts` (`namespace`, `applicationId`); move `android/app/src/main/kotlin/com/asciisd/petconnect/MainActivity.kt` to `.../com/asciisd/sniffpal/` and update its `package`; `ios/Runner.xcodeproj/project.pbxproj` (every `PRODUCT_BUNDLE_IDENTIFIER`, keeping the `.RunnerTests` suffix).

- [x] **Step 1:** Make the changes. Leave the Dart package name and the `petconnect.*` preference keys alone.
- [x] **Step 2:** `flutter build apk --debug`. Expected: `Built build/app/outputs/flutter-apk/app-debug.apk`.
- [x] **Step 3:** `grep -rn "com.asciisd.petconnect" android ios lib`. Expected: no output.
- [x] **Step 4:** Commit `chore: rename application id to com.asciisd.sniffpal`. The new ID installs beside the old app; uninstall the old one by hand.

## Task 3: Firebase in the app (needs M4, M5)

**Files:** Create `lib/features/push/push_service.dart`, `android/app/src/main/res/drawable/ic_notification.xml` (white vector of the pet face from `SniffPalMark`), `android/app/src/main/res/values/strings.xml` and `values-ar/strings.xml` (`push_channel_name`: "Notifications" / "الإشعارات"), `android/app/src/main/res/values/colors.xml` (`notification_color` `#5A3FE0`). Modify `pubspec.yaml`, `lib/main.dart`, `android/settings.gradle.kts`, `android/app/build.gradle.kts`, `android/app/src/main/AndroidManifest.xml`, `MainActivity.kt`, `test/support/fake_api.dart`, `.gitignore` (only if M5 is "no"). Test: `test/push_test.dart`.

**Interfaces — Produces:**

```dart
class PushMessage {
  const PushMessage({this.body, this.data = const {}});
  final String? body;                    // null for a silent update
  final Map<String, dynamic> data;
  int? get recipientId;                  // data['recipient_id']
  AppNotification get notification;      // id: notification_id, type, url and data taken from `data`
}

class PushService {
  static Future<PushService?> start();   // Firebase.initializeApp(); null when it throws
  Future<String?> token();               // asks permission; null unless authorized, and null on any throw (an iPhone before Apple issues its token)
  Stream<String> get tokenRefreshes;
  Stream<PushMessage> get foreground;    // FirebaseMessaging.onMessage
  Stream<PushMessage> get opened;        // onMessageOpenedApp: tapped while the app is alive
  Future<PushMessage?> initial();        // getInitialMessage(): the tap that started the app
  Future<void> deleteToken();
}

final pushServiceProvider = Provider<PushService?>((ref) => null);   // overridden in main()
```
Test support in `test/support/fake_api.dart`: `class FakePushService implements PushService` (settable `currentToken`; `StreamController`s for the three streams; settable `initialMessage`; counts `deleteToken` calls), and an optional `PushService? push` on `fakeContainer` and `pumpApp` that overrides `pushServiceProvider`.

Fixed Android values:
- `settings.gradle.kts`: `id("com.google.gms.google-services") version "<current>" apply false`. Take the version from firebase.google.com/docs/android/setup on the day (4.4.2 or newer; not checked against today's page).
- `app/build.gradle.kts`: `if (file("google-services.json").exists()) { apply(plugin = "com.google.gms.google-services") }`, so the project still builds before M3.
- Manifest: permission `android.permission.POST_NOTIFICATIONS`; meta-data `com.google.firebase.messaging.default_notification_channel_id` = `sniffpal_default`, `com.google.firebase.messaging.default_notification_icon` = `@drawable/ic_notification`, `com.google.firebase.messaging.default_notification_color` = `@color/notification_color`.
- `MainActivity.onCreate`: create `NotificationChannel("sniffpal_default", getString(R.string.push_channel_name), NotificationManager.IMPORTANCE_HIGH)`. Android shows background notifications itself through this channel, so no local-notification package is needed.

- [x] **Step 1:** `flutter pub add firebase_core:^5.1.0 firebase_messaging:^17.0.1`.
- [x] **Step 2: Write the failing tests.**

```dart
test('a push with string ids points at its screen', () {
  const message = PushMessage(data: {'type': 'message', 'conversation_id': '12', 'recipient_id': '1', 'notification_id': 'n-1'});
  expect(message.recipientId, 1);
  expect(message.notification.id, 'n-1');
  expect(message.notification.target?.route, '/conversations/12');
});

test('a comment push opens the listing from the web url', () {
  const message = PushMessage(data: {
    'type': 'comment', 'commentable_id': '7',
    'url': 'https://sniffpal.test/pets/labrador-k3m9x2qa',
  });
  expect(message.notification.target?.route, '/pets/labrador-k3m9x2qa');
});
```
- [x] **Step 3:** `flutter test test/push_test.dart`. Expected: FAIL to compile.
- [x] **Step 4:** Implement `push_service.dart` and the Android changes. `main()` awaits `PushService.start()` and overrides `pushServiceProvider` with the result. No background handler: Android displays notification messages itself.
- [x] **Step 5:** `flutter analyze && flutter test && flutter build apk --debug`. Expected: clean, all pass, APK built without `google-services.json`.
- [x] **Step 6:** Commit `feat(push): Firebase messaging service`.

## Task 4: Register, refresh live, open from a tap

**Files:** Create `lib/features/push/push_controller.dart`. Modify `lib/app/app.dart`, `lib/features/auth/data/auth_repository.dart`, ARB files (`pushView`: "View" / "عرض"). Test: `test/push_test.dart`.

**Interfaces**
- Consumes: `pushServiceProvider`, `PushMessage`, `currentAccountProvider`, `authControllerProvider`, `routerProvider`, `badgesRefreshProvider`, `notificationsProvider` (`refresh()`), `inboxProvider` (`refresh()`), `threadProvider(id)` (`poll()`), `notificationsRepositoryProvider.markRead(String)`.
- Produces:
  - `Future<void> AuthRepository.registerPushToken(String token)` — `PUT /me/push-token` with `{'token': token}`.
  - `final rootMessengerKey = GlobalKey<ScaffoldMessengerState>();` in `app.dart`, passed to `MaterialApp.router(scaffoldMessengerKey:)`.
  - `final pushControllerProvider = Provider<void>((ref) { ... });` watched once in `SniffPalApp.build`. It does nothing when `pushServiceProvider` is null.

Behaviour of `pushControllerProvider`:
1. **Register.** `ref.listen(currentAccountProvider, ..., fireImmediately: true)`: when the account id becomes non-null, `token()` then `registerPushToken`. Same on every `tokenRefreshes` event while signed in.
2. **Sign out.** When the account id becomes null (logout, account deletion, 401), `deleteToken()`. `AuthController` is not edited. A sign-out with no network cannot delete the token, so `deleteToken()` is called again on every launch where sign-in finishes loading with no account.
3. Steps 1 and 2 run one after the other on a single future chain, so a quick sign-out and sign-in cannot delete the new token. Every error is swallowed; the next sign-in or token refresh retries.
4. **Wrong account.** A message whose `recipientId` differs from the current account id is ignored everywhere below.
5. **Foreground message.** Call `badgesRefreshProvider`; `refresh()` `notificationsProvider` and, for type `message`, `inboxProvider`, each only if `ref.exists`. If `ref.exists(threadProvider(conversationId))`, that chat is open: call its `poll()` and stop. Otherwise, when `body` is not null, show a `SnackBar` through `rootMessengerKey` with the body and a `pushView` action that runs step 6.
6. **Tap** (`opened`, `initial()`, the banner action). `router.push(notification.target.route)` when there is a target; type `moderation` opens `${AppConfig.webBaseUrl}/guidelines` externally, as the notifications screen does; then `markRead(notification.id)` and `badgesRefreshProvider`.
7. **Cold start.** Await `authControllerProvider.future` (ignoring its error) before handling `initial()` once. A launch message whose `notification_id` equals `AppPreferences.openedPushId` is skipped, and the id is stored when one is opened: Android hands the same message over again whenever the task is reopened.
8. Cancel the three stream subscriptions in `ref.onDispose`, registered before any await.

- [x] **Step 1: Write the failing widget tests** with `pumpApp(tester, api: api, token: 'tok', push: push)`, ending each with `unmountApp`.

```dart
testWidgets('registers the phone after sign-in', (tester) async {
  final api = FakeApi({'PUT /me/push-token': (status: 204, body: <String, Object>{})});
  final push = FakePushService()..currentToken = 'fcm-abc';

  final container = await pumpApp(tester, api: api, token: 'tok', push: push);

  expect(api.last('PUT', '/me/push-token')!.data, {'token': 'fcm-abc'});
  await unmountApp(tester, container);
});
```
Also, one test each, named after the expected behaviour:
- a guest, and a refused permission (`currentToken` null): no `PUT`, home screen shown.
- no push service (`push` omitted) and a service whose `token()` throws: the app still signs in.
- a token refresh sends the new token.
- `currentToken` null at sign-in, then a token refresh event (an iPhone whose Apple token arrives late): one `PUT` with the refreshed token.
- sign-out deletes the device token, also when `POST /auth/logout` fails.
- a foreground message for another `recipient_id`: no banner, no refresh request.
- a silent foreground message (`body` null): `/me/badges` is requested again, no banner.
- a foreground message for the open conversation: no banner; for another conversation: one banner with the body, and its action lands on that conversation.
- a tap (`opened`) lands on the conversation and calls the mark-read endpoint for `notification_id`.
- a cold-start tap (`initialMessage`) with a slow `/me`: ends on the conversation screen, never on login.

- [x] **Step 2:** `flutter test test/push_test.dart`. Expected: the new tests FAIL.
- [x] **Step 3:** Implement. If `ApiClient` rejects the empty 204 body, fix that in `ApiClient` rather than in the repository.
- [x] **Step 4:** `flutter analyze && flutter test`. Expected: clean, all pass.
- [x] **Step 5:** Add a "Push notifications" section to `README.md`: where `google-services.json` goes, that the app builds and runs without it, and that push needs a real device.
- [x] **Step 6:** Commit `feat(push): register the phone, refresh live, open screens from notifications`.

## Task 5: iOS project settings

**Files:** Create `ios/Runner/Runner.entitlements`, `ios/Podfile`. Modify `ios/Runner/Info.plist`, `ios/Runner.xcodeproj/project.pbxproj`, `.gitignore` (only if M5 is "no": add `ios/Runner/GoogleService-Info.plist`).

Fixed values:
- `Info.plist`: key `UIBackgroundModes`, array with the one string `remote-notification` (lets silent pushes wake the app).
- `Runner.entitlements`: a plist with `aps-environment` = `development`. Xcode switches it to `production` itself when it signs a store build.
- `project.pbxproj`: add `CODE_SIGN_ENTITLEMENTS = Runner/Runner.entitlements;` to the three Runner build configurations (Debug, Release, Profile; the ones holding `PRODUCT_BUNDLE_IDENTIFIER = com.asciisd.sniffpal;`), and change all three `IPHONEOS_DEPLOYMENT_TARGET = 13.0;` to `15.0`.
- `ios/Podfile`: a copy of `<flutter sdk>/packages/flutter_tools/templates/cocoapods/Podfile-ios` (the file Flutter would generate on the first iOS build) with its platform line set to `platform :ios, '15.0'`.
- `AppDelegate.swift` is not edited: the Firebase plugin hooks itself in, and 17.x supports the scene-based app delegate this project has (its changelog, not run here).
- `GoogleService-Info.plist` is not referenced from the project file here, so the app builds without it and `PushService.start()` returns null. The owner adds it in Xcode (M11).

- [x] **Step 1:** Make the changes.
- [x] **Step 2:** `python3 -c "import plistlib,sys; [plistlib.load(open(f,'rb')) for f in sys.argv[1:]]" ios/Runner/Info.plist ios/Runner/Runner.entitlements`. Expected: no output. `grep -c "CODE_SIGN_ENTITLEMENTS = Runner/Runner.entitlements;" ios/Runner.xcodeproj/project.pbxproj` → `3`; `grep -c "IPHONEOS_DEPLOYMENT_TARGET = 15.0;" ios/Runner.xcodeproj/project.pbxproj` → `3`; `grep -c "IPHONEOS_DEPLOYMENT_TARGET = 13.0;" …` → `0`.
- [x] **Step 3:** `flutter analyze && flutter test && flutter build apk --debug`. Expected: unchanged, all pass.
- [x] **Step 4:** Add to the README "Push notifications" section: the M9–M11 steps, iOS 15 minimum, and that the iPhone build has not been run.
- [x] **Step 5:** Commit `chore(ios): push capability, background mode and iOS 15 minimum`.

## Task 6: On the phones (needs M3, M6, M7–M11 and website Tasks 1–4)

- [ ] **Step 1:** Place `google-services.json` (M3). Website: do Task 5 Step 1 of the website plan, then `php artisan serve --host=0.0.0.0 --port=8000` and `php artisan queue:work`.
- [ ] **Step 2:** `hostname -I` for the LAN IP, then `flutter run -d <device> --dart-define=API_BASE_URL=http://<ip>:8000/api/v1 --dart-define=WEB_BASE_URL=http://<ip>:8000`.
- [ ] **Step 3:** Sign in on the phone, act from the website as a second account, and record each result:

| Check | Expected |
| --- | --- |
| Message, app closed / in background | Phone notification, correct language, no message text |
| Message, app open on another screen | In-app banner; inbox and badge update at once |
| Message while that chat is open | No banner; the message appears at once |
| Two messages in one chat, app closed | One notification, replaced |
| Comment, reply, review, ticket reply, moderation warning | Notification; tap opens listing, profile, ticket, guidelines |
| Like, app open | No banner; notification badge goes up at once |
| Like, app closed | Nothing on the phone |
| Reply from the phone | Website chat updates live (Reverb, already working) |
| Sign out, then send a message | Nothing arrives |
| Change password on the website | Nothing arrives on that phone |
| Arabic account | Arabic text |
| **iPhone** (after M7–M11, `flutter run` from the Mac): first launch | Permission prompt; after allowing, the sign-in row on the server has a `push_token` |
| iPhone: message, app closed / in background | Notification with sound, no message text; tap opens the chat |
| iPhone: two messages in one chat, app closed | One notification, replaced |
| iPhone: message or like, app open | Banner for the message, none for the like; badges update at once |
| iPhone: sign out, then send a message | Nothing arrives |

**Results on the Samsung SM-N975U (Android 12), 2026-11-28, debug build over `adb reverse`, events sent through the API as a second account:**

| Check | Result |
| --- | --- |
| Message, app open on another screen | Pass: banner "John Doe sent you a message" with View; Messages and Alerts badges updated at once |
| Message, app in background | Pass: title SniffPal, the sentence only, channel `sniffpal_default`, tag `conversation-1` |
| Two messages in one chat | Pass: second arrival replaced the first (same notification key) |
| Message, app closed (process ended, also after a swipe from recents) | Pass: Firebase started the app and the notification showed |
| Tap, app in background and from closed | Pass: opened the chat, marked the notification read; never the login screen |
| Message while that chat is open | Pass: appeared in the thread within a second, no banner, no notification |
| Like, app open / in background | Pass: Alerts badge went up at once, no banner / nothing shown |
| Comment, app in background | Pass: notification without the comment text; tap opened the listing |
| Sign out, then send a message | Pass: server holds no phone for the account, nothing arrived |
| Reopen from the launcher after a notification started the app | **Failed, fixed** (`c4cd225`): the old chat reopened; verified fixed on the phone |
| One of ten pushes | **Lost** to a DNS timeout on the development machine; the server now retries a failed connection once |
| Not run | Review, ticket reply, moderation warning, password change on the website, Arabic account, any iPhone row |

- [ ] **Step 4:** If a push does not arrive, follow "A push did not arrive" in `.claude/skills/sniffpal-push-notifications/SKILL.md` in the website repository.
- [ ] **Step 5:** Open the pull request.

---

## Not in this plan

| Item | Note |
| --- | --- |
| Verifying the iPhone build | Everything that can be prepared without a Mac is in Tasks 2 and 5. `pod install`, signing and the iPhone rows of the device table are **not verified** until M7–M11 are done |
| iPhone app-icon badge number | Would need an unread count in every push |
| System notification while the app is open | The in-app banner replaces it; avoids a third package |
| Settings switch for push | The phone's own notification settings control it |
