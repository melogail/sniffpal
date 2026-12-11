<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('gives a locally stored avatar the host the request came in on', function () {
    Storage::fake('public');
    $user   = User::factory()->create();
    $user->addMedia(UploadedFile::fake()->image('avatar.jpg'))->toMediaCollection('users', 'public');
    Sanctum::actingAs($user);

    $avatar = $this->getJson('http://127.0.0.1:8000'.route('api.v1.me.show', absolute: false))
        ->assertOk()
        ->json('avatar');

    expect($avatar)->toStartWith('http://127.0.0.1:8000/storage/media/');
});

it('leaves the absolute URL of a remote disk untouched', function () {
    // Storage::fake() drops the disk's `url`, so the fake is rebuilt with the one S3 would answer with.
    Storage::fake('public');
    Storage::set('public', Storage::createLocalDriver([
        'root' => Storage::disk('public')->path(''),
        'url'  => 'https://bucket.s3.eu-north-1.amazonaws.com',
    ]));
    $user   = User::factory()->create();
    $user->addMedia(UploadedFile::fake()->image('avatar.jpg'))->toMediaCollection('users', 'public');
    Sanctum::actingAs($user);

    $avatar = $this->getJson('http://127.0.0.1:8000'.route('api.v1.me.show', absolute: false))
        ->assertOk()
        ->json('avatar');

    expect($avatar)->toStartWith('https://bucket.s3.eu-north-1.amazonaws.com/media/');
});
