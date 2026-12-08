<?php

namespace App\Enums;

use App\Concerns\HasOptions;
use App\Contracts\HasLabel;

/**
 * Where a marketing short link is posted. Each channel fixes the `utm_source`
 * and `utm_medium` the link forwards with; a `paid` medium marks a paid ad.
 *
 * Cases are only ever added, never renamed or removed: a stored value with no
 * case makes every tap on that channel's links fail, because the cast throws
 * before the forward.
 */
enum ShortLinkChannel: string implements HasLabel
{
    use HasOptions;

    case FacebookPage  = 'facebook_page';
    case FacebookGroup = 'facebook_group';
    case FacebookAd    = 'facebook_ad';
    case Instagram     = 'instagram';
    case InstagramAd   = 'instagram_ad';
    case WhatsApp      = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::FacebookPage  => 'Facebook page',
            self::FacebookGroup => 'Facebook group',
            self::FacebookAd    => 'Facebook paid ad',
            self::Instagram     => 'Instagram (bio, story)',
            self::InstagramAd   => 'Instagram paid ad',
            self::WhatsApp      => 'WhatsApp',
        };
    }

    public function source(): string
    {
        return match ($this) {
            self::FacebookPage, self::FacebookGroup, self::FacebookAd => 'facebook',
            self::Instagram, self::InstagramAd                        => 'instagram',
            self::WhatsApp                                            => 'whatsapp',
        };
    }

    public function medium(): string
    {
        return match ($this) {
            self::FacebookPage                  => 'page',
            self::FacebookGroup                 => 'group',
            self::FacebookAd, self::InstagramAd => 'paid',
            self::Instagram                     => 'profile',
            self::WhatsApp                      => 'broadcast',
        };
    }

    public function isPaid(): bool
    {
        return $this->medium() === 'paid';
    }

    public function typeLabel(): string
    {
        return $this->isPaid() ? 'Paid ad' : 'Regular post';
    }

    /**
     * @return array<int, self>
     */
    public static function paid(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case): bool => $case->isPaid()));
    }
}
