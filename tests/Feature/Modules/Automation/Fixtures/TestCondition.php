<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Modules\Automation\Contracts\Condition;
use Closure;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * A test condition: passes when the subject's name starts with the `prefix`
 * parameter, unless a check replaces it.
 */
final class TestCondition implements Condition
{
    /**
     * @param  (Closure(Model, array<string, mixed>): bool)|null  $check  Replaces the name check
     */
    public function __construct(
        private readonly string $key = 'ledger.name_starts_with',
        private readonly string $module = 'ledger',
        private readonly ?Closure $check = null,
    ) {}

    /**
     * A test condition that always throws.
     */
    public static function throwing(string $key = 'ledger.credit_checked', string $message = 'The credit check is unavailable.'): self
    {
        return new self($key, explode('.', $key)[0], fn (): bool => throw new RuntimeException($message));
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'The name starts with the prefix';
    }

    public function module(): string
    {
        return $this->module;
    }

    public function paramRules(): array
    {
        return ['prefix' => ['required', 'string', 'max:20']];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        if ($this->check !== null) {
            return ($this->check)($subject, $params);
        }

        $name = $subject->getAttribute('name');
        $prefix = $params['prefix'] ?? null;

        return is_string($name) && is_string($prefix) && str_starts_with($name, $prefix);
    }
}
