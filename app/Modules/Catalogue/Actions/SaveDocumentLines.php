<?php

namespace App\Modules\Catalogue\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Stores the lines `PriceDocument` checked and removes the ones left out.
 * Lines that stay keep their id, and unchanged ones are not written. Call it
 * inside the transaction that holds the lock on the quote or invoice.
 */
class SaveDocumentLines
{
    /**
     * @template TLine of Model
     * @template TDocument of Model
     *
     * @param  HasMany<TLine, TDocument>  $relation  The lines of the document
     * @param  list<array{id: int|null, columns: array<string, mixed>}>  $lines
     * @param  array<string, string>  $staleMessages  The error when a line to change is gone, because someone else saved the document meanwhile
     * @return bool Whether anything changed
     *
     * @throws ValidationException
     */
    public function handle(HasMany $relation, array $lines, array $staleMessages): bool
    {
        $existing = $relation->get()->keyBy(fn (Model $line): int => (int) $line->getKey());
        $keptIds = array_values(array_filter(array_column($lines, 'id'), is_int(...)));

        if (count(array_unique($keptIds)) !== count($keptIds) || array_any($keptIds, fn (int $id): bool => ! $existing->has($id))) {
            throw ValidationException::withMessages($staleMessages);
        }

        $changed = false;

        foreach ($lines as $line) {
            $model = $line['id'] === null ? $relation->make() : $existing->get($line['id']);
            $model?->fill($line['columns']);

            if ($model?->isDirty() === true) {
                $model->save();
                $changed = true;
            }
        }

        foreach ($existing->except($keptIds) as $removed) {
            $removed->delete();
            $changed = true;
        }

        return $changed;
    }
}
