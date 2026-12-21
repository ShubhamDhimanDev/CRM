<?php

namespace App\Modules\Platform\Contracts;

/**
 * One data change shipped with a release (DES-0006 "crm:upgrade"). Steps
 * live in the owning module's `Upgrades/` folder, are registered in
 * `UpgradeStepRegistry` from its provider and run once each, in version
 * order, by `crm:upgrade`. A step is idempotent, adds defaults rather than
 * overwriting, dispatches queued jobs for large back-fills, and is deleted
 * from the code base only at a major release (ADR-0008).
 */
interface UpgradeStep
{
    /**
     * `<module-key>.<version>.<slug>`, for example `pipelines.1.2.0.backfill_stage_purposes`.
     */
    public function key(): string;

    /**
     * The release that introduced the step, `MAJOR.MINOR.PATCH`.
     */
    public function version(): string;

    public function handle(): void;
}
