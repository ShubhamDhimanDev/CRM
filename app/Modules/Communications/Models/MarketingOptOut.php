<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\MarketingOptOutFactory;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody who does not want follow-up emails (DES-0025). Morph alias
 * `communications.marketing_opt_out`. `created_by` is null when the customer
 * unsubscribed themselves, with the link in `customer_message_id`.
 *
 * @property int $id
 * @property int $contact_id
 * @property string|null $address_hash
 * @property int|null $customer_message_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['contact_id', 'address_hash', 'customer_message_id', 'created_by'])]
#[UseFactory(MarketingOptOutFactory::class)]
class MarketingOptOut extends Model
{
    /** @use HasFactory<MarketingOptOutFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.marketing_opt_out';

    /**
     * Null for an empty address.
     */
    public static function hashOf(?string $address): ?string
    {
        $address = mb_strtolower(trim((string) $address));

        return $address === '' ? null : hash('sha256', $address);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'customer_message_id' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
