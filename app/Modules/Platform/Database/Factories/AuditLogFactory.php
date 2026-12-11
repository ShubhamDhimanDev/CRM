<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Audit log rows for tests and local seeding. Real entries are written by
 * `Actions\RecordAudit` only.
 *
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @var class-string<AuditLog>
     */
    protected $model = AuditLog::class;

    /**
     * Define the model's default state: a system entry from the console.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'occurred_at' => CarbonImmutable::now('UTC'),
            'event' => fake()->randomElement(['platform.setting.updated', 'platform.role.permissions_changed', 'platform.user.invited']),
            'actor_type' => ActorType::System,
            'actor_label' => 'crm:upgrade',
            'source' => AuditSource::Console,
        ];
    }

    /**
     * Made by the given user in a web request.
     */
    public function byUser(User $user): static
    {
        return $this->state(fn (): array => [
            'actor_type' => ActorType::User,
            'actor_id' => $user->id,
            'actor_label' => "{$user->name} <{$user->email}>",
            'source' => AuditSource::Web,
        ]);
    }

    /**
     * About the record with the given morph alias and id.
     */
    public function about(string $subjectType, int $subjectId): static
    {
        return $this->state(fn (): array => [
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => fake()->words(2, true),
        ]);
    }

    /**
     * Recorded at the given moment.
     */
    public function occurredAt(DateTimeInterface $moment): static
    {
        return $this->state(fn (): array => [
            'occurred_at' => CarbonImmutable::instance($moment)->utc(),
        ]);
    }
}
