<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Enums\ReleaseKind;
use App\Modules\Platform\Enums\ReleaseStatus;
use App\Modules\Platform\Models\CrmRelease;
use App\Modules\Platform\Models\InstalledPack;

/**
 * Reads the version store (DES-0006 "Version store"): the installed version
 * is the version of the latest completed install or upgrade run.
 */
class InstalledVersion
{
    /**
     * The installed version, or null before the first completed install.
     */
    public function current(): ?string
    {
        $version = CrmRelease::query()
            ->where('status', ReleaseStatus::Completed)
            ->orderByDesc('id')
            ->value('version');

        return is_string($version) ? $version : null;
    }

    /**
     * The version this code base is (`config('crm.version')`).
     */
    public function code(): string
    {
        return (string) config('crm.version');
    }

    public function isInstalled(): bool
    {
        return CrmRelease::query()
            ->where('kind', ReleaseKind::Install)
            ->where('status', ReleaseStatus::Completed)
            ->exists();
    }

    /**
     * The latest run of the given kind, whatever its status.
     */
    public function lastRun(ReleaseKind $kind): ?CrmRelease
    {
        return CrmRelease::query()->where('kind', $kind)->orderByDesc('id')->first();
    }

    /**
     * The answers in effect when the install completed (no secrets), which
     * pack seeders read; empty when none were stored.
     *
     * @return array<string, mixed>
     */
    public function answers(): array
    {
        return CrmRelease::query()
            ->where('kind', ReleaseKind::Install)
            ->where('status', ReleaseStatus::Completed)
            ->orderByDesc('id')
            ->first()->answers ?? [];
    }

    /**
     * The industry pack chosen at install, or null before it was applied.
     */
    public function pack(): ?InstalledPack
    {
        return InstalledPack::query()->orderBy('id')->first();
    }
}
