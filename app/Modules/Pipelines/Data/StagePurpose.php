<?php

namespace App\Modules\Pipelines\Data;

/**
 * A stage purpose another module moves deals to (DES-0007
 * "Deal lifecycle", `AdvanceDealToPurpose`): for example Quotes'
 * `quotes.quote_sent` or Scheduling's `scheduling.booked`. Admins map it to
 * at most one stage per pipeline.
 */
final readonly class StagePurpose
{
    /**
     * @param  string  $key  `<module-key>.<name>`, at most 50 characters
     * @param  string  $module  The key of the module that moves deals to it
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $module,
        public ?string $description = null,
    ) {}

    /**
     * @return array{key: string, label: string, module: string, description: string|null}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'module' => $this->module, 'description' => $this->description];
    }
}
