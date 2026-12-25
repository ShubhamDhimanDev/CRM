<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Data\ParamField;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A test action that records every call; an optional effect runs on each
 * call (it may write, or throw to fail the step).
 */
final class TestAction implements Action
{
    /**
     * Every call: the subject id, the parameters and the context.
     *
     * @var list<array{subject_id: mixed, params: array<string, mixed>, context: ActionContext}>
     */
    public array $calls = [];

    /**
     * Whether the guard lets the step run.
     */
    public bool $allows = true;

    /**
     * @param  (Closure(Model, array<string, mixed>): void)|null  $effect
     * @param  list<string>  $subjectTypes
     */
    public function __construct(
        private readonly string $key = 'ledger.record_entry',
        private readonly string $module = 'ledger',
        private readonly ?Closure $effect = null,
        private readonly array $subjectTypes = ['platform.user'],
    ) {}

    /**
     * A test action whose effect throws.
     */
    public static function failing(string $key = 'ledger.post_to_bank', string $message = 'The bank did not answer.', ?Closure $before = null): self
    {
        return new self($key, explode('.', $key)[0], function (Model $subject, array $params) use ($message, $before): void {
            if ($before !== null) {
                $before($subject, $params);
            }

            throw new \RuntimeException($message);
        });
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'Record an entry';
    }

    public function module(): string
    {
        return $this->module;
    }

    public function subjectTypes(): array
    {
        return $this->subjectTypes;
    }

    public function paramRules(): array
    {
        return ['label' => ['sometimes', 'string', 'max:50']];
    }

    public function paramFields(array $params): array
    {
        return [new ParamField('label', 'Label')];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        return $this->allows;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $this->calls[] = ['subject_id' => $subject->getKey(), 'params' => $params, 'context' => $context];

        if ($this->effect !== null) {
            ($this->effect)($subject, $params);
        }
    }
}
