<?php

namespace Database\Factories;

use App\Enums\ShortLinkChannel;
use App\Models\ShortLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ShortLink>
 */
class ShortLinkFactory extends Factory
{
    /**
     * @var class-string<ShortLink>
     */
    protected $model = ShortLink::class;

    /**
     * The code is a slug plus a random suffix, which satisfies tagRules() and stays unique.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code'        => Str::slug(implode(' ', (array) fake()->unique()->words(2))).'-'.Str::lower(Str::random(6)),
            'destination' => '/',
            'channel'     => ShortLinkChannel::FacebookPage,
            'campaign_id' => null,
            'note'        => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(['channel' => ShortLinkChannel::FacebookAd]);
    }
}
