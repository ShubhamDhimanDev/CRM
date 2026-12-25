<?php

namespace App\Modules\Pipelines\Queries;

use App\Modules\Pipelines\Models\Pipeline;

/**
 * The pipelines people choose from: the active ones in their order.
 */
class ActivePipelines
{
    /**
     * @return list<array{id: int, name: string, isDefault: bool}>
     */
    public function options(): array
    {
        $options = [];

        foreach (Pipeline::query()->whereNull('archived_at')->orderBy('position')->orderBy('id')->get(['id', 'name', 'is_default']) as $pipeline) {
            $options[] = ['id' => $pipeline->id, 'name' => $pipeline->name, 'isDefault' => $pipeline->is_default];
        }

        return $options;
    }
}
