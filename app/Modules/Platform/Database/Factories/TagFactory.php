<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Models\Tag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tags for tests and local seeding. Real tags are written by the tag
 * Actions (`SyncRecordTags`, `RenameTag`, ...), which validate and audit
 * them; a factory row is neither.
 *
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    /**
     * @var class-string<Tag>
     */
    protected $model = Tag::class;

    /**
     * Define the model's default state: an uncoloured tag seeded without a user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' '.fake()->word();

        return [
            'name' => $name,
            'normalized_name' => Tag::normalize($name),
            'colour' => null,
            'created_by' => null,
        ];
    }

    /**
     * A tag with the given name.
     */
    public function named(string $name): static
    {
        return $this->state(fn (): array => ['name' => Tag::tidy($name), 'normalized_name' => Tag::normalize($name)]);
    }

    /**
     * A tag with a `#RRGGBB` colour.
     */
    public function coloured(?string $colour = null): static
    {
        return $this->state(fn (): array => ['colour' => $colour ?? fake()->hexColor()]);
    }

    /**
     * A tag created by the given user, or a new one.
     */
    public function createdBy(?User $user = null): static
    {
        return $this->state(fn (): array => ['created_by' => $user === null ? User::factory() : $user->id]);
    }
}
