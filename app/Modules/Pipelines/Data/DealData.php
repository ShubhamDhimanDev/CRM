<?php

namespace App\Modules\Pipelines\Data;

use App\Modules\Pipelines\Enums\DealPriority;

/**
 * A new deal's details (DES-0007 "Deal lifecycle"). Without a pipeline the
 * default pipeline is used; without a stage, its first open stage. A blank
 * title becomes the contact's display name. `value` is a plain decimal
 * string, rounded to the install currency's minor units when stored.
 */
final readonly class DealData
{
    public function __construct(
        public int $contactId,
        public string $title = '',
        public ?int $pipelineId = null,
        public ?int $stageId = null,
        public ?string $value = null,
        public DealPriority $priority = DealPriority::Normal,
    ) {}
}
