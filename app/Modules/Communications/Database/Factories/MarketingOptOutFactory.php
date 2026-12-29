<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Customers without follow-up emails, for tests. Real rows are written by
 * `Actions\OptOutOfMarketing`.
 *
 * @extends Factory<MarketingOptOut>
 */
class MarketingOptOutFactory extends Factory
{
    /**
     * @var class-string<MarketingOptOut>
     */
    protected $model = MarketingOptOut::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['contact_id' => Contact::factory()];
    }
}
