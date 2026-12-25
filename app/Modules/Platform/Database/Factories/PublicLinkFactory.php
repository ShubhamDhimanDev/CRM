<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Models\PublicLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Public links for tests. Real rows are made when a document is sent.
 *
 * @extends Factory<PublicLink>
 */
class PublicLinkFactory extends Factory
{
    /**
     * @var class-string<PublicLink>
     */
    protected $model = PublicLink::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $token = Str::random(40);

        return [
            'purpose' => 'testing.view',
            'subject_type' => (new User)->getMorphClass(),
            'subject_id' => User::factory(),
            'token_hash' => PublicLink::hashToken($token),
            'token' => $token,
            'view_count' => 0,
        ];
    }

    public function to(Model $subject): static
    {
        return $this->state(fn (): array => ['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['revoked_at' => now()]);
    }
}
