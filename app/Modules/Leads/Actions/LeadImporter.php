<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Contacts\Actions\ContactAttributes;
use App\Modules\Contacts\Queries\ContactImportFields;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Leads\Queries\FieldTargetOptions;
use App\Modules\Pipelines\Actions\DealRules;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportOption;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use App\Modules\Platform\Queries\ImportCustomFields;
use App\Modules\Platform\Queries\OwnerChoices;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Imports leads from a CSV file (DES-0007 "Importers", #14): each row is a
 * lead of an `import` source and goes through `CaptureLead`, so its contact
 * is matched and repeated rows join one deal as with any other lead. Unlike
 * a website form, a row with a wrong detail is rejected with the reason:
 * the user can correct the file and import the row again.
 */
class LeadImporter implements Importer
{
    public const string KEY = 'leads.deals';

    public const string PERMISSION = 'leads.import.run';

    private const string VALUE = 'deal.value';

    private const string PRIORITY = 'deal.priority';

    private const string TAGS = 'tags';

    public function __construct(
        private readonly ContactImportFields $contactFields,
        private readonly FieldTargetOptions $targets,
        private readonly ImportCustomFields $customFields,
        private readonly OwnerChoices $owners,
        private readonly ContactAttributes $contactAttributes,
        private readonly ContactMatches $contactMatches,
        private readonly CaptureLead $captureLead,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Leads');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function permission(): string
    {
        return self::PERMISSION;
    }

    public function recordType(): string
    {
        return Deal::ALIAS;
    }

    public function fields(User $user): array
    {
        return [
            ...$this->contactFields->fields(),
            new ImportField(FieldTargets::DEAL_TITLE, __('Title'), __('Deal'), ['deal', 'deal title', 'subject']),
            new ImportField(self::VALUE, __('Value'), __('Deal'), ['amount', 'deal value']),
            new ImportField(self::PRIORITY, __('Priority'), __('Deal')),
            new ImportField(FieldTargets::MESSAGE, __('Message'), __('Deal'), ['notes', 'note', 'comments', 'comment', 'enquiry', 'description'], takesSeveral: true),
            new ImportField(self::TAGS, __('Tags'), __('Deal'), takesSeveral: true),
            ...$this->customFields->fields(Deal::ALIAS, __('Custom fields')),
            ...$this->attributionFields(),
        ];
    }

    public function identifyingFields(): array
    {
        return ContactImportFields::IDENTIFYING;
    }

    public function options(): array
    {
        $sources = LeadSource::query()->where('type', SourceType::Import)->whereNull('archived_at')->orderBy('id')->get(['id', 'name']);
        $pipelines = Pipeline::query()->whereNull('archived_at')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']);

        return [
            new ImportOption(
                key: 'source_id',
                label: __('Lead source'),
                choices: array_values($sources->map(fn (LeadSource $source): array => ['value' => (string) $source->id, 'label' => $source->name])->all()),
                default: ($first = $sources->first()) === null ? null : (string) $first->id,
            ),
            new ImportOption(
                key: 'pipeline_id',
                label: __('Pipeline'),
                choices: array_values($pipelines->map(fn (Pipeline $pipeline): array => ['value' => (string) $pipeline->id, 'label' => $pipeline->name])->all()),
                emptyLabel: __('The pipeline of the source, or the default one'),
            ),
            new ImportOption(
                key: 'owner_id',
                label: __('Owner of new leads'),
                choices: $this->owners->handle(),
                emptyLabel: __('The assignment rules decide'),
            ),
            new ImportOption(
                key: 'update_existing',
                label: __('Update existing contacts'),
                default: true,
                help: __('Fills in details an existing contact does not have yet. Details it has are never changed.'),
            ),
        ];
    }

    public function import(ImportRow $row): ImportRowResult
    {
        $contact = $this->contactFields->contact($row);
        $details = $this->contactAttributes->validated($contact);
        $existing = $row->isOn('update_existing')
            ? null
            : $this->contactMatches->byEmail($details['email']) ?? $this->contactMatches->byPhone($details['phone'], $details['country_code']);

        $captured = $this->captureLead->handle(
            new LeadSubmission([
                'source_id' => $row->id('source_id'),
                'external_id' => $row->key,
                'status' => SubmissionStatus::Pending,
                'payload' => $row->cells,
                'received_at' => now(),
            ]),
            new LeadData(
                contact: $contact,
                contactId: $existing?->id,
                title: $this->title($row),
                value: ($value = $row->text(self::VALUE)) === null ? null : ImportCustomFields::number($value),
                priority: $this->priority($row),
                pipelineId: $row->id('pipeline_id'),
                customFields: $this->customFields->values(Deal::ALIAS, $row),
                tags: $row->items(self::TAGS),
                message: $this->message($row),
                attribution: $this->attribution($row),
                ownerId: $row->id('owner_id'),
            ),
        );

        // The status, not `isNewDeal`: a row offered again after a crash finds its own deal.
        return $captured->submission->status === SubmissionStatus::Created
            ? ImportRowResult::created()
            : ImportRowResult::updated(__('Added to the open deal ":deal".', ['deal' => $captured->deal->title]));
    }

    /**
     * @return list<ImportField>
     */
    private function attributionFields(): array
    {
        $fields = [];

        foreach ($this->targets->groups() as $group) {
            foreach ($group['options'] as $option) {
                if (str_starts_with($option['value'], FieldTargets::ATTRIBUTION_PREFIX)) {
                    $fields[] = new ImportField($option['value'], $option['label'], $group['label']);
                }
            }
        }

        return $fields;
    }

    /**
     * @throws ValidationException keyed `title`
     */
    private function title(ImportRow $row): string
    {
        $title = $row->text(FieldTargets::DEAL_TITLE) ?? '';

        return mb_strlen($title) <= DealRules::TITLE_MAX
            ? $title
            : throw ValidationException::withMessages(['title' => __('The title can have at most :max characters.', ['max' => DealRules::TITLE_MAX])]);
    }

    /**
     * @throws ValidationException keyed `priority`
     */
    private function priority(ImportRow $row): DealPriority
    {
        $text = mb_strtolower($row->text(self::PRIORITY) ?? DealPriority::Normal->value);

        return array_find(DealPriority::cases(), fn (DealPriority $priority): bool => $priority->value === $text || mb_strtolower(__($priority->label())) === $text)
            ?? throw ValidationException::withMessages(['priority' => __('The priority must be one of: :priorities.', [
                'priorities' => implode(', ', array_map(fn (DealPriority $priority): string => __($priority->label()), DealPriority::cases())),
            ])]);
    }

    /**
     * @throws ValidationException keyed `message`
     */
    private function message(ImportRow $row): ?string
    {
        $message = implode("\n\n", $row->texts(FieldTargets::MESSAGE));

        return match (true) {
            $message === '' => null,
            mb_strlen($message) <= ManualEntryRules::BODY_MAX => $message,
            default => throw ValidationException::withMessages(['message' => __('The message can have at most :max characters.', ['max' => ManualEntryRules::BODY_MAX])]),
        };
    }

    private function attribution(ImportRow $row): AttributionData
    {
        $value = fn (string $name): ?string => $row->text(FieldTargets::ATTRIBUTION_PREFIX.$name);
        $details = [];

        foreach ([...FieldTargets::AUTOMATIC_ATTRIBUTION, ...FieldTargets::MAPPED_ATTRIBUTION] as $name) {
            $details[Str::camel($name)] = $value($name);
        }

        return new AttributionData(...$details, clickIds: array_filter(array_combine(FieldTargets::CLICK_IDS, array_map($value, FieldTargets::CLICK_IDS))));
    }
}
