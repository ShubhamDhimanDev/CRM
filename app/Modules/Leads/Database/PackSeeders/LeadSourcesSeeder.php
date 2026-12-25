<?php

namespace App\Modules\Leads\Database\PackSeeders;

use App\Modules\Leads\Actions\CreateLeadSource;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `lead_sources` pack section (DES-0007 "Pack sections"): the sources
 * every install starts with, record key = source key. An existing source
 * with the key is adopted as it is.
 */
class LeadSourcesSeeder implements PackSectionSeeder
{
    public function __construct(private readonly CreateLeadSource $createLeadSource) {}

    public static function section(): string
    {
        return 'lead_sources';
    }

    public static function module(): string
    {
        return LeadsModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:64', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'in:'.implode(',', array_column(SourceType::cases(), 'value'))],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $source = LeadSource::query()->where('key', $item['key'])->first();

        return $source === null ? null : SeededRecord::of($source);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->createLeadSource->handle(
            (string) $item['key'],
            (string) $item['name'],
            SourceType::from((string) $item['type']),
            (bool) $item['is_active'],
        ));
    }
}
