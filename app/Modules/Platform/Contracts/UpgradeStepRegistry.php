<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Models\CrmUpgradeStep;
use InvalidArgumentException;

/**
 * The upgrade steps of every module (DES-0006 "crm:upgrade"). Bound as a
 * singleton by Platform; modules register their step classes from their
 * provider. Steps are resolved from the container when they are listed.
 */
final class UpgradeStepRegistry
{
    /**
     * @var list<class-string<UpgradeStep>>
     */
    private array $steps = [];

    /**
     * @param  class-string<UpgradeStep>  ...$steps
     *
     * @throws InvalidArgumentException when a class is not an upgrade step
     */
    public function register(string ...$steps): void
    {
        foreach ($steps as $step) {
            if (! is_subclass_of($step, UpgradeStep::class)) {
                throw new InvalidArgumentException("[{$step}] must implement ".UpgradeStep::class.'.');
            }

            $this->steps[] = $step;
        }
    }

    /**
     * Every registered step in version order, then by key.
     *
     * @return list<UpgradeStep>
     *
     * @throws InvalidArgumentException when a step's version is malformed or two steps share a key
     */
    public function all(): array
    {
        $steps = [];

        foreach ($this->steps as $class) {
            $step = app($class);
            $key = $step->key();
            CrmVersion::parse($step->version());

            if (array_key_exists($key, $steps)) {
                throw new InvalidArgumentException("Upgrade step [{$key}] is registered twice.");
            }

            $steps[$key] = $step;
        }

        uasort($steps, fn (UpgradeStep $a, UpgradeStep $b): int => version_compare($a->version(), $b->version()) ?: strcmp($a->key(), $b->key()));

        return array_values($steps);
    }

    /**
     * The steps that have not run on this install, in run order.
     *
     * @return list<UpgradeStep>
     */
    public function pending(): array
    {
        $ran = array_flip(CrmUpgradeStep::query()->pluck('step')->all());

        return array_values(array_filter($this->all(), fn (UpgradeStep $step): bool => ! array_key_exists($step->key(), $ran)));
    }
}
