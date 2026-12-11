<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * Audits a model's own changes (DES-0003 "Audit log", A8).
 *
 * Records `<morph-alias>.created`, `.updated`, `.deleted` and `.restored`
 * through `Actions\RecordAudit`, synchronously from the model events, so the
 * entry is written inside the transaction that saves the model. Diffs hold
 * changed attributes only; the primary key and the created, updated and
 * deleted timestamps are left out (the entry has its own time). An update
 * that changes nothing else, such as `touch()` or the save inside
 * `restore()`, records nothing.
 *
 * The model needs a morph alias (DES-0003 A9). It may override
 * `auditLabel()` and add attribute names to redact with `auditRedact()`.
 *
 * @mixin Model
 */
trait RecordsAudit
{
    public static function bootRecordsAudit(): void
    {
        static::created(function (self $model): void {
            $model->recordAuditEvent('created', after: $model->auditValues($model->auditableKeys(array_keys($model->getAttributes()))));
        });

        static::updated(function (self $model): void {
            $keys = $model->auditableKeys(array_keys($model->getChanges()));

            if ($keys === []) {
                return;
            }

            $model->recordAuditEvent(
                'updated',
                before: $model->auditValues($keys, original: true),
                after: $model->auditValues($keys),
            );
        });

        static::deleted(function (self $model): void {
            $isSoftDelete = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting();

            $model->recordAuditEvent(
                'deleted',
                before: $isSoftDelete ? [] : $model->auditValues($model->auditableKeys(array_keys($model->getAttributes()))),
            );
        });

        static::registerModelEvent('restored', function (self $model): void {
            $model->recordAuditEvent('restored');
        });
    }

    /**
     * A readable snapshot of the record for the audit log viewer. Attributes
     * the redaction rule hides are never used.
     */
    public function auditLabel(): ?string
    {
        $redacted = RecordAudit::redactedAttributesOf($this);

        foreach (['name', 'title', 'label', 'email', 'number'] as $attribute) {
            if (in_array($attribute, $redacted, true) || RecordAudit::hasSecretName($attribute)) {
                continue;
            }

            $value = $this->getAttributeFromArray($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Attribute names to redact in addition to hidden attributes, encrypted
     * casts and secret-looking names (DES-0003 "Redaction").
     *
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected function recordAuditEvent(string $verb, array $before = [], array $after = []): void
    {
        app(RecordAudit::class)->handle(new AuditEntry(
            event: $this->getMorphClass().'.'.$verb,
            subject: $this,
            before: $before,
            after: $after,
        ));
    }

    /**
     * The given attribute names without the key and the timestamps.
     *
     * @param  list<array-key>  $keys
     * @return list<string>
     */
    protected function auditableKeys(array $keys): array
    {
        $excluded = array_filter([
            $this->getKeyName(),
            $this->getCreatedAtColumn(),
            $this->getUpdatedAtColumn(),
            method_exists($this, 'getDeletedAtColumn') ? $this->getDeletedAtColumn() : null,
        ]);

        return array_values(array_diff(array_map(strval(...), $keys), $excluded));
    }

    /**
     * Current or original cast values of the given attributes; `RecordAudit`
     * redacts them and turns them into JSON data. Attributes that are always
     * redacted are not read, so encrypted values are never decrypted.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function auditValues(array $keys, bool $original = false): array
    {
        $redacted = RecordAudit::redactedAttributesOf($this);
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = match (true) {
                in_array($key, $redacted, true) => RecordAudit::REDACTED,
                $original => $this->getOriginal($key),
                default => $this->getAttributeValue($key),
            };
        }

        return $values;
    }
}
