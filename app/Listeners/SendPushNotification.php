<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\FcmService;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

/**
 * Turn every stored in-app notification into a push to the member's phones.
 *
 * It hears the `database` channel only, so whatever lands in the bell also
 * reaches the phone and nothing else does: admins are not `User`s and
 * mail-only notices never pass through here. No notification class knows
 * about push.
 *
 * Not queued: NotificationSent already fires inside the queued notification
 * job, right after the row is stored.
 */
class SendPushNotification
{
    /**
     * Types the phone shows as a notification. Every other type is sent as a
     * silent refresh. Moving a type in here puts its sentence on lock screens.
     */
    private const VISIBLE   = ['message', 'comment', 'review', 'ticket', 'moderation'];

    /**
     * The payload keys the app routes on. Names, excerpts and the moderator
     * note are deliberately absent: no user-written text leaves in a push.
     */
    private const DATA_KEYS = [
        'type', 'url', 'conversation_id', 'commentable_type', 'commentable_id',
        'likeable_type', 'likeable_id', 'reviewable_id', 'ticket_id',
    ];

    public function __construct(private FcmService $fcm) {}

    public function handle(NotificationSent $event): void
    {
        $user         = $event->notifiable;
        $notification = $event->notification;

        if ($event->channel !== 'database'
            || ! $user instanceof User
            || ! config('services.fcm.enabled')
            || ! method_exists($notification, 'toArray')) {
            return;
        }

        /** @var array<string, mixed> $payload */
        $payload      = $notification->toArray($user);
        $type         = (string) ($payload['type'] ?? '');

        $data         = [
            ...array_map(strval(...), array_filter(Arr::only($payload, self::DATA_KEYS), fn (mixed $value): bool => $value !== null)),
            'notification_id' => (string) $notification->id,
            'recipient_id'    => (string) $user->getKey(),
        ];

        if (! in_array($type, self::VISIBLE, true)) {
            $this->fcm->sendToUser($user, $data);

            return;
        }

        $locale       = $user->preferredLocale();
        $replace      = (array) ($payload['message_replace'] ?? []);

        if (($replace['name'] ?? null) === '') {
            $replace['name'] = __('notifications.someone', [], $locale);
        }

        // A "<key>_push" sentence, where the catalogue has one, replaces the
        // in-app sentence on the lock screen (a ticket's omits its subject).
        $key          = (string) $payload['message_key'];
        $key          = Lang::has($key.'_push', $locale, false) ? $key.'_push' : $key;

        $this->fcm->sendToUser(
            $user,
            $data,
            (string) config('app.name'),
            (string) __($key, $replace, $locale),
            $type === 'message' ? 'conversation-'.$payload['conversation_id'] : null,
        );
    }
}
