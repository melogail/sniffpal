<?php

use App\Enums\ShortLinkChannel;

it('gives every channel its label and utm tags', function (ShortLinkChannel $channel, string $label, string $source, string $medium) {
    expect($channel->label())->toBe($label)
        ->and($channel->source())->toBe($source)
        ->and($channel->medium())->toBe($medium);
})->with([
    [ShortLinkChannel::FacebookPage, 'Facebook page', 'facebook', 'page'],
    [ShortLinkChannel::FacebookGroup, 'Facebook group', 'facebook', 'group'],
    [ShortLinkChannel::FacebookAd, 'Facebook paid ad', 'facebook', 'paid'],
    [ShortLinkChannel::Instagram, 'Instagram (bio, story)', 'instagram', 'profile'],
    [ShortLinkChannel::InstagramAd, 'Instagram paid ad', 'instagram', 'paid'],
    [ShortLinkChannel::WhatsApp, 'WhatsApp', 'whatsapp', 'broadcast'],
]);

test('a channel is a paid ad exactly when its medium is paid', function () {
    expect(ShortLinkChannel::paid())->toBe([ShortLinkChannel::FacebookAd, ShortLinkChannel::InstagramAd])
        ->and(ShortLinkChannel::FacebookAd->typeLabel())->toBe('Paid ad')
        ->and(ShortLinkChannel::WhatsApp->typeLabel())->toBe('Regular post');
});
