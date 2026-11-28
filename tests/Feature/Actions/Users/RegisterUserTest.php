<?php

use App\Actions\Users\RegisterUser;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;

it('stores the registration source on the new user', function () {
    $user = app(RegisterUser::class)->handle(
        ['name' => 'Mona', 'email' => 'mona@example.com', 'password' => 'password'],
        ['utm_source' => 'facebook', 'utm_content' => 'ad-3'],
    );

    expect($user->fresh())
        ->utm_source->toBe('facebook')
        ->utm_content->toBe('ad-3')
        ->utm_medium->toBeNull();
});

it('refuses a registration source through mass assignment', function () {
    expect(fn () => User::factory()->create()->update(['utm_source' => 'x']))
        ->toThrow(MassAssignmentException::class);
});
