<?php

namespace App\Modules\Pipelines\Data;

use App\Modules\Pipelines\Enums\StageType;

/**
 * A stage to create (DES-0007 "Pipelines"): from the admin form, a new
 * pipeline's starting stages or a pack. A null key is generated from the
 * name; `requiredFields` lists `value` and `cf.<key>` field keys of deals.
 */
final readonly class StageDefinition
{
    /**
     * @param  list<string>  $requiredFields
     */
    public function __construct(
        public string $name,
        public StageType $type = StageType::Open,
        public ?string $key = null,
        public ?string $purpose = null,
        public array $requiredFields = [],
    ) {}

    /**
     * The stages of a pipeline created without any: one open stage, won and lost.
     *
     * @return list<self>
     */
    public static function starting(): array
    {
        return [
            new self(__('New'), key: 'new'),
            new self(__('Won'), StageType::Won, 'won'),
            new self(__('Lost'), StageType::Lost, 'lost'),
        ];
    }
}
