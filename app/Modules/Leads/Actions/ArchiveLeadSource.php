<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archives a lead source, which then takes no more leads (DES-0007 K18),
 * audited by the model. The caller authorises `leads.source.update`.
 */
class ArchiveLeadSource
{
    public function __construct(private readonly LeadSourceRules $rules) {}

    /**
     * @throws ValidationException keyed `source`
     */
    public function handle(LeadSource $source): LeadSource
    {
        return DB::transaction(function () use ($source): LeadSource {
            $source = LeadSource::query()->lockForUpdate()->findOrFail($source->id);
            $this->rules->ensureCanStop($source);

            $source->archived_at ??= now()->toImmutable();
            $source->save();

            return $source;
        });
    }
}
