<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Models\Team;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Validation rules for a team's name and type (DES-0003 "Teams and users"),
 * used by the team Actions and by the teams admin Form Requests. The tree
 * rules (depth, cycles, archived parents) are checked by the Actions on
 * fresh data.
 */
trait TeamValidationRules
{
    /**
     * Get the validation rules used to validate a team under the given parent.
     *
     * @param  int|null  $parentId  The parent the team sits under; null for a root team
     * @param  int|null  $teamId  The team being changed, so its own name does not count as taken
     * @return array<string, array<int, Closure|ValidationRule|array<mixed>|string>>
     */
    protected function teamRules(?int $parentId, ?int $teamId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->distinctSiblingName($parentId, $teamId)],
            'type' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * A name no other active team under the same parent uses, compared
     * case-insensitively with `lower()` on both sides, so it behaves the same
     * on SQLite and MySQL. A unique index cannot do this: root teams have a
     * null parent.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    protected function distinctSiblingName(?int $parentId, ?int $teamId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($parentId, $teamId): void {
            if (! is_string($value)) {
                return;
            }

            $taken = Team::query()
                ->when(
                    $parentId === null,
                    fn (Builder $teams) => $teams->whereNull('parent_id'),
                    fn (Builder $teams) => $teams->where('parent_id', $parentId),
                )
                ->whereNull('archived_at')
                ->whereRaw('lower(name) = lower(?)', [$value])
                ->when($teamId !== null, fn (Builder $teams) => $teams->whereKeyNot($teamId))
                ->exists();

            if ($taken) {
                $fail(__('Another team under the same parent already uses this name.'));
            }
        };
    }
}
