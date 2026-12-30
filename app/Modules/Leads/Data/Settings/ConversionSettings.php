<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `leads.conversions` (DES-0036, #10): whether ad platforms are told what
 * became of the leads from their ads, and the stages that count as qualified.
 *
 * Off until an administrator switches it on, also when an ad platform is
 * connected: it sends details of customers to another company.
 */
final class ConversionSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    /**
     * @param  list<int>  $qualified_stage_ids
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly array $qualified_stage_ids,
    ) {}

    public static function group(): string
    {
        return 'leads.conversions';
    }

    public static function defaults(): array
    {
        return ['enabled' => false, 'qualified_stage_ids' => []];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'qualified_stage_ids' => ['present', 'list', 'max:100'],
            'qualified_stage_ids.*' => ['integer', 'distinct', 'exists:pipeline_stages,id'],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $stageIds = array_map(fn (mixed $id): int => self::intValue($id, 0), array_values(self::arrayValue($values['qualified_stage_ids'])));

        return new self(
            self::boolValue($values['enabled'], false),
            array_values(array_unique(array_filter($stageIds, fn (int $id): bool => $id > 0))),
        );
    }

    public function toArray(): array
    {
        return ['enabled' => $this->enabled, 'qualified_stage_ids' => $this->qualified_stage_ids];
    }
}
