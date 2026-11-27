<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Notifications\RegisterPushToken;
use App\Concerns\ResolvesRequestUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\RegisterPushTokenRequest;
use Illuminate\Http\Response;

/**
 * Register this phone for push notifications.
 *
 * The token is stored on the sign-in that sent it, so the app calls this
 * after every sign-in and whenever Firebase rotates the token.
 */
class PushTokenController extends Controller
{
    use ResolvesRequestUser;

    public function update(
        RegisterPushTokenRequest $request,
        RegisterPushToken $registerPushToken,
    ): Response {
        $registerPushToken->handle(
            $this->actor($request)->currentAccessToken(),
            $request->pushToken(),
        );

        return response()->noContent();
    }
}
