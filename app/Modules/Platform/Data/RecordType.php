<?php

namespace App\Modules\Platform\Data;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * One record type a module registers with `Contracts\RecordTypeRegistry`
 * (DES-0005 C5): which model it is and which shared engines (custom fields,
 * tags, documents) it takes part in.
 */
final readonly class RecordType
{
    /**
     * @param  string  $alias  The model's morph alias, `<module-key>.<model>`, for example `pipelines.deal` (DES-0003 A9)
     * @param  string  $label  Singular display name, for example `Deal`
     * @param  string  $pluralLabel  Plural display name, for example `Deals`
     * @param  class-string<Model>  $model  The Eloquent model; with `customFields` it uses `Contracts\Concerns\HasCustomFields`
     * @param  bool  $customFields  Whether admins may define custom fields for it
     * @param  bool  $tags  Whether records may be tagged; the model then uses `Contracts\Concerns\HasTags`
     * @param  bool  $onDocuments  Whether its fields may print on quotes and invoices (`CustomFields::documentValues()`)
     * @param  string|null  $updatePermission  The scoped permission that edits a record, for example `pipelines.deal.update`; editing its custom values and tags needs it on that record
     * @param  array<string, string>  $restrictedAttributes  Attributes only some users may see, each with the permission it needs; the audit log hides their values from everyone else
     * @param  (Closure(Model): string)|null  $title  How a record is called, for a mention of it elsewhere
     * @param  (Closure(Model): string)|null  $url  The page of a record, as a path
     */
    public function __construct(
        public string $alias,
        public string $label,
        public string $pluralLabel,
        public string $model,
        public bool $customFields = false,
        public bool $tags = false,
        public bool $onDocuments = false,
        public ?string $updatePermission = null,
        public array $restrictedAttributes = [],
        public ?Closure $title = null,
        public ?Closure $url = null,
    ) {}
}
