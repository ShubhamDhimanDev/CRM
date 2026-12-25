<?php

namespace App\Modules\Billing\Contracts;

use App\Models\User;
use App\Modules\Billing\Data\InvoicePanel;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use InvalidArgumentException;

/**
 * The panels modules add to the invoice page (TASK-0110). Bound as a
 * singleton by Billing; a module registers its panels from its
 * provider's `boot()` with `callAfterResolving`. A panel shows while its
 * module is on, the user has its permission and its props are not null.
 */
final class InvoicePanelRegistry
{
    /**
     * @var array<string, InvoicePanel>
     */
    private array $panels = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RecordVisibility $visibility,
    ) {}

    public function register(InvoicePanel ...$panels): void
    {
        foreach ($panels as $panel) {
            if (array_key_exists($panel->key, $this->panels)) {
                throw new InvalidArgumentException("Invoice panel [{$panel->key}] is already registered.");
            }

            $this->panels[$panel->key] = $panel;
        }
    }

    /**
     * The panels to show on this invoice's page for the user, in order.
     *
     * @return list<array{key: string, label: string, component: string, props: array<string, mixed>}>
     */
    public function forInvoice(Invoice $invoice, User $user): array
    {
        $panels = array_filter(
            $this->panels,
            fn (InvoicePanel $panel): bool => (! $this->modules->has($panel->module) || $this->modules->isEnabled($panel->module))
                && ($panel->permission === null || $this->visibility->permits($user, $panel->permission)),
        );
        usort($panels, fn (InvoicePanel $a, InvoicePanel $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        $shown = [];

        foreach ($panels as $panel) {
            $props = ($panel->props)($invoice, $user);

            if ($props !== null) {
                $shown[] = ['key' => $panel->key, 'label' => $panel->label, 'component' => $panel->component, 'props' => $props];
            }
        }

        return $shown;
    }
}
