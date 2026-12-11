<?php

namespace App\Nova\Filters;

use App\Enums\ShortLinkChannel;

/**
 * Short links by the channel they are posted on.
 */
class ShortLinkChannelFilter extends EnumFilter
{
    public $name = 'Channel';

    protected function column(): string
    {
        return 'channel';
    }

    protected function enum(): string
    {
        return ShortLinkChannel::class;
    }
}
