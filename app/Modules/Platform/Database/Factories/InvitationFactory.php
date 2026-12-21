<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Invitations for tests and local seeding. Real invitations are created by
 * `Actions\InviteUser`, which emails the token; here the token is random
 * unless `withToken()` sets a known one.
 *
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * @var class-string<Invitation>
     */
    protected $model = Invitation::class;

    /**
     * Define the model's default state: an open invitation without roles or
     * teams, valid for the full lifetime.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'role_names' => [],
            'team_ids' => [],
            'primary_team_id' => null,
            'token_hash' => Invitation::hashToken(Str::random(Invitation::TOKEN_LENGTH)),
            'invited_by' => User::factory(),
            'expires_at' => now()->addDays(Invitation::LIFETIME_DAYS),
            'accepted_at' => null,
            'accepted_user_id' => null,
            'revoked_at' => null,
        ];
    }

    /**
     * An invitation whose emailed token is the given string.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes): array => [
            'token_hash' => Invitation::hashToken($token),
        ]);
    }

    /**
     * An invitation sent by the given user.
     */
    public function invitedBy(User $inviter): static
    {
        return $this->state(fn (array $attributes): array => [
            'invited_by' => $inviter->id,
        ]);
    }

    /**
     * An invitation that assigns the given role keys.
     *
     * @param  list<string>  $roleNames
     */
    public function withRoles(array $roleNames): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_names' => $roleNames,
        ]);
    }

    /**
     * An invitation that joins the given teams; the first one is the primary team.
     *
     * @param  list<Team>  $teams
     */
    public function withTeams(array $teams): static
    {
        return $this->state(fn (array $attributes): array => [
            'team_ids' => array_map(fn (Team $team): int => $team->id, $teams),
            'primary_team_id' => $teams[0]->id ?? null,
        ]);
    }

    /**
     * An invitation whose link has expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    /**
     * A revoked invitation.
     */
    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'revoked_at' => now(),
        ]);
    }

    /**
     * An invitation that has been accepted by a new user.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'accepted_at' => now(),
            'accepted_user_id' => User::factory(),
        ]);
    }
}
