<?php

namespace App\Modules\Platform\Models\Builders;

use App\Modules\Platform\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The query builder of the append-only audit log (DES-0003 A8).
 *
 * Every bulk write path that would change or remove existing rows throws,
 * including the query-builder methods the Eloquent builder forwards
 * (`updateOrInsert`, `updateFrom`, `truncate`), so `AuditLog::query()`
 * cannot rewrite history. Inserts (`insert`, `insertOrIgnore`,
 * `insertUsing`) stay available.
 *
 * @extends Builder<AuditLog>
 */
class AuditLogBuilder extends Builder
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values): never
    {
        throw AuditLog::immutable('update');
    }

    /**
     * Blocks the query builder's `updateOrInsert`, which the Eloquent builder would forward.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw AuditLog::immutable('updateOrInsert');
    }

    /**
     * Blocks the query builder's `updateFrom`, which the Eloquent builder would forward.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values): never
    {
        throw AuditLog::immutable('updateFrom');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw AuditLog::immutable('upsert');
    }

    /**
     * @param  array<array-key, mixed>|string|null  $column
     */
    public function touch($column = null): never
    {
        throw AuditLog::immutable('touch');
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw AuditLog::immutable('increment');
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw AuditLog::immutable('decrement');
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw AuditLog::immutable('increment');
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw AuditLog::immutable('decrement');
    }

    public function delete(): never
    {
        throw AuditLog::immutable('delete');
    }

    public function forceDelete(): never
    {
        throw AuditLog::immutable('delete');
    }

    /**
     * Blocks the query builder's `truncate`, which the Eloquent builder would forward.
     *
     * @throws LogicException
     */
    public function truncate(): never
    {
        throw AuditLog::immutable('truncate');
    }
}
