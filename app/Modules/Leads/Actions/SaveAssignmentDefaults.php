<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadAssignmentSettings;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * Sets who gets a lead that no assignment rule matches (DES-0007
 * "Assignment"): an active user and team, or the ones already set. Audited
 * by `UpdateSettings`. The caller authorises `leads.assignment_rule.update`.
 */
class SaveAssignmentDefaults
{
    public function __construct(private readonly UpdateSettings $updateSettings) {}

    /**
     * @throws ValidationException keyed `default_owner_id` or `default_team_id`
     */
    public function handle(?User $actor, ?int $ownerId, ?int $teamId): void
    {
        $this->updateSettings->handle($actor, LeadAssignmentSettings::class, function (LeadAssignmentSettings $current) use ($ownerId, $teamId): array {
            if ($ownerId !== null && $ownerId !== $current->default_owner_id && User::query()->whereKey($ownerId)->whereNull('deactivated_at')->doesntExist()) {
                throw ValidationException::withMessages(['default_owner_id' => __('Choose an active user.')]);
            }

            if ($teamId !== null && $teamId !== $current->default_team_id && Team::query()->whereKey($teamId)->whereNull('archived_at')->doesntExist()) {
                throw ValidationException::withMessages(['default_team_id' => __('Choose an active team.')]);
            }

            return ['default_owner_id' => $ownerId, 'default_team_id' => $teamId];
        });
    }
}
