<?php

namespace App\Modules\Contacts\Contracts;

use App\Models\User;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use InvalidArgumentException;

/**
 * The panels modules add to the contact page (TASK-0068), because Contacts
 * reads no other module's tables. Bound as a singleton by Contacts; a
 * module registers its panels from its provider's `boot()` with
 * `callAfterResolving`. A panel shows while its module is on, the user has
 * its permission and its props are not null.
 */
final class ContactPanelRegistry
{
    /**
     * @var array<string, ContactPanel>
     */
    private array $panels = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RecordVisibility $visibility,
    ) {}

    public function register(ContactPanel ...$panels): void
    {
        foreach ($panels as $panel) {
            if (array_key_exists($panel->key, $this->panels)) {
                throw new InvalidArgumentException("Contact panel [{$panel->key}] is already registered.");
            }

            $this->panels[$panel->key] = $panel;
        }
    }

    /**
     * The panels to show on this contact's page for the user, in order.
     *
     * @return list<array{key: string, label: string, component: string, props: array<string, mixed>}>
     */
    public function forContact(Contact $contact, User $user): array
    {
        $panels = array_filter(
            $this->panels,
            fn (ContactPanel $panel): bool => (! $this->modules->has($panel->module) || $this->modules->isEnabled($panel->module))
                && ($panel->permission === null || $this->visibility->permits($user, $panel->permission)),
        );
        usort($panels, fn (ContactPanel $a, ContactPanel $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        $shown = [];

        foreach ($panels as $panel) {
            $props = ($panel->props)($contact, $user);

            if ($props !== null) {
                $shown[] = ['key' => $panel->key, 'label' => $panel->label, 'component' => $panel->component, 'props' => $props];
            }
        }

        return $shown;
    }
}
