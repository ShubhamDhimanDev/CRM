<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gives a form a new public key (DES-0007 K18), for example when the old one
 * is used for spam. The old key stops working at once, so the website needs
 * the new snippet. Audited through `RecordsAudit`, without the keys. The
 * caller authorises `leads.source.update`.
 */
class RotateFormKey
{
    /**
     * @throws ValidationException keyed `source`
     */
    public function handle(?User $actor, LeadSource $source): LeadSource
    {
        return DB::transaction(function () use ($source): LeadSource {
            $source = LeadSource::query()->lockForUpdate()->findOrFail($source->id);

            if ($source->type !== SourceType::Form) {
                throw ValidationException::withMessages(['source' => __('Only website forms have a key.')]);
            }

            $source->public_key = Str::random(CreateLeadSource::PUBLIC_KEY_LENGTH);
            $source->save();

            return $source;
        });
    }
}
