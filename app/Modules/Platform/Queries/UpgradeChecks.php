<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use InvalidArgumentException;

/**
 * The compatibility checks `crm:upgrade` runs before it changes anything
 * (DES-0006 "crm:upgrade" step 2, ADR-0008 section 6). Each blocker is a
 * sentence naming what stops the upgrade.
 */
class UpgradeChecks
{
    public function __construct(
        private readonly InstalledVersion $installedVersion,
        private readonly PackRegistry $packs,
        private readonly InstalledExtensions $extensions,
    ) {}

    /**
     * @param  bool  $resume  Whether a previous run that did not complete may be resumed; never with code older than that run
     * @return list<string>
     */
    public function blockers(string $installed, string $target, bool $resume): array
    {
        try {
            $from = CrmVersion::parse($installed);
            $to = CrmVersion::parse($target);
        } catch (InvalidArgumentException $exception) {
            return [$exception->getMessage()];
        }

        $blockers = [];

        if ($to->isLowerThan($from)) {
            $blockers[] = "The code ({$to->value}) is older than the installed version ({$from->value}); a downgrade is not supported. Restore the backup taken before the last upgrade instead.";
        } elseif ($to->major - $from->major > 1) {
            $blockers[] = "Upgrading from {$from->value} to {$to->value} skips a major version; upgrade one major at a time (ADR-0008).";
        } elseif ($to->major > $from->major) {
            $minimum = config('crm.upgrade.minimum_from');

            if (is_string($minimum) && $from->isLowerThan(CrmVersion::parse($minimum))) {
                $blockers[] = "Upgrading to {$to->value} needs {$minimum} or newer installed first; this install is {$from->value}.";
            }
        }

        $blockers = [...$blockers, ...$this->packBlockers($to), ...$this->extensionBlockers($to)];

        $lastUpgrade = $this->installedVersion->lastRun(ReleaseKind::Upgrade);

        if ($lastUpgrade === null || $lastUpgrade->status === ReleaseStatus::Completed) {
            return $blockers;
        }

        if ($to->isLowerThan(CrmVersion::parse($lastUpgrade->version))) {
            $blockers[] = "The code ({$to->value}) is older than the unfinished upgrade to {$lastUpgrade->version}, which may have changed the database already. Restore the backup taken before that upgrade, or check out {$lastUpgrade->version} or newer.";
        } elseif (! $resume) {
            $blockers[] = "The previous upgrade to {$lastUpgrade->version} is {$lastUpgrade->status->value}; fix the cause and run `crm:upgrade --resume`, or restore the pre-deploy backup.";
        }

        return $blockers;
    }

    /**
     * @return list<string>
     */
    private function packBlockers(CrmVersion $target): array
    {
        $installedPack = $this->installedVersion->pack();

        if ($installedPack === null) {
            return [];
        }

        if (! $this->packs->has($installedPack->key)) {
            return ["The installed pack [{$installedPack->key}] is not in this release."];
        }

        $manifest = $this->packs->manifest($installedPack->key);

        return $manifest->supportsCoreMajor($target->major)
            ? []
            : ["The installed pack [{$installedPack->key}] {$manifest->version} does not support core major {$target->major}."];
    }

    /**
     * @return list<string>
     */
    private function extensionBlockers(CrmVersion $target): array
    {
        $blockers = [];

        foreach ($this->extensions->all() as $name => $majors) {
            if (! in_array($target->major, $majors, true)) {
                $blockers[] = "The extension [{$name}] does not declare support for core major {$target->major} (extra.crm.core-majors).";
            }
        }

        return $blockers;
    }
}
