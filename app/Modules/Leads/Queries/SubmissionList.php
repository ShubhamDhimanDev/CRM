<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\ListFieldType;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The `leads.submissions` list: the inbound log (DES-0007 "Leads", #7).
 * Every post, ad-platform lead, manual entry and import row, newest first,
 * with what became of it and why. `leads.submission.view` shows all of it.
 */
class SubmissionList
{
    public const string KEY = 'leads.submissions';

    public const string VIEW_PERMISSION = 'leads.submission.view';

    private const int DETAILS_MAX = 200;

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: LeadSubmission::class,
            viewPermission: self::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('received_at', __('Received'), ListFieldType::Date),
                ListColumn::relation('source', __('Source'), ListFieldType::Select, 'source'),
                $this->column('status', __('Status'), ListFieldType::Select, fn (LeadSubmission $submission): array => [['label' => __($submission->status->label())]]),
                $this->column('reason', __('Reason'), ListFieldType::Text, $this->reason(...)),
                $this->column('details', __('Details'), ListFieldType::Text, $this->details(...)),
                ListColumn::attribute('ip_address', __('IP address'), sortable: false),
                ListColumn::attribute('processed_at', __('Processed'), ListFieldType::Date, sortable: false),
            ],
            filters: [
                ListFilters::options('status', __('Status'), 'status', array_map(
                    fn (SubmissionStatus $status): array => ['value' => $status->value, 'label' => __($status->label())],
                    SubmissionStatus::cases(),
                )),
                ListFilters::ids('source', __('Source'), ListFieldType::Select, 'source_id', $this->sourceOptions(...), nullable: false),
                ListFilters::date('received_at', __('Received'), 'received_at'),
            ],
            defaultColumns: ['received_at', 'source', 'status', 'reason', 'details'],
            defaultSort: new ListSort('received_at', 'desc'),
        );
    }

    /**
     * @param  Closure(LeadSubmission): mixed  $value
     */
    private function column(string $key, string $label, ListFieldType $type, Closure $value): ListColumn
    {
        return new ListColumn(
            key: $key,
            label: $label,
            type: $type,
            value: fn (Model $submission): mixed => $submission instanceof LeadSubmission ? $value($submission) : null,
        );
    }

    private function reason(LeadSubmission $submission): ?string
    {
        if ($submission->rejection === null) {
            return null;
        }

        $reason = RejectionReason::tryFrom($submission->rejection);

        return $reason === null ? $submission->rejection : __($reason->label());
    }

    /**
     * The first of what was sent, to recognise the person by.
     */
    private function details(LeadSubmission $submission): string
    {
        $texts = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_slice($submission->payload, 0, 10));

        return Str::limit(implode(', ', array_filter($texts, fn (string $text): bool => $text !== '')), self::DETAILS_MAX);
    }

    /**
     * Archived sources too: their submissions stay in the log.
     *
     * @return list<array{value: string, label: string}>
     */
    private function sourceOptions(): array
    {
        $options = [];

        foreach (LeadSource::query()->orderBy('name')->get(['id', 'name']) as $source) {
            $options[] = ['value' => (string) $source->id, 'label' => $source->name];
        }

        return $options;
    }
}
