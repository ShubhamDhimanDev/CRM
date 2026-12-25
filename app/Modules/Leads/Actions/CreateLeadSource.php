<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a lead source (DES-0007 K18). A form gets its random public key;
 * sources that need a field map start switched off until they have one.
 * `RecordsAudit` records `leads.source.created`. The caller validates the
 * key and name and authorises.
 */
class CreateLeadSource
{
    public const int PUBLIC_KEY_LENGTH = 40;

    public function __construct(private readonly LeadSourceRules $rules) {}

    /**
     * @throws ValidationException keyed `field_map`
     */
    public function handle(string $key, string $name, SourceType $type, bool $isActive = false): LeadSource
    {
        $source = new LeadSource([
            'key' => $key,
            'name' => $name,
            'type' => $type,
            'public_key' => $type === SourceType::Form ? Str::random(self::PUBLIC_KEY_LENGTH) : null,
            'is_active' => $isActive,
        ]);

        if ($isActive) {
            $this->rules->ensureCanActivate($source);
        }

        $source->save();

        return $source;
    }
}
