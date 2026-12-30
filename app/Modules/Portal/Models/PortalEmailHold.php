<?php

namespace App\Modules\Portal\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new email address of a contact that does not open the portal until
 * somebody who may see the customer's documents approves it (DES-0031 P13).
 * Morph alias `portal.email_hold`.
 *
 * @property int $id
 * @property int $contact_id
 * @property string $email Lowercase
 * @property string|null $previous_email The last address that opened the portal; going back to it needs no approval
 * @property int|null $changed_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $changer
 */
#[Fillable(['contact_id', 'email', 'previous_email', 'changed_by'])]
class PortalEmailHold extends Model
{
    public const string ALIAS = 'portal.email_hold';

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'changed_by' => 'integer',
        ];
    }
}
