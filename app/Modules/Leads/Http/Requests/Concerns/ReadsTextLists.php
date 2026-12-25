<?php

namespace App\Modules\Leads\Http\Requests\Concerns;

/**
 * Lists people type or paste into one text box, separated by commas,
 * semicolons or new lines.
 */
trait ReadsTextLists
{
    /**
     * @return list<string>
     */
    protected function textList(string $key): array
    {
        $entries = preg_split('/[,;\r\n]+/', $this->string($key)->toString());

        return array_values(array_filter(array_map(trim(...), $entries === false ? [] : $entries), fn (string $entry): bool => $entry !== ''));
    }
}
