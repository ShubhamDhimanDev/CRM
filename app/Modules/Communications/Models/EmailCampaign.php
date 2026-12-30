<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\EmailCampaignFactory;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email or SMS to the customers a filter finds (DES-0033, DES-0034, #56). Morph alias
 * `communications.campaign`; its messages are the `CustomerMessage`s about it. The
 * `subject` of an SMS is empty.
 *
 * `filters` are those of the contacts list and are read with the rights of
 * `sent_by`. The emails go out in the order of the contact ids, and
 * `last_contact_id` is how far they got.
 *
 * @property int $id
 * @property string $name
 * @property ChannelType $channel Never changes
 * @property string $subject
 * @property string $body
 * @property list<array{filter: string, operator: string, value?: string|list<string>}> $filters
 * @property CampaignStatus $status
 * @property string|null $pause_reason Null when a user paused it
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $resumed_at
 * @property CarbonImmutable|null $finished_at
 * @property int $last_contact_id
 * @property int|null $created_by
 * @property int|null $sent_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $sender
 */
#[Fillable(['name', 'channel', 'subject', 'body', 'filters', 'status', 'pause_reason', 'scheduled_at', 'started_at', 'resumed_at', 'finished_at', 'last_contact_id', 'created_by', 'sent_by'])]
#[UseFactory(EmailCampaignFactory::class)]
class EmailCampaign extends Model
{
    /** @use HasFactory<EmailCampaignFactory> */
    use HasFactory, RecordsAudit;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['channel' => 'email'];

    public const string ALIAS = 'communications.campaign';

    public const string PERMISSION = 'communications.campaign.send';

    /**
     * The definition that says which merge fields the text can use.
     */
    public const string TEMPLATE = 'campaign';

    /**
     * One message for each address or number, also when several contacts have it.
     */
    public function messageKey(string $address): string
    {
        return "campaign:{$this->id}:".MarketingOptOut::hashOf($address);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => ChannelType::class,
            'filters' => 'array',
            'status' => CampaignStatus::class,
            'scheduled_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'resumed_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'last_contact_id' => 'integer',
            'created_by' => 'integer',
            'sent_by' => 'integer',
        ];
    }
}
