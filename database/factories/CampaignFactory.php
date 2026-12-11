<?php

namespace Database\Factories;

use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    /**
     * @var class-string<Campaign>
     */
    protected $model = Campaign::class;

    /**
     * The tag is a slug plus a random suffix, which satisfies tagRules() and stays unique.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = implode(' ', (array) fake()->unique()->words(2));

        return [
            'name' => Str::title($name),
            'tag'  => Str::slug($name).'-'.Str::lower(Str::random(6)),
        ];
    }
}
