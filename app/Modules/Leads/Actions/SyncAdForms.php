<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Contracts\AdPlatformFailed;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\AdPlatforms;

/**
 * Takes over the lead forms of the connected ad platforms (#8), so an
 * administrator can map and switch them on before the first lead. A form
 * that ads can no longer use is only kept up to date when it is known. The
 * caller authorises `leads.source.update`.
 */
class SyncAdForms
{
    public function __construct(
        private readonly AdPlatforms $platforms,
        private readonly RegisterAdForm $registerAdForm,
    ) {}

    /**
     * @return int How many forms are new
     *
     * @throws AdPlatformFailed
     */
    public function handle(): int
    {
        $new = 0;

        foreach ($this->platforms->withForms() as $platform) {
            foreach ($platform->listForms() as $form) {
                if ($form->isActive || LeadSource::query()->where('key', RegisterAdForm::keyFor($platform->key(), $form->id))->exists()) {
                    $new += (int) $this->registerAdForm->handle($platform, $form)->wasRecentlyCreated;
                }
            }
        }

        return $new;
    }
}
