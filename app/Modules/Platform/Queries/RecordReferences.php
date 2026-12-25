<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * Names records of any type for a page that only mentions them, such as the
 * automation log. A user who may not view a record sees only its type.
 */
class RecordReferences
{
    public function __construct(
        private readonly RecordTypeRegistry $recordTypes,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * @param  iterable<array{type: string, id: int}>  $references
     * @return array<string, array{type: string, title: string|null, url: string|null}> By `<type>:<id>`; without a title when the record is gone or hidden
     */
    public function handle(User $user, iterable $references): array
    {
        $idsByType = [];

        foreach ($references as $reference) {
            $idsByType[$reference['type']][$reference['id']] = $reference['id'];
        }

        $named = [];

        foreach ($idsByType as $alias => $ids) {
            $type = $this->recordTypes->get($alias);
            $records = $this->records($alias, $ids);

            foreach ($ids as $id) {
                $record = $records[$id] ?? null;
                $isVisible = $record !== null && $type?->title !== null && $user->can('view', $record);

                $named["{$alias}:{$id}"] = [
                    'type' => $type === null ? Str::ucfirst(str_replace('_', ' ', Str::after($alias, '.'))) : __($type->label),
                    'title' => $isVisible ? ($type->title)($record) : null,
                    'url' => $isVisible && $type->url !== null && $this->modules->isEnabled(Str::before($alias, '.')) ? ($type->url)($record) : null,
                ];
            }
        }

        return $named;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int|string, Model>
     */
    private function records(string $alias, array $ids): array
    {
        $class = Relation::getMorphedModel($alias);

        // The type of an extension that was removed has no model any more.
        if ($class === null || ! is_subclass_of($class, Model::class)) {
            return [];
        }

        return $class::query()->whereKey(array_values($ids))->get()->getDictionary();
    }
}
