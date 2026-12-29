<?php

namespace App\Modules\Pipelines\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the deal was not lost for one of these reasons" (DES-0025),
 * by the keys of the lost reasons.
 */
class LostReasonIsNot implements Condition
{
    public function key(): string
    {
        return 'pipelines.lost_reason_is_not';
    }

    public function label(): string
    {
        return __('The lost reason leaves room for another try');
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function paramRules(): array
    {
        return [
            'reasons' => ['required', 'array', 'list', 'max:50'],
            'reasons.*' => ['string', 'max:64'],
        ];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Deal && ! in_array($subject->lostReason?->key, $params['reasons'], true);
    }
}
