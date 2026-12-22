<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Enums\SavedViewVisibility;
use App\Modules\Platform\Models\SavedView;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Saved views for tests. Real rows are written by `CreateSavedView` and
 * pack seeding.
 *
 * @extends Factory<SavedView>
 */
class SavedViewFactory extends Factory
{
    /**
     * @var class-string<SavedView>
     */
    protected $model = SavedView::class;

    /**
     * Define the model's default state: a new user's personal view of the
     * contacts list with no filters.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'list_key' => 'contacts.contacts',
            'key' => null,
            'name' => ucfirst(fake()->unique()->word()).' view',
            'visibility' => SavedViewVisibility::Personal,
            'owner_id' => User::factory(),
            'filters' => [],
            'columns' => [],
            'sort' => null,
            'position' => 0,
        ];
    }

    public function forList(string $listKey): static
    {
        return $this->state(fn (): array => ['list_key' => $listKey]);
    }

    public function ownedBy(User $user): static
    {
        return $this->state(fn (): array => ['owner_id' => $user->id]);
    }

    public function shared(): static
    {
        return $this->state(fn (): array => ['visibility' => SavedViewVisibility::Shared]);
    }
}
