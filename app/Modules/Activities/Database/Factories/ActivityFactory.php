<?php

namespace App\Modules\Activities\Database\Factories;

use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Timeline entries for tests. Real rows are written by
 * `RecordTimelineEntry` and the note and call-log Actions.
 *
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * @var class-string<Activity>
     */
    protected $model = Activity::class;

    /**
     * Define the model's default state: a note on a new contact's
     * timeline.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'activities.note',
            'subject_type' => Contact::ALIAS,
            'subject_id' => Contact::factory(),
            'context_type' => Contact::ALIAS,
            'context_id' => fn (array $attributes): mixed => $attributes['subject_id'],
            'contact_id' => fn (array $attributes): mixed => $attributes['subject_id'],
            'actor_id' => null,
            'occurred_at' => now(),
            'summary' => fake()->sentence(),
            'body' => fake()->paragraph(),
            'properties' => null,
            'counts_as_contact' => false,
        ];
    }

    /**
     * On the record's timeline (usually a deal) and its contact's: the
     * record itself when it is a contact, else its `contact_id`.
     */
    public function on(Model $record): static
    {
        return $this->state(fn (): array => [
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'context_type' => $record->getMorphClass(),
            'context_id' => $record->getKey(),
            'contact_id' => $record instanceof Contact ? $record->id : $record->getAttribute('contact_id'),
        ]);
    }

    /**
     * A logged call, which counts as contact (#26).
     */
    public function call(): static
    {
        return $this->state(fn (): array => [
            'type' => 'activities.call',
            'properties' => ['direction' => 'outbound', 'outcome' => 'answered', 'duration_seconds' => 120],
            'counts_as_contact' => true,
        ]);
    }
}
