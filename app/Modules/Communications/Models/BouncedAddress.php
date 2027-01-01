<?php

namespace App\Modules\Communications\Models;

use App\Modules\Communications\Database\Factories\BouncedAddressFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An address that takes no email, as the email service reported (DES-0039).
 * Morph alias `communications.bounced_address`. The CRM writes to it no more
 * until a user allows it again; another address of the contact is not touched.
 *
 * @property int $id
 * @property string $email Normalised
 * @property string $reason
 * @property int|null $customer_message_id The email that came back
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['email', 'reason', 'customer_message_id'])]
#[UseFactory(BouncedAddressFactory::class)]
class BouncedAddress extends Model
{
    /** @use HasFactory<BouncedAddressFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.bounced_address';

    public static function normalize(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['customer_message_id' => 'integer'];
    }
}
