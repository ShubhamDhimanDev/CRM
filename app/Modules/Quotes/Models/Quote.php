<?php

namespace App\Modules\Quotes\Models;

use App\Models\User;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Database\Factories\QuoteFactory;
use App\Modules\Quotes\Enums\QuoteStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote on a deal (DES-0009 "Quotes", #41, #42). Morph alias
 * `quotes.quote`.
 *
 * A scoped record; owner and team come from the deal. Currency and tax setup
 * are those of the moment it was made. `issue_date` and `valid_until` are
 * `Y-m-d` days of the business, set when it is sent. The `accepted_*` fields
 * record who accepted it online. Only a draft can be changed, and no quote is
 * ever deleted.
 *
 * `applies_promotions` says whether saving looks for promotions (DES-0027).
 * With a `promotion_id` the discount comes from that first-order promotion,
 * not from a person.
 *
 * @property int $id
 * @property string $number
 * @property int $deal_id
 * @property int $contact_id
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property QuoteStatus $status
 * @property string|null $title
 * @property string|null $issue_date
 * @property string|null $valid_until
 * @property string $currency
 * @property bool $prices_include_tax
 * @property TaxRounding $tax_rounding
 * @property DiscountType|null $discount_type
 * @property numeric-string|null $discount_value
 * @property bool $applies_promotions
 * @property int|null $promotion_id
 * @property string|null $promotion_name
 * @property Money $subtotal
 * @property Money $discount_total
 * @property Money $net_total
 * @property Money $tax_total
 * @property Money $total
 * @property string|null $intro
 * @property string|null $terms
 * @property string|null $pdf_path
 * @property int|null $revised_from_id
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $accepted_name
 * @property string|null $accepted_ip
 * @property string|null $accepted_user_agent
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Deal $deal
 * @property-read Contact $contact
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read Quote|null $revisedFrom
 * @property-read Collection<int, Quote> $revisions
 * @property-read User|null $creator
 * @property-read Collection<int, QuoteLine> $lines
 */
#[Fillable(['number', 'deal_id', 'contact_id', 'owner_id', 'team_id', 'status', 'title', 'issue_date', 'valid_until', 'currency', 'prices_include_tax', 'tax_rounding', 'discount_type', 'discount_value', 'applies_promotions', 'promotion_id', 'promotion_name', 'subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'intro', 'terms', 'pdf_path', 'revised_from_id', 'sent_at', 'accepted_at', 'superseded_at', 'cancelled_at', 'accepted_name', 'accepted_ip', 'accepted_user_agent', 'created_by'])]
#[UseFactory(QuoteFactory::class)]
class Quote extends Model implements HasVisibility
{
    /** @use HasFactory<QuoteFactory> */
    use AppliesVisibility, HasFactory, RecordsAudit;

    public const string ALIAS = 'quotes.quote';

    /**
     * The number sequence of its numbers.
     */
    public const string NUMBER_SEQUENCE = 'quotes.quote';

    /**
     * The purpose of the public link the customer opens it with.
     */
    public const string LINK_PURPOSE = 'quotes.view';

    /**
     * The scoped view ability.
     */
    public const string VIEW_PERMISSION = 'quotes.quote.view';

    public const string CREATE_PERMISSION = 'quotes.quote.create';

    public const string UPDATE_PERMISSION = 'quotes.quote.update';

    public const string SEND_PERMISSION = 'quotes.quote.send';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'applies_promotions' => true,
        'subtotal' => '0.0000',
        'discount_total' => '0.0000',
        'net_total' => '0.0000',
        'tax_total' => '0.0000',
        'total' => '0.0000',
    ];

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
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
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * The quote this one is a new version of.
     *
     * @return BelongsTo<Quote, $this>
     */
    public function revisedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revised_from_id');
    }

    /**
     * The quotes made as a new version of this one.
     *
     * @return HasMany<Quote, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'revised_from_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<QuoteLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * What the quote is worth as a deal value: with tax when its prices
     * include tax, otherwise without (DES-0009 M9).
     */
    public function dealValue(): Money
    {
        return $this->prices_include_tax ? $this->total : $this->net_total;
    }

    public function auditLabel(): ?string
    {
        return $this->number;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'contact_id' => 'integer',
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'revised_from_id' => 'integer',
            'created_by' => 'integer',
            'status' => QuoteStatus::class,
            'prices_include_tax' => 'boolean',
            'tax_rounding' => TaxRounding::class,
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:4',
            'applies_promotions' => 'boolean',
            'promotion_id' => 'integer',
            'subtotal' => AsMoney::rounded(),
            'discount_total' => AsMoney::rounded(),
            'net_total' => AsMoney::rounded(),
            'tax_total' => AsMoney::rounded(),
            'total' => AsMoney::rounded(),
            'sent_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
