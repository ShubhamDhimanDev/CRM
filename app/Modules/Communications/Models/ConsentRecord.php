<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\ConsentRecordFactory;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's consent to marketing messages (DES-0033): for one email
 * address or, to SMS, for one phone number (DES-0034), with how it was given as proof. Morph alias `communications.consent`. A row with
 * `withdrawn_at` no longer counts and stays as history. Written by
 * `Actions\RecordMarketingConsent`.
 *
 * @property int $id
 * @property int $contact_id
 * @property string|null $email In lower case, as `contacts.email_normalized`
 * @property string|null $phone As `contacts.phone_e164`
 * @property ConsentSource $source
 * @property string|null $wording What the customer agreed to, or how staff learned of it
 * @property int|null $created_by
 * @property CarbonImmutable $given_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['contact_id', 'email', 'phone', 'source', 'wording', 'created_by', 'given_at', 'withdrawn_at'])]
#[UseFactory(ConsentRecordFactory::class)]
class ConsentRecord extends Model
{
    /** @use HasFactory<ConsentRecordFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.consent';

    public const int WORDING_MAX = 500;

    /**
     * @var string
     */
    protected $table = 'marketing_consents';

    /**
     * The column that says what a consent to a channel is for.
     *
     * @return 'email'|'phone'
     */
    public static function columnFor(ChannelType $channel): string
    {
        return match ($channel) {
            ChannelType::Email => 'email',
            ChannelType::Sms => 'phone',
        };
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
            'source' => ConsentSource::class,
            'created_by' => 'integer',
            'given_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }
}
