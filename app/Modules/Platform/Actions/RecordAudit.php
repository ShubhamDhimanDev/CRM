<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\ContextKey;
use App\Modules\Platform\Models\AuditLog;
use ArrayObject;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use JsonSerializable;
use LogicException;
use Stringable;
use Traversable;
use UnitEnum;

/**
 * Writes one append-only audit log entry (DES-0003 "Audit log", A8).
 *
 * Runs synchronously on the caller's connection, so the entry is part of the
 * caller's transaction: it commits and rolls back with the change it records.
 *
 * The one redaction rule (DES-0003 "Redaction") is applied here to every
 * diff and context, whoever writes the entry. Values are first turned into
 * plain JSON data (models, collections, array objects, enums, dates and any
 * `Arrayable`/`JsonSerializable`), so the rule reaches every nested key. A
 * redacted value is stored as the string `[redacted]`, so the viewer still
 * shows that the key changed.
 */
class RecordAudit
{
    /**
     * Stored in place of a secret value.
     */
    public const string REDACTED = '[redacted]';

    /**
     * Longer strings are cut to this many characters and end with `…`.
     */
    public const int MAX_VALUE_LENGTH = 1000;

    /**
     * Attribute names containing one of these words are redacted. Case,
     * underscores, dashes and spaces do not count: `x-api-key` and `apiKey`
     * both hold `apikey`.
     *
     * @var list<string>
     */
    public const array SECRET_NAME_WORDS = ['password', 'passphrase', 'secret', 'token', 'apikey', 'accesskey', 'privatekey', 'authorization', 'credentials'];

    /**
     * The width of the `event` and `subject_type` columns.
     */
    private const int MAX_KEY_LENGTH = 100;

    private const int MAX_LABEL_LENGTH = 255;

    /**
     * @throws LogicException when the event or the subject cannot be stored as given
     */
    public function handle(AuditEntry $entry): AuditLog
    {
        $auditLog = $this->logFor($entry, $this->resolveActor($entry));
        $auditLog->save();

        return $auditLog;
    }

    /**
     * Writes the entries of one bulk change with one insert, for changes that
     * do not save each model. They have one actor: that of the first entry.
     *
     * @param  list<AuditEntry>  $entries
     *
     * @throws LogicException when an event or a subject cannot be stored as given
     */
    public function many(array $entries): void
    {
        if ($entries === []) {
            return;
        }

        $actor = $this->resolveActor($entries[0]);

        AuditLog::query()->insert(array_map(fn (AuditEntry $entry): array => $this->logFor($entry, $actor)->getAttributes(), $entries));
    }

    /**
     * @param  array{ActorType, int|null, string|null}  $actor
     */
    private function logFor(AuditEntry $entry, array $actor): AuditLog
    {
        $this->assertFits('Audit event', $entry->event);

        $subject = $entry->subject;
        $subjectType = $subject === null ? null : $this->morphAliasOf($subject);

        [$actorType, $actorId, $actorLabel] = $actor;

        $subjectRedactions = $subject === null ? [] : self::redactedAttributesOf($subject);

        $before = $this->sanitise($entry->before, $subjectRedactions);
        $after = $this->sanitise($entry->after, $subjectRedactions);
        $context = $this->sanitise($entry->context);

        $auditLog = new AuditLog([
            'event' => $entry->event,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_label' => $this->limit($actorLabel, self::MAX_LABEL_LENGTH),
            'subject_type' => $subjectType,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $this->limit($entry->subjectLabel ?? $this->subjectLabelOf($subject), self::MAX_LABEL_LENGTH),
            'diff' => $before === [] && $after === [] ? null : ['before' => $before, 'after' => $after],
            'context' => $context === [] ? null : $context,
            'source' => $this->resolveSource($entry),
            'request_id' => $this->contextString(ContextKey::RequestId),
            'ip_address' => $this->limit($this->contextString(ContextKey::IpAddress), 45),
            'user_agent' => $this->limit($this->contextString(ContextKey::UserAgent), self::MAX_LABEL_LENGTH),
        ]);

        $auditLog->occurred_at = CarbonImmutable::now('UTC');

        return $auditLog;
    }

    /**
     * The attributes of a model that are always redacted: hidden attributes,
     * encrypted casts and the names the model adds through `auditRedact()`.
     *
     * @return list<string>
     */
    public static function redactedAttributesOf(Model $model): array
    {
        $encrypted = [];

        foreach ($model->getCasts() as $attribute => $cast) {
            if (Str::startsWith($cast, 'encrypted') || Str::contains($cast, '\\AsEncrypted')) {
                $encrypted[] = $attribute;
            }
        }

        $extra = method_exists($model, 'auditRedact') ? $model->auditRedact() : [];

        return array_values(array_unique([
            ...array_map(strval(...), $model->getHidden()),
            ...$encrypted,
            ...(is_array($extra) ? array_map(strval(...), $extra) : []),
        ]));
    }

    /**
     * Whether the redaction rule hides a value stored under this name.
     */
    public static function hasSecretName(string $key): bool
    {
        return Str::contains(str_replace(['_', '-', ' '], '', Str::lower($key)), self::SECRET_NAME_WORDS);
    }

    /**
     * The actor: the entry's own actor when given, else the signed-in user,
     * else the user who started the work (request Context, inherited by
     * queued jobs), else the provider whose webhook is being handled, else the
     * system labelled with the command or job name.
     *
     * @return array{ActorType, int|null, string|null}
     *
     * @throws LogicException when the entry names a user that does not exist
     */
    private function resolveActor(AuditEntry $entry): array
    {
        if ($entry->actorType !== null && $entry->actorType !== ActorType::User) {
            return [$entry->actorType, null, $entry->actorLabel];
        }

        $namesUser = $entry->actorType === ActorType::User || $entry->actorId !== null;

        $user = $entry->actorId !== null
            ? User::query()->find($entry->actorId)
            : $this->currentUser();

        if ($user instanceof User) {
            return [ActorType::User, $user->id, $entry->actorLabel ?? "{$user->name} <{$user->email}>"];
        }

        if ($namesUser) {
            throw new LogicException("Audit event [{$entry->event}] names a user actor, but no such user exists.");
        }

        $actorType = $this->resolveSource($entry) === AuditSource::Webhook ? ActorType::Integration : ActorType::System;

        return [$actorType, null, $entry->actorLabel ?? $this->contextString(ContextKey::Origin)];
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        if ($user instanceof User) {
            return $user;
        }

        $actorId = Context::getHidden(ContextKey::ActorId->value);

        return is_int($actorId) ? User::query()->find($actorId) : null;
    }

    private function resolveSource(AuditEntry $entry): AuditSource
    {
        if ($entry->source !== null) {
            return $entry->source;
        }

        $source = AuditSource::tryFrom($this->contextString(ContextKey::AuditSource) ?? '');

        return $source ?? (app()->runningInConsole() ? AuditSource::Console : AuditSource::Web);
    }

    /**
     * The subject's morph alias; audited models must have one (DES-0003 A9).
     *
     * @throws LogicException
     */
    private function morphAliasOf(Model $subject): string
    {
        try {
            $alias = $subject->getMorphClass();
        } catch (ClassMorphViolationException) {
            $alias = $subject::class;
        }

        if ($alias === $subject::class) {
            throw new LogicException(
                'Audited model ['.$subject::class.'] has no morph alias; register `<module-key>.<model>` in the module provider (DES-0003 A9).'
            );
        }

        $this->assertFits('Morph alias', $alias);

        return $alias;
    }

    /**
     * @throws LogicException when the value is longer than its column
     */
    private function assertFits(string $what, string $value): void
    {
        if (mb_strlen($value) > self::MAX_KEY_LENGTH) {
            throw new LogicException("{$what} [{$value}] is longer than ".self::MAX_KEY_LENGTH.' characters and cannot be audited.');
        }
    }

    private function subjectLabelOf(?Model $subject): ?string
    {
        if ($subject === null || ! method_exists($subject, 'auditLabel')) {
            return null;
        }

        $label = $subject->auditLabel();

        return is_string($label) ? $label : null;
    }

    /**
     * Turns a diff side or a context into plain JSON data and applies the
     * redaction rule to every key, at every depth.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $redactedKeys  Top-level keys that are always redacted
     * @return array<array-key, mixed>
     */
    private function sanitise(array $values, array $redactedKeys = []): array
    {
        $sanitised = [];

        foreach ($values as $key => $value) {
            $sanitised[$key] = is_string($key) && (in_array($key, $redactedKeys, true) || self::hasSecretName($key))
                ? self::REDACTED
                : $this->sanitiseValue($value);
        }

        return $sanitised;
    }

    private function sanitiseValue(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_bool($value), is_int($value), is_float($value) => $value,
            is_string($value) => mb_strlen($value) > self::MAX_VALUE_LENGTH ? mb_substr($value, 0, self::MAX_VALUE_LENGTH).'…' : $value,
            is_array($value) => $this->sanitise($value),
            $value instanceof Model => $this->sanitiseModel($value),
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value)->toJSON(),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            // Lists of models are walked item by item: their own toArray() would
            // call Model::toArray(), which decrypts encrypted casts and ignores
            // auditRedact(). Any other custom Arrayable that wraps models is the
            // caller's responsibility.
            $value instanceof Enumerable => $this->sanitise($value->all()),
            $value instanceof Paginator, $value instanceof CursorPaginator => $this->sanitise($value->items()),
            $value instanceof JsonResource => $this->sanitiseValue($value->resource),
            $value instanceof Arrayable => $this->sanitise($value->toArray()),
            $value instanceof ArrayObject => $this->sanitise($value->getArrayCopy()),
            $value instanceof JsonSerializable => $this->sanitiseValue($value->jsonSerialize()),
            $value instanceof Traversable => $this->sanitise(iterator_to_array($value)),
            $value instanceof Stringable => $this->sanitiseValue((string) $value),
            default => get_debug_type($value),
        };
    }

    /**
     * A model's own attributes (not its relations), with the model's own
     * redactions applied before any value is read, so an encrypted attribute
     * is never decrypted.
     *
     * @return array<string, mixed>
     */
    private function sanitiseModel(Model $model): array
    {
        $redactedKeys = self::redactedAttributesOf($model);
        $sanitised = [];

        foreach (array_keys($model->getAttributes()) as $key) {
            $sanitised[$key] = in_array($key, $redactedKeys, true) || self::hasSecretName($key)
                ? self::REDACTED
                : $this->sanitiseValue($model->getAttributeValue($key));
        }

        return $sanitised;
    }

    private function contextString(ContextKey $key): ?string
    {
        $value = Context::getHidden($key->value);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
