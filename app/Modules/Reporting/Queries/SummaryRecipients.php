<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\PermissionHolders;
use App\Modules\Reporting\Data\Settings\ReportSummarySettings;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who can get the report email and who does (#63): active users who may open
 * the reports. When nobody is chosen it goes to the Owners.
 */
class SummaryRecipients
{
    public function __construct(
        private readonly PermissionHolders $holders,
        private readonly Reports $reports,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function possible(): Collection
    {
        return $this->holders->activeUsersWith(Reports::VIEW_PERMISSION)->filter($this->reports->isAllowed(...))->values();
    }

    /**
     * Somebody who was chosen and has lost the right since then is left out;
     * the Owners do not take their place.
     *
     * @return Collection<int, User>
     */
    public function chosen(ReportSummarySettings $settings): Collection
    {
        return $this->possible()->filter(fn (User $user): bool => $settings->recipients === []
            ? DefaultRole::isActiveOwner($user)
            : in_array($user->id, $settings->recipients, true))->values();
    }
}
