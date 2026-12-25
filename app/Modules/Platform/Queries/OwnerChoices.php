<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;

/**
 * The active users by name, to choose the owner of imported records from.
 */
class OwnerChoices
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function handle(): array
    {
        return array_values(User::query()
            ->whereNull('deactivated_at')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])
            ->all());
    }
}
