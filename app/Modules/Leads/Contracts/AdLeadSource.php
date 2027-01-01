<?php

namespace App\Modules\Leads\Contracts;

use App\Modules\Leads\Data\AdForm;
use App\Modules\Leads\Data\AdLead;
use RuntimeException;

/**
 * An ad platform with lead forms of its own (DES-0004 "Phase 1 contracts",
 * #8). Integrations supplies the adapters and tags them with this contract,
 * so Leads finds them (`Queries\AdPlatforms`) without knowing Integrations.
 * The adapter's webhook hands each lead to `Actions\ReceiveAdLead`.
 */
interface AdLeadSource
{
    /**
     * The platform's key, for example `meta`.
     */
    public function key(): string;

    public function label(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    /**
     * Whether it tells which lead forms there are. Of one that does not, a
     * form is known from its first lead on.
     */
    public function canListForms(): bool;

    /**
     * The lead forms of the connected account; none when it cannot list them.
     *
     * @return list<AdForm>
     *
     * @throws AdPlatformFailed
     */
    public function listForms(): array;

    /**
     * One form; null when the platform does not know it, or does not say.
     *
     * @throws AdPlatformFailed
     */
    public function findForm(string $formId): ?AdForm;

    /**
     * The answers and the campaign of one lead.
     *
     * @throws RuntimeException when the platform does not give it now, so the caller tries again later
     */
    public function fetchLead(string $externalId): AdLead;
}
