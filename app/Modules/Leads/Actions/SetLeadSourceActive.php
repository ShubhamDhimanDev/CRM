<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Switches a lead source on or off (DES-0007 K18), audited by the model.
 * The caller authorises `leads.source.update`.
 */
class SetLeadSourceActive
{
    public function __construct(private readonly LeadSourceRules $rules) {}

    /**
     * @throws ValidationException keyed `field_map` or `source`
     */
    public function handle(LeadSource $source, bool $isActive): LeadSource
    {
        return DB::transaction(function () use ($source, $isActive): LeadSource {
            $source = LeadSource::query()->lockForUpdate()->findOrFail($source->id);

            $isActive ? $this->rules->ensureCanActivate($source) : $this->rules->ensureCanStop($source);

            $source->is_active = $isActive;
            $source->save();

            return $source;
        });
    }
}
