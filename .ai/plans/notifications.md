# Notifications

## Purpose
In-app inbox plus real-time toasts for likes, comments, reviews, messages and ticket replies.

## Data
`notifications` table (Laravel database channel). Broadcast over Reverb private channel `App.Models.User.{id}`.

## Backend
- Notification classes (`app/Notifications/`): ModelLikedNotification (db + broadcast), ModelCommentedNotification (db + broadcast), ModelReviewedNotification (db), NewMessageNotification (db + broadcast), ReportFiledNotification (db, to admins), ReportResolvedNotification (db, to reporters), ModerationNoticeNotification (db, mail on deactivation; to the subject), TicketRepliedNotification (db + broadcast + mail for members, mail only for guests), VerifyEmailNotification (mail). All queued, so Horizon on the `redis` connection must run; see architecture review memory for why.
- Actions (`app/Actions/Notifications/`): BuildNotificationInbox, CountUnreadNotifications, MarkNotificationAsRead, MarkAllNotificationsAsRead, DeleteAllNotifications.
- Resource `app/Http/Resources/Notification/`. Controllers `Web/NotificationController`, `Api/V1/NotificationController`, `Api/V1/BadgeController`.

## Routes
Web and API: `GET notifications`, `POST notifications/{notification}/read`, `POST notifications/read-all`, `DELETE notifications`. API: `GET me/badges`.

## Frontend
`components/notifications/NotificationMessage.vue` + `notificationMessage.ts` (maps type → localized text), bell/unread badge in the shell, toasts via `vue-sonner`, `useEchoNotification` from echo-vue.

## Guards
Throttle `inbox-actions` (60/min). Users only see their own rows.

## Tests
`tests/Feature/Notifications/`, `tests/Feature/Http/Controllers/Web/`.

## Open work
- Push to the mobile app is built on the server (2026-11-27): `Listeners\SendPushNotification` hears `NotificationSent` on the `database` channel and sends through `Services\FcmService` (FCM HTTP v1, Android and iPhone). Visible: message, comment, review, ticket, moderation; every other stored type is a silent refresh. Off until `FCM_ENABLED=true`, `FCM_PROJECT_ID` and the key file exist; not yet tried against a real Firebase project or phone. Rules: `.claude/skills/sniffpal-push-notifications/SKILL.md`; plans: `docs/superpowers/plans/2026-11-27-fcm-website.md`, `2026-11-27-fcm-mobile-app.md`.
- The app still polls `me/badges` as a fallback. Mobile real-time channel auth is deferred by decision (2026-11-19).
- No email digest for unread messages.
