<?php

namespace App\Modules\Platform\Enums;

/**
 * How many records a scoped permission reaches (ADR-0009 sections 1 and 4).
 *
 * A scoped ability such as `pipelines.deal.view` exists as three permission
 * names, one per case (`pipelines.deal.view.own`, `.team`, `.all`). Cases are
 * declared from narrowest to widest.
 */
enum VisibilityScope: string
{
    /**
     * Records the user owns (or is assigned to).
     */
    case Own = 'own';

    /**
     * Own records plus records of the user's teams and their descendants.
     */
    case Team = 'team';

    /**
     * Every record.
     */
    case All = 'all';

    /**
     * Whether this scope reaches more records than the other one.
     */
    public function isWiderThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /**
     * The widest of the given scopes, or null when none are given.
     *
     * @param  iterable<self>  $scopes
     */
    public static function widest(iterable $scopes): ?self
    {
        $widest = null;

        foreach ($scopes as $scope) {
            if ($widest === null || $scope->isWiderThan($widest)) {
                $widest = $scope;
            }
        }

        return $widest;
    }

    private function rank(): int
    {
        return match ($this) {
            self::Own => 1,
            self::Team => 2,
            self::All => 3,
        };
    }
}
