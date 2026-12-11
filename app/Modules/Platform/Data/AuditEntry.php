<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\AuditSource;
use Illuminate\Database\Eloquent\Model;

/**
 * One audit log entry to record with `Actions\RecordAudit` (DES-0003 "Audit log").
 *
 * Only `event` is required. Everything left null is resolved by the writer:
 * the actor from the signed-in user or the request Context, the source from
 * the Context or the runtime, the subject label from the subject model.
 * `before` and `after` hold changed keys only; the writer redacts them.
 */
final readonly class AuditEntry
{
    /**
     * @param  string  $event  `<module-key>.<subject>.<verb>`, for example `pipelines.deal.won`
     * @param  Model|null  $subject  The record the event is about; it needs a morph alias (DES-0003 A9)
     * @param  string|null  $subjectLabel  A readable snapshot of the subject; defaults to the subject's `auditLabel()`
     * @param  array<string, mixed>  $before  Values before the change, changed keys only
     * @param  array<string, mixed>  $after  Values after the change, changed keys only
     * @param  array<string, mixed>  $context  Extra facts: reason, bulk count, filter, related ids
     * @param  ActorType|null  $actorType  Set to override the resolved actor (customers, integrations)
     * @param  int|null  $actorId  The user id, only with `ActorType::User`
     * @param  string|null  $actorLabel  A readable snapshot of the actor, for example a provider or customer email
     * @param  AuditSource|null  $source  Set to override the resolved source
     */
    public function __construct(
        public string $event,
        public ?Model $subject = null,
        public ?string $subjectLabel = null,
        public array $before = [],
        public array $after = [],
        public array $context = [],
        public ?ActorType $actorType = null,
        public ?int $actorId = null,
        public ?string $actorLabel = null,
        public ?AuditSource $source = null,
    ) {}
}
