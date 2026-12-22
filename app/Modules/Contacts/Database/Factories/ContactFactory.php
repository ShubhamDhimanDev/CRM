<?php

namespace App\Modules\Contacts\Database\Factories;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Contacts for tests and demo data. Real rows are written by Contacts'
 * Actions, which also set the display name and the normalised email and
 * phone; the states here set them the same way for simple values.
 *
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * @var class-string<Contact>
     */
    protected $model = Contact::class;

    /**
     * Define the model's default state: a named contact with an email and an
     * Australian mobile number, owned by nobody.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();
        $email = fake()->unique()->safeEmail();
        $mobile = '4'.fake()->numerify('########');

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'display_name' => "{$firstName} {$lastName}",
            'email' => $email,
            'email_normalized' => mb_strtolower($email),
            'phone' => '0'.$mobile,
            'phone_e164' => '+61'.$mobile,
            'locality' => fake()->city(),
            'postcode' => fake()->numerify('####'),
            'country_code' => 'AU',
            'owner_id' => null,
            'team_id' => null,
        ];
    }

    /**
     * Owned by the user, in the given team (or none).
     */
    public function ownedBy(User $user, ?Team $team = null): static
    {
        return $this->state(fn (): array => [
            'owner_id' => $user->id,
            'team_id' => $team?->id,
        ]);
    }

    /**
     * In the team, with no owner.
     */
    public function inTeam(Team $team): static
    {
        return $this->state(fn (): array => ['team_id' => $team->id]);
    }

    /**
     * Only an email: no name or phone, so the email is the display name.
     */
    public function emailOnly(): static
    {
        return $this->state(fn (array $attributes): array => [
            'first_name' => '',
            'last_name' => null,
            'display_name' => $attributes['email'],
            'phone' => null,
            'phone_e164' => null,
        ]);
    }

    /**
     * Only a phone: no name or email, so the phone is the display name.
     */
    public function phoneOnly(): static
    {
        return $this->state(fn (array $attributes): array => [
            'first_name' => '',
            'last_name' => null,
            'display_name' => $attributes['phone'],
            'email' => null,
            'email_normalized' => null,
        ]);
    }

    /**
     * Merged into the survivor and soft-deleted.
     */
    public function mergedInto(Contact $survivor): static
    {
        return $this->state(fn (): array => [
            'merged_into_id' => $survivor->id,
            'deleted_at' => now(),
        ]);
    }
}
