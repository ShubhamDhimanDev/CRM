<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\AccountingModule;
use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;

/**
 * Whether invoices are sent right now (DES-0035): the module and the sync are
 * on, a system is connected, and it is the organisation the settings were
 * made for.
 */
class AccountingState
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
        private readonly AccountingSystems $systems,
    ) {}

    /**
     * The system to send to, or null while nothing is sent.
     */
    public function activeSystem(): ?AccountingSystem
    {
        if (! $this->modules->isEnabled(AccountingModule::key())) {
            return null;
        }

        $settings = $this->settings->get(AccountingSyncSettings::class);
        $system = $settings->enabled ? $this->systems->connected() : null;

        return $system !== null && $system->organisation()?->id === $settings->organisation_id ? $system : null;
    }
}
