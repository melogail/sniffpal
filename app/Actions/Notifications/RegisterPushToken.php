<?php

namespace App\Actions\Notifications;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Give a phone's Firebase (FCM) token to exactly one sign-in.
 *
 * A phone belongs to the account that registered it last. When A signs out
 * with no network and B signs in on the same phone, A's row still holds the
 * token; clearing it here is what keeps A's notifications off B's screen.
 */
class RegisterPushToken
{
    public function handle(PersonalAccessToken $accessToken, string $token): void
    {
        DB::transaction(function () use ($accessToken, $token): void {
            PersonalAccessToken::query()
                ->where('push_token', $token)
                ->whereKeyNot($accessToken->getKey())
                ->update(['push_token' => null]);

            $accessToken->forceFill(['push_token' => $token])->save();
        });
    }
}
