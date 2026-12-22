<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\ChannelRule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Channel rules for tests. Real rows come from the `channel_rules` pack
 * section and the admin page.
 *
 * @extends Factory<ChannelRule>
 */
class ChannelRuleFactory extends Factory
{
    /**
     * @var class-string<ChannelRule>
     */
    protected $model = ChannelRule::class;

    /**
     * Define the model's default state: an active rule matching
     * `utm_medium` values to a paid search channel.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word()).' rule';

        return [
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'position' => 0,
            'conditions' => ['utm_medium' => ['cpc', 'ppc']],
            'channel' => 'paid_search',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
