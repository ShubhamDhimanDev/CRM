<?php

namespace App\Modules\Automation\Contracts;

use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Data\ParamField;
use Illuminate\Database\Eloquent\Model;

/**
 * An effect a rule step has (DES-0008 "Automation registry"), registered by
 * the module that owns the effect; it calls that module's own Actions.
 *
 * Every step runs at least once, so `handle()` must be idempotent: pass
 * `ActionContext::$idempotencyKey` (or a key derived from it) to the effect
 * (N4). `handle()` runs inside a transaction with the run log row; an
 * exception rolls its writes back and is logged as a failed run.
 */
interface Action
{
    /**
     * The action key, `<module-key>.<snake_case>`, for example `activities.create_task`.
     */
    public function key(): string;

    /**
     * What the step does, for administrators, for example `Send an email to the customer`.
     */
    public function label(): string;

    /**
     * The key of the module that owns the action; its steps are skipped while it is disabled.
     */
    public function module(): string;

    /**
     * The morph aliases of the subjects the action accepts, for example `['pipelines.deal']`.
     *
     * @return list<string>
     */
    public function subjectTypes(): array;

    /**
     * Validation rules for the step's parameters, keyed by parameter name.
     *
     * @return array<string, mixed>
     */
    public function paramRules(): array;

    /**
     * How administrators see and change these parameters; a parameter without
     * a field cannot be changed on the rules page.
     *
     * @param  array<string, mixed>  $params  The parameters stored on the step
     * @return list<ParamField>
     */
    public function paramFields(array $params): array;

    /**
     * The run-time check that the effect still makes sense (N5), for
     * example "the booking is still scheduled"; false skips the step.
     *
     * @param  array<string, mixed>  $params  The validated parameters stored on the step
     * @param  array<string, mixed>  $context  The trigger data: `trigger`, `occurrence`, `occurred_at`; for a step relative to a declared anchor also `anchor` and `anchor_at` (the anchor time when the step was planned, to compare with the subject's current time)
     */
    public function guard(Model $subject, array $params, array $context): bool;

    /**
     * @param  array<string, mixed>  $params  The validated parameters stored on the step
     */
    public function handle(Model $subject, array $params, ActionContext $context): void;
}
