<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\AssignmentConditions;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\AssignmentStrategy;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * What the assignment-rule Actions check (DES-0007 "Assignment"). What a
 * rule already uses stays valid after it was archived or deactivated, so
 * the rest of the rule can still be changed.
 */
class AssignmentRuleRules
{
    public const int NAME_MAX = 100;

    public const int USERS_MAX = 200;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        return $name;
    }

    /**
     * @throws ValidationException keyed `conditions.<key>`
     */
    public function conditions(AssignmentConditions $conditions, AssignmentConditions $current): AssignmentConditions
    {
        $newIds = [
            'pipelines' => [Pipeline::query(), array_diff($conditions->pipelines, $current->pipelines), __('Choose pipelines from the list.')],
            'sources' => [LeadSource::query(), array_diff($conditions->sources, $current->sources), __('Choose sources from the list.')],
            'service_areas' => [ServiceArea::query(), array_diff($conditions->serviceAreas, $current->serviceAreas), __('Choose service areas from the list.')],
        ];

        foreach ($newIds as $key => [$query, $ids, $message]) {
            if ($ids !== [] && $query->whereKey($ids)->whereNull('archived_at')->count() !== count($ids)) {
                throw ValidationException::withMessages(["conditions.{$key}" => $message]);
            }
        }

        $channels = $this->settings->get(LeadChannelsSettings::class);

        if (array_any(array_diff($conditions->channels, $current->channels), fn (string $channel): bool => ! $channels->has($channel))) {
            throw ValidationException::withMessages(['conditions.channels' => __('Choose channels from the list.')]);
        }

        return $conditions;
    }

    /**
     * The users in rotation order, each once.
     *
     * @param  list<int>  $userIds
     * @param  list<int>  $currentIds
     * @return list<int>
     *
     * @throws ValidationException keyed `users`
     */
    public function users(AssignmentStrategy $strategy, array $userIds, array $currentIds): array
    {
        $userIds = array_values(array_unique($userIds));

        if ($userIds === []) {
            throw ValidationException::withMessages(['users' => __('Choose who gets the leads.')]);
        }

        if ($strategy === AssignmentStrategy::Fixed && count($userIds) !== 1) {
            throw ValidationException::withMessages(['users' => __('Choose one user.')]);
        }

        if (count($userIds) > self::USERS_MAX) {
            throw ValidationException::withMessages(['users' => __('Choose at most :max users.', ['max' => self::USERS_MAX])]);
        }

        $newIds = array_diff($userIds, $currentIds);

        if ($newIds !== [] && User::query()->whereKey($newIds)->whereNull('deactivated_at')->count() !== count($newIds)) {
            throw ValidationException::withMessages(['users' => __('Choose active users.')]);
        }

        return $userIds;
    }

    /**
     * @throws ValidationException keyed `team_id`
     */
    public function teamId(?int $teamId, ?int $currentId): ?int
    {
        if ($teamId !== null && $teamId !== $currentId && Team::query()->whereKey($teamId)->whereNull('archived_at')->doesntExist()) {
            throw ValidationException::withMessages(['team_id' => __('Choose an active team.')]);
        }

        return $teamId;
    }
}
