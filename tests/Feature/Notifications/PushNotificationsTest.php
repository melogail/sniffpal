<?php

use App\Enums\ReportResolution;
use App\Models\Admin;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Message;
use App\Models\Report;
use App\Models\Review;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\ModelCommentedNotification;
use App\Notifications\ModelLikedNotification;
use App\Notifications\ModelReviewedNotification;
use App\Notifications\ModerationNoticeNotification;
use App\Notifications\NewMessageNotification;
use App\Notifications\ReportFiledNotification;
use App\Notifications\ReportResolvedNotification;
use App\Notifications\TicketRepliedNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
 * Every notification goes through $user->notify(), the way the application
 * sends it (the queue is `sync` under test), so these cover the listener and
 * the service together and stop at the request Firebase would receive.
 */

beforeEach(function () {
    config()->set('services.fcm', ['enabled' => true, 'project_id' => 'sniffpal-test', 'credentials' => 'missing.json']);
    Cache::put('fcm.access_token', 'test-token');
    Http::preventStrayRequests();
});

/** See FcmServiceTest: a default fake in beforeEach would mask a test's own failure response. */
function firebaseAcceptsPushes(): void
{
    Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);
}

test('a new message reaches the phone in the reader language without its text', function () {
    firebaseAcceptsPushes();
    $recipient = User::factory()->create(['locale' => 'ar']);
    phoneFor($recipient);
    $message   = Message::factory()->create(['content' => 'secret words']);

    $recipient->notify(new NewMessageNotification($message));

    $stored    = $recipient->notifications()->sole();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['message']['notification']['body'] === __('notifications.new_message', ['name' => $message->sender->name], 'ar')
        && $request['message']['notification']['title'] === config('app.name')
        && $request['message']['android']['notification']['tag'] === "conversation-{$message->conversation_id}"
        && $request['message']['data']['type'] === 'message'
        && $request['message']['data']['conversation_id'] === (string) $message->conversation_id
        && $request['message']['data']['recipient_id'] === (string) $recipient->id
        && $request['message']['data']['notification_id'] === $stored->id
        && ! str_contains($request->body(), 'secret words'));
});

test('a visible push carries the in-app sentence and no user-written text', function (Closure $case) {
    firebaseAcceptsPushes();
    $recipient                       = User::factory()->create();
    phoneFor($recipient);
    [$notification, $body, $private] = $case();

    $recipient->notify($notification);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['message']['notification']['body'] === $body
        && ! array_key_exists('tag', $request['message']['android']['notification'])
        && ! str_contains($request->body(), $private));
})->with([
    'comment'            => [function (): array {
        $comment = Comment::factory()->forPet()->create(['content' => 'private comment words']);

        return [
            new ModelCommentedNotification($comment),
            __('notifications.commented_on_pet', ['name' => $comment->user->name, 'subject' => $comment->commentable->name], 'en'),
            'private comment words',
        ];
    }],
    'review'             => [function (): array {
        $review = Review::factory()->rating(4)->create(['comment' => 'private review words']);

        return [
            new ModelReviewedNotification($review),
            __('notifications.reviewed_you', ['name' => $review->user->name, 'rate' => '4'], 'en'),
            'private review words',
        ];
    }],
    'ticket reply'       => [function (): array {
        $ticket = Ticket::factory()->answered()->create(['subject' => 'private ticket subject']);

        return [
            new TicketRepliedNotification($ticket, $ticket->messages()->latest('id')->first()),
            'Support replied to your ticket',
            'private ticket subject',
        ];
    }],
    'ticket closed'      => [function (): array {
        $ticket = Ticket::factory()->create(['subject' => 'private ticket subject']);

        return [
            new TicketRepliedNotification($ticket, null),
            'Your support ticket was closed',
            'private ticket subject',
        ];
    }],
    'moderation warning' => [function (): array {
        $report = Report::factory()->resolved(ReportResolution::Warned)->create(['moderator_note' => 'private moderator words']);

        return [
            new ModerationNoticeNotification($report),
            __('notifications.moderation_warning', [], 'en'),
            'private moderator words',
        ];
    }],
]);

test('a silent type refreshes the app without showing anything', function (Closure $case) {
    firebaseAcceptsPushes();
    $recipient             = User::factory()->create();
    phoneFor($recipient);
    [$notification, $type] = $case();

    $recipient->notify($notification);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => ! array_key_exists('notification', $request['message'])
        && $request['message']['data']['type'] === $type
        && $request['message']['data']['recipient_id'] === (string) $recipient->id);
})->with([
    'like'          => [fn (): array => [new ModelLikedNotification(Like::factory()->forPet()->create()), 'like']],
    'report result' => [fn (): array => [new ReportResolvedNotification(Report::factory()->resolved()->create()), 'report_resolved']],
]);

test('a like carries what the app needs to open the liked listing', function () {
    firebaseAcceptsPushes();
    $recipient = User::factory()->create();
    phoneFor($recipient);
    $like      = Like::factory()->forPet()->create();

    $recipient->notify(new ModelLikedNotification($like));

    Http::assertSent(fn (Request $request) => $request['message']['data']['likeable_type'] === $like->likeable_type
        && $request['message']['data']['likeable_id'] === (string) $like->likeable_id
        && is_string($request['message']['data']['url']));
});

test('an admin report alert is never pushed', function () {
    firebaseAcceptsPushes();
    $admin = Admin::factory()->create();

    $admin->notify(new ReportFiledNotification(Report::factory()->pending()->create()));

    expect($admin->notifications()->count())->toBe(1);
    Http::assertNothingSent();
});

test('an account deactivation notice is never pushed', function () {
    firebaseAcceptsPushes();
    $recipient = User::factory()->create();
    phoneFor($recipient);

    $recipient->notify(new ModerationNoticeNotification(
        Report::factory()->resolved(ReportResolution::AccountDeactivated)->create(),
    ));

    Http::assertNothingSent();
});

test('a sender without a name is called someone in the reader language', function () {
    firebaseAcceptsPushes();
    $recipient = User::factory()->create(['locale' => 'ar']);
    phoneFor($recipient);
    $message   = Message::factory()->for(User::factory()->create(['name' => '']), 'sender')->create();

    $recipient->notify(new NewMessageNotification($message));

    Http::assertSent(fn (Request $request) => $request['message']['notification']['body']
        === __('notifications.new_message', ['name' => __('notifications.someone', [], 'ar')], 'ar'));
});

test('with FCM switched off the notification is stored and nothing is pushed', function () {
    firebaseAcceptsPushes();
    config()->set('services.fcm.enabled', false);
    $recipient = User::factory()->create();
    phoneFor($recipient);

    $recipient->notify(new NewMessageNotification(Message::factory()->create()));

    expect($recipient->notifications()->count())->toBe(1);
    Http::assertNothingSent();
});

test('a Firebase outage does not lose the stored notification', function () {
    Http::fake(fn () => throw new ConnectionException('Firebase is unreachable'));
    $recipient = User::factory()->create();
    phoneFor($recipient);

    $recipient->notify(new NewMessageNotification(Message::factory()->create()));

    expect($recipient->notifications()->count())->toBe(1);
});

test('a ticket push is in the reader language and still names no subject', function () {
    firebaseAcceptsPushes();
    $recipient = User::factory()->create(['locale' => 'ar']);
    phoneFor($recipient);
    $ticket    = Ticket::factory()->create(['subject' => 'private ticket subject']);

    $recipient->notify(new TicketRepliedNotification($ticket, null));

    Http::assertSent(fn (Request $request) => $request['message']['notification']['body'] === __('notifications.ticket_closed_push', [], 'ar')
        && $request['message']['notification']['body'] !== 'notifications.ticket_closed_push'
        && ! str_contains($request->body(), 'private ticket subject'));
});
