<?php

namespace App\MediaLibrary;

use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/**
 * Makes a media URL absolute against the host the current request came in on.
 *
 * The `public` disk answers with a relative `/storage/...` path. A phone running
 * the mobile app reaches this machine as 127.0.0.1:8000 (adb reverse), 10.0.2.2
 * or a LAN address and cannot resolve APP_URL's `.test` domain, so the host must
 * be the one the client actually used. Outside a request `url()` falls back to
 * APP_URL. A remote disk (S3 in production) already answers with an absolute
 * URL, which `url()` returns untouched.
 */
class RequestHostUrlGenerator extends DefaultUrlGenerator
{
    public function getUrl(): string
    {
        return url(parent::getUrl());
    }
}
