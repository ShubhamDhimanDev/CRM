<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Support\Str;

/**
 * What the user needs to map the columns of an uploaded file (DES-0007
 * "Importers", #14): its columns, its first rows and a suggested mapping.
 */
class ImportPreview
{
    public const int ROWS = 20;

    public function __construct(private readonly ImportFile $file) {}

    /**
     * @return array{columns: list<string>, rows: list<list<string>>, mapping: array<int, string|null>}
     */
    public function handle(ImportRun $run, Importer $importer): array
    {
        $path = (string) $run->file_path;
        $columns = $this->file->headers($path);
        $count = count($columns);
        $rows = [];

        foreach ($this->file->rows($path)->take(self::ROWS) as $cells) {
            $rows[] = array_slice(array_pad($cells, $count, ''), 0, $count);
        }

        return ['columns' => $columns, 'rows' => $rows, 'mapping' => $this->suggested($columns, $importer, $run->starter)];
    }

    /**
     * For each column the field with the same name, each field once.
     *
     * @param  list<string>  $columns
     * @return array<int, string|null>
     */
    private function suggested(array $columns, Importer $importer, User $user): array
    {
        $fields = $importer->fields($user);
        $mapping = [];

        foreach ($columns as $index => $column) {
            $name = $this->comparable($column);
            $field = $name === '' ? null : array_find(
                $fields,
                fn (ImportField $field): bool => ! in_array($field->key, $mapping, true) && in_array($name, $this->names($field), true),
            );
            $mapping[$index] = $field?->key;
        }

        return $mapping;
    }

    /**
     * @return list<string>
     */
    private function names(ImportField $field): array
    {
        return array_map($this->comparable(...), [$field->label, Str::afterLast($field->key, '.'), ...$field->aliases]);
    }

    private function comparable(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }
}
