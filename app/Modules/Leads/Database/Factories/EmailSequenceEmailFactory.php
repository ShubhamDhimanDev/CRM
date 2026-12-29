<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailSequenceEmail>
 */
class EmailSequenceEmailFactory extends Factory
{
    /**
     * @var class-string<EmailSequenceEmail>
     */
    protected $model = EmailSequenceEmail::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email_sequence_id' => EmailSequence::factory(),
            'position' => 1,
            'wait_value' => 2,
            'wait_unit' => OffsetUnit::Days,
            'subject' => 'Any questions?',
            'body' => 'Hi {{ contact.first_name | "there" }}',
        ];
    }
}
