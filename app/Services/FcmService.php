<?php

namespace App\Services;

use App\Models\User;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * The only code that talks to Firebase Cloud Messaging (FCM HTTP v1).
 *
 * One message shape serves Android and iPhone: Firebase reads the `android`
 * block for one and the `apns` block for the other. With a title the phone
 * shows a notification; without one the push is a silent "refresh now" that
 * only an open app acts on.
 *
 * A push is a courtesy on top of the stored notification, so nothing here may
 * break the action that caused it: every failure is reported and swallowed.
 */
class FcmService
{
    private const SCOPE           = 'https://www.googleapis.com/auth/firebase.messaging';

    private const ANDROID_CHANNEL = 'sniffpal_default';

    /**
     * @param  array<string, string>  $data  what the app routes on; FCM accepts string values only
     * @param  string|null  $title  null sends a silent refresh
     * @param  string|null  $tag  a newer push with the same tag replaces the older one on the phone
     */
    public function sendToUser(User $user, array $data, ?string $title = null, ?string $body = null, ?string $tag = null): void
    {
        try {
            $projectId   = config('services.fcm.project_id');

            // No project id is an unfinished setup, not a reason to ask Firebase.
            if (! config('services.fcm.enabled') || ! $projectId || ! $user->isActive()) {
                return;
            }

            $phones      = $this->signedInPhones($user);

            if ($phones->isEmpty()) {
                return;
            }

            $accessToken = $this->accessToken();
            $url         = 'https://fcm.googleapis.com/v1/projects/'.$projectId.'/messages:send';
            $message     = $this->message($data, $title, $body, $tag);

            foreach ($phones as $phone) {
                $response = Http::withToken($accessToken)
                    ->timeout(5)
                    // One more try when the connection itself fails (DNS, reset). An answer
                    // from Firebase, good or bad, is final.
                    ->retry(2, 200, fn (Throwable $exception): bool => $exception instanceof ConnectionException, throw: false)
                    ->post($url, ['message' => ['token' => $phone->push_token, ...$message]]);

                // UNREGISTERED is Firebase saying the app was uninstalled or the token rotated.
                // Any other failure is ours (key, project, URL, outage) and must not wipe tokens.
                if (in_array('UNREGISTERED', (array) $response->json('error.details.*.errorCode'), true)) {
                    $phone->forceFill(['push_token' => null])->save();
                } elseif ($response->failed()) {
                    Log::warning('FCM rejected a push', [
                        'status' => $response->status(),
                        'error'  => $response->json('error.message'),
                    ]);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The user's sign-ins that registered a phone and that Sanctum would still
     * accept, so a phone receives pushes exactly as long as it is signed in.
     * The daily `sanctum:prune-expired` is housekeeping, not the guard.
     *
     * @return Collection<int, PersonalAccessToken>
     */
    private function signedInPhones(User $user): Collection
    {
        $lifetime = config('sanctum.expiration');

        return $user->tokens()
            ->whereNotNull('push_token')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($lifetime, fn (Builder $query) => $query->where('created_at', '>', now()->subMinutes((int) $lifetime)))
            ->get();
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function message(array $data, ?string $title, ?string $body, ?string $tag): array
    {
        if ($title === null) {
            return [
                'data' => $data,
                // Without this block an iPhone never receives a data-only message.
                'apns' => [
                    'headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'],
                    'payload' => ['aps' => ['content-available' => 1]],
                ],
            ];
        }

        return [
            'data'         => $data,
            'notification' => ['title' => $title, 'body' => $body],
            'android'      => [
                'priority'     => 'high',
                'notification' => ['channel_id' => self::ANDROID_CHANNEL, ...($tag === null ? [] : ['tag' => $tag])],
            ],
            'apns'         => [
                // An iPhone shows the banner silently unless a sound is named.
                'payload' => ['aps' => ['sound' => 'default', ...($tag === null ? [] : ['thread-id' => $tag])]],
                ...($tag === null ? [] : ['headers' => ['apns-collapse-id' => $tag]]),
            ],
        ];
    }

    /**
     * Google's access tokens last an hour; one is shared by every worker.
     */
    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', now()->addMinutes(50), function (): string {
            $path  = (string) config('services.fcm.credentials');

            $token = (new ServiceAccountCredentials(self::SCOPE, str_starts_with($path, '/') ? $path : base_path($path)))
                // Bounded like the send itself: an unanswered sign-in must not pin a queue worker.
                ->fetchAuthToken(HttpHandlerFactory::build(new Client(['timeout' => 5])));

            return (string) $token['access_token'];
        });
    }
}
