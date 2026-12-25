<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;

/**
 * What an assignment rule asks of a lead (DES-0007 "Assignment", #17): the
 * JSON in `assignment_rules.conditions`. Within a list one value is enough,
 * all lists that are set must hold, and an empty one always does.
 */
final readonly class AssignmentConditions
{
    /**
     * @param  list<int>  $pipelines  Pipeline ids
     * @param  list<int>  $sources  Lead source ids
     * @param  list<int>  $serviceAreas  Service area ids
     * @param  list<string>  $channels  Keys of `leads.channels`
     */
    public function __construct(
        public array $pipelines = [],
        public array $sources = [],
        public array $serviceAreas = [],
        public array $channels = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $conditions
     */
    public static function fromArray(array $conditions): self
    {
        $channels = $conditions['channels'] ?? null;

        return new self(
            pipelines: self::ids($conditions['pipelines'] ?? null),
            sources: self::ids($conditions['sources'] ?? null),
            serviceAreas: self::ids($conditions['service_areas'] ?? null),
            channels: array_values(array_unique(array_filter(is_array($channels) ? $channels : [], is_string(...)))),
        );
    }

    /**
     * Only the conditions that are set.
     *
     * @return array<string, list<int>|list<string>>
     */
    public function toArray(): array
    {
        return array_filter([
            'pipelines' => $this->pipelines,
            'sources' => $this->sources,
            'service_areas' => $this->serviceAreas,
            'channels' => $this->channels,
        ], fn (array $values): bool => $values !== []);
    }

    /**
     * @param  LeadAttribution|null  $attribution  Null for a deal that was never captured, which meets only a pipeline condition
     */
    public function matches(Deal $deal, ?LeadAttribution $attribution): bool
    {
        return ($this->pipelines === [] || in_array($deal->pipeline_id, $this->pipelines, true))
            && ($this->sources === [] || in_array($attribution?->source_id, $this->sources, true))
            && ($this->serviceAreas === [] || in_array($attribution?->service_area_id, $this->serviceAreas, true))
            && ($this->channels === [] || in_array($attribution?->channel, $this->channels, true));
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $values): array
    {
        $ids = array_map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0, is_array($values) ? $values : []);

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }
}
