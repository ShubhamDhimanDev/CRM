<?php

namespace App\Modules\Portal\Queries;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Scheduling\Models\Booking;

/**
 * Whether a user may see everything the portal could show of a contact
 * (DES-0031 P13).
 */
class CustomerDocuments
{
    private const array MODELS = [
        'quotes' => Quote::class,
        'billing' => Invoice::class,
        'scheduling' => Booking::class,
    ];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * Drafts count too, because they reach the portal once they are sent.
     * Of a module that is off nobody's rights can be told, so only the Owner
     * may.
     *
     * @param  non-empty-list<int>  $contactIds
     */
    public function allVisibleTo(?User $user, array $contactIds): bool
    {
        if ($user !== null && DefaultRole::isActiveOwner($user)) {
            return true;
        }

        foreach (self::MODELS as $module => $model) {
            $total = $model::query()->whereIn('contact_id', $contactIds)->count();

            if ($total === 0) {
                continue;
            }

            if ($user === null || ! $this->modules->isEnabled($module)) {
                return false;
            }

            if ($model::query()->whereIn('contact_id', $contactIds)->visibleTo($user, $model::VIEW_PERMISSION)->count() !== $total) {
                return false;
            }
        }

        return true;
    }
}
