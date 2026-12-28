<?php

namespace App\Modules\Leads\Enums;

/**
 * What a scoring rule looks at (DES-0021 "Scoring", #18).
 */
enum ScoringRuleKind: string
{
    case Channel = 'channel';
    case Source = 'source';
    case Field = 'field';
    case Response = 'response';
}
