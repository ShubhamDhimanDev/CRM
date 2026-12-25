<?php

namespace App\Modules\Automation\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A check a rule makes before its steps run (DES-0008 "Automation
 * registry"), registered by the module whose data it reads.
 *
 * Checked when the steps are scheduled and again when each step runs; all
 * conditions of a rule must pass.
 */
interface Condition
{
    /**
     * The condition key, `<module-key>.<snake_case>`, for example `pipelines.deal_is_open`.
     */
    public function key(): string;

    /**
     * What must be true, for administrators, for example `The invoice is still unpaid`.
     */
    public function label(): string;

    /**
     * The key of the module that owns the condition; rules using it are skipped while it is disabled.
     */
    public function module(): string;

    /**
     * Validation rules for the condition's parameters, keyed by parameter name.
     *
     * @return array<string, mixed>
     */
    public function paramRules(): array;

    /**
     * @param  array<string, mixed>  $params  The validated parameters stored on the rule
     * @param  array<string, mixed>  $context  The trigger data: `trigger`, `occurrence`, `occurred_at`
     */
    public function passes(Model $subject, array $params, array $context): bool;
}
