<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Facades\DB;

/**
 * Brings an archived lead source back, switched off, so that it takes no
 * leads until somebody has looked at it (DES-0007 K18). Audited by the
 * model. The caller authorises `leads.source.update`.
 */
class UnarchiveLeadSource
{
    public function handle(LeadSource $source): LeadSource
    {
        return DB::transaction(function () use ($source): LeadSource {
            $source = LeadSource::query()->lockForUpdate()->findOrFail($source->id);

            if ($source->archived_at !== null) {
                $source->archived_at = null;
                $source->is_active = false;
                $source->save();
            }

            return $source;
        });
    }
}
