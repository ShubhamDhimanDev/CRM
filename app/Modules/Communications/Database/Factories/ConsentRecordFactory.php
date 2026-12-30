<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Consents to marketing emails, for tests. Real rows are written by
 * `Actions\RecordMarketingConsent`.
 *
 * @extends Factory<ConsentRecord>
 */
class ConsentRecordFactory extends Factory
{
    /**
     * @var class-string<ConsentRecord>
     */
    protected $model = ConsentRecord::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'email' => fn (array $attributes): string => (string) Contact::query()->whereKey($attributes['contact_id'])->value('email_normalized'),
            'source' => ConsentSource::Staff,
            'given_at' => now(),
        ];
    }

    public function forSms(): static
    {
        return $this->state(fn (): array => [
            'email' => null,
            'phone' => fn (array $attributes): string => (string) Contact::query()->whereKey($attributes['contact_id'])->value('phone_e164'),
        ]);
    }
}
