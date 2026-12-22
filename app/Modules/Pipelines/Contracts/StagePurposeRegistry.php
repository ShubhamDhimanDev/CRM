<?php

namespace App\Modules\Pipelines\Contracts;

use App\Modules\Pipelines\Data\StagePurpose;
use App\Modules\Platform\Contracts\ModuleRegistry;
use InvalidArgumentException;

/**
 * The stage purposes modules register (DES-0007, DES-0009 Quotes, DES-0010
 * Scheduling). Bound as a singleton by Pipelines; a module registers its
 * purposes from its provider's `boot()` with `callAfterResolving`. Purposes
 * of switched-off modules stay registered, so a stage keeps its mapping,
 * but are not offered for new mappings.
 */
final class StagePurposeRegistry
{
    public const string KEY_PATTERN = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/D';

    /**
     * @var array<string, StagePurpose>
     */
    private array $purposes = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    public function register(StagePurpose ...$purposes): void
    {
        foreach ($purposes as $purpose) {
            if (strlen($purpose->key) > 50 || preg_match(self::KEY_PATTERN, $purpose->key) !== 1 || ! str_starts_with($purpose->key, $purpose->module.'.')) {
                throw new InvalidArgumentException("Stage purpose [{$purpose->key}] must be `<module>.<name>` in snake_case, at most 50 characters, and start with its module key.");
            }

            if (array_key_exists($purpose->key, $this->purposes)) {
                throw new InvalidArgumentException("Stage purpose [{$purpose->key}] is already registered.");
            }

            $this->purposes[$purpose->key] = $purpose;
        }
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->purposes);
    }

    public function get(string $key): ?StagePurpose
    {
        return $this->purposes[$key] ?? null;
    }

    /**
     * Whether the purpose is registered and its module is switched on, so it
     * can be given to a stage.
     */
    public function isAvailable(string $key): bool
    {
        $purpose = $this->get($key);

        return $purpose !== null && (! $this->modules->has($purpose->module) || $this->modules->isEnabled($purpose->module));
    }

    /**
     * The purposes that can be given to a stage, by label.
     *
     * @return list<StagePurpose>
     */
    public function available(): array
    {
        $available = array_values(array_filter($this->purposes, fn (StagePurpose $purpose): bool => $this->isAvailable($purpose->key)));
        usort($available, fn (StagePurpose $a, StagePurpose $b): int => strcmp($a->label, $b->label));

        return $available;
    }
}
