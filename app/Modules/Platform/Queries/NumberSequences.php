<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\SequenceDefinition;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\NumberSequence;
use Carbon\CarbonImmutable;

/**
 * The document numbers an admin can set up: those of the modules that are
 * switched on, with the number the next document would get. It takes no
 * number and writes nothing.
 *
 * @phpstan-type SequenceRow array{key: string, label: string, pattern: string, resetPeriod: string, nextNumber: int, year: string, month: string}
 */
class NumberSequences
{
    public function __construct(
        private readonly NumberSequenceRegistry $sequences,
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
    ) {}

    /**
     * `year` and `month` are the ones the next number is written with, so
     * that the page can show an example while the pattern is typed.
     *
     * @return list<SequenceRow>
     */
    public function handle(): array
    {
        $stored = NumberSequence::query()->get()->keyBy('key');
        $now = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone);
        $rows = [];

        foreach ($this->sequences->all() as $definition) {
            if (! $this->isAvailable($definition->key)) {
                continue;
            }

            $sequence = $stored->get($definition->key) ?? $this->unused($definition);
            // As NextNumber does; the model is not saved.
            $sequence->enterPeriodOf($now);
            $date = $sequence->dateInPeriod($now);

            $rows[] = [
                'key' => $definition->key,
                'label' => $definition->label,
                'pattern' => $sequence->pattern,
                'resetPeriod' => $sequence->reset_period->value,
                'nextNumber' => $sequence->next_number,
                'year' => $date->format('Y'),
                'month' => $date->format('m'),
            ];
        }

        return $rows;
    }

    /**
     * Whether a module that is switched on declares the sequence.
     */
    public function isAvailable(string $key): bool
    {
        return $this->sequences->has($key) && $this->modules->isEnabled($this->sequences->get($key)->module());
    }

    /**
     * A sequence no document used and no pack set yet.
     */
    private function unused(SequenceDefinition $definition): NumberSequence
    {
        return new NumberSequence([
            'key' => $definition->key,
            'pattern' => $definition->pattern,
            'next_number' => 1,
            'reset_period' => $definition->resetPeriod,
        ]);
    }
}
