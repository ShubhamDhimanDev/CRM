<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Models\PublicLink;
use Illuminate\Database\Eloquent\Model;

/**
 * Ends the public links of a document, for example when an invoice is voided
 * (DES-0009 "Public links"). They cannot be switched on again;
 * `IssuePublicLink` makes a new one. The caller authorises it.
 */
class RevokePublicLinks
{
    /**
     * @param  string|null  $purpose  Null ends the links of every purpose
     * @return int How many links were ended
     */
    public function handle(Model $subject, ?string $purpose = null): int
    {
        return PublicLink::query()->for($subject, $purpose)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
