<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Enums\AssignmentStrategy;

/**
 * What an administrator sets on an assignment rule (DES-0007
 * "Assignment").
 */
final readonly class AssignmentRuleData
{
    /**
     * @param  list<int>  $userIds  In rotation order; exactly one for `fixed`
     * @param  int|null  $teamId  Null means the new owner's primary team
     */
    public function __construct(
        public string $name,
        public AssignmentStrategy $strategy,
        public array $userIds,
        public AssignmentConditions $conditions = new AssignmentConditions,
        public ?int $teamId = null,
        public bool $isActive = true,
    ) {}
}
